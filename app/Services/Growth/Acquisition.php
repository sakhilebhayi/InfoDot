<?php

namespace App\Services\Growth;

use App\Models\AcquisitionTouch;
use App\Models\User;
use App\Services\Sso\PlatformContext;
use App\Support\CookieConsent;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * R-59 Phase 1A: reads where a visitor came from, keeps it in one encrypted first-party cookie, and turns it into a single row when they
 * register. Only an arriving visit with a referral code, a campaign tag or a search or social referrer is kept; a plain visit sets nothing.
 * R-71: the cookie is set only after the visitor accepts it. Before they choose, the arrival waits in the visit's own session; if they
 * register in that same visit, it is used for their one sign-up row and then removed (no cookie is set). Decline discards it.
 * Everything read from the address, the cookie or the session is validated and trimmed again before it is stored.
 */
class Acquisition
{
    /** @return array{r: ?string, u: array<string, string>, h: ?string, p: ?string, at: int}|null the arriving visit, or null when it carries nothing to keep */
    public function fromArrival(Request $request): ?array
    {
        $ref = $this->referralCode($request->query('ref'));
        $utm = $this->utm($request);
        $host = $this->referrerHost($request);

        if ($ref === null && $utm === [] && ($host === null || ! $this->isOrganicHost($host))) {
            return null;
        }

        return ['r' => $ref, 'u' => $utm, 'h' => $host, 'p' => $this->landingPath($request), 'at' => time()];
    }

    /**
     * The first-party cookie that keeps an arriving visit (R-71: set only after the visitor accepted it).
     *
     * @param  array{r: ?string, u: array<string, string>, h: ?string, p: ?string, at: int}  $arrival
     */
    public function cookieFor(array $arrival, bool $secure): Cookie
    {
        return cookie(
            (string) config('acquisition.cookie'),
            json_encode($arrival, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            (int) config('acquisition.days') * 1440,
            '/',
            null,
            $secure,
            true,
            false,
            'lax',
        );
    }

    /** @return array{r: ?string, u: array<string, string>, h: ?string, p: ?string, at: int}|null the visit the cookie holds, checked again */
    public function fromCookie(Request $request): ?array
    {
        $raw = $request->cookie((string) config('acquisition.cookie'));

        if (! is_string($raw) || $raw === '' || strlen($raw) > 1200) {
            return null;
        }

        return $this->checked(json_decode($raw, true));
    }

    /**
     * R-71: the arrival waiting in this visit's session while the visitor has not answered the cookie banner. Never after Decline, and
     * checked exactly like the cookie value. Used only for the sign-up row of an account made in the same visit.
     *
     * @return array{r: ?string, u: array<string, string>, h: ?string, p: ?string, at: int}|null
     */
    public function fromPending(Request $request): ?array
    {
        if (! $request->hasSession() || CookieConsent::choice($request) === CookieConsent::DECLINED) {
            return null;
        }

        $data = $request->session()->get((string) config('acquisition.pending_key'));
        $encoded = is_array($data) ? json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : false;

        if (! is_string($encoded) || strlen($encoded) > 1200) {
            return null;
        }

        return $this->checked($data);
    }

    /** @return array{r: ?string, u: array<string, string>, h: ?string, p: ?string, at: int}|null a kept arrival, every field checked again */
    private function checked(mixed $data): ?array
    {
        if (! is_array($data) || ! $this->isRecent($data['at'] ?? null)) {
            return null;
        }

        return [
            'r' => $this->referralCode($data['r'] ?? null),
            'u' => $this->keptTags($data['u'] ?? []),
            'h' => $this->keptHost($data['h'] ?? null),
            'p' => $this->keptPath($data['p'] ?? null),
            'at' => $data['at'],
        ];
    }

    /** A whole-second time no more than a minute ahead and no older than the cookie's life. */
    private function isRecent(mixed $at): bool
    {
        return is_int($at) && $at <= time() + 60 && $at >= time() - config('acquisition.days') * 86400;
    }

    /** @return array<string, string> the campaign tags we keep, each cleaned, in the order the cookie holds them */
    private function keptTags(mixed $tags): array
    {
        $utm = [];
        foreach ((array) $tags as $key => $value) {
            if (in_array($key, config('acquisition.utm_fields'), true) && ($clean = $this->tag($value)) !== null) {
                $utm[$key] = $clean;
            }
        }

        return $utm;
    }

    private function keptHost(mixed $host): ?string
    {
        return is_string($host) && preg_match('/^[a-z0-9.-]{3,120}$/', $host) ? $host : null;
    }

    private function keptPath(mixed $path): ?string
    {
        return is_string($path) && strlen($path) <= 190 && str_starts_with($path, '/') ? $path : null;
    }

    /** The channel of an account: the platform that started the sign-in, a referral, a named medium, a tagged link, a search or social referral, else direct. */
    public function classify(?array $touch, ?string $platformSlug): string
    {
        if ($platformSlug !== null) {
            return 'product_led';
        }

        if ($touch === null) {
            return 'direct';
        }

        if ($touch['r'] !== null) {
            return 'referral';
        }

        $medium = strtolower((string) ($touch['u']['medium'] ?? ''));
        if ($medium !== '' && isset(config('acquisition.medium_channels')[$medium])) {
            return config('acquisition.medium_channels')[$medium];
        }

        if ($touch['u'] !== []) {
            return 'campaign';
        }

        if ($touch['h'] === null || ! $this->isOrganicHost($touch['h'])) {
            return 'direct';
        }

        return $this->isSocialHost($touch['h']) ? 'social' : 'organic';
    }

    /** A social site: the host is a listed social host or one of its subdomains (so t.co never matches microsoft.com, nor x.com yandex.com). */
    private function isSocialHost(string $host): bool
    {
        foreach ((array) config('acquisition.social_hosts') as $social) {
            if ($host === $social || str_ends_with($host, '.'.$social)) {
                return true;
            }
        }

        return false;
    }

    /**
     * One row for the new account, never more (the user id is unique). It must never stop a registration, so a failure is reported and
     * swallowed. The cookie comes first; without one, the arrival waiting in this visit's session (R-71, not after Decline) is used, then
     * removed.
     */
    public function record(User $user, Request $request): ?AcquisitionTouch
    {
        try {
            $touch = $this->fromCookie($request) ?? $this->fromPending($request);

            if ($request->hasSession()) {
                $request->session()->forget((string) config('acquisition.pending_key'));
            }
            $platform = $request->hasSession() ? app(PlatformContext::class)->platform()?->slug : null;

            return AcquisitionTouch::firstOrCreate(['user_id' => $user->id], [
                'channel' => $this->classify($touch, $platform),
                'referral_code' => $touch['r'] ?? null,
                'utm_source' => $touch['u']['source'] ?? null,
                'utm_medium' => $touch['u']['medium'] ?? null,
                'utm_campaign' => $touch['u']['campaign'] ?? null,
                'utm_term' => $touch['u']['term'] ?? null,
                'utm_content' => $touch['u']['content'] ?? null,
                'referrer_host' => $touch['h'] ?? null,
                'landing_path' => $touch['p'] ?? null,
                'platform_slug' => $platform,
                'touched_at' => isset($touch['at']) ? now()->setTimestamp($touch['at']) : null,
            ]);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    private function referralCode(mixed $value): ?string
    {
        return is_string($value) && preg_match((string) config('acquisition.ref_pattern'), $value) === 1 ? $value : null;
    }

    /** @return array<string, string> */
    private function utm(Request $request): array
    {
        $out = [];

        foreach (config('acquisition.utm_fields') as $field) {
            if (($clean = $this->tag($request->query('utm_'.$field))) !== null) {
                $out[$field] = $clean;
            }
        }

        return $out;
    }

    private function tag(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value !== '' && preg_match('/^[\p{L}\p{N} _.\-+\/]+$/u', $value) === 1 ? mb_substr($value, 0, (int) config('acquisition.utm_max')) : null;
    }

    private function referrerHost(Request $request): ?string
    {
        $host = strtolower((string) parse_url((string) $request->headers->get('referer'), PHP_URL_HOST));

        if ($host === '' || strcasecmp($host, $request->getHost()) === 0 || str_ends_with($host, '.'.$request->getHost()) || preg_match('/^[a-z0-9.-]{3,120}$/', $host) !== 1) {
            return null;
        }

        return $host;
    }

    /** Whether the host is a search or social site worth keeping on arrival. */
    private function isOrganicHost(string $host): bool
    {
        foreach (config('acquisition.organic_hosts') as $needle) {
            if (str_contains($host, $needle)) {
                return true;
            }
        }

        return false;
    }

    /** The path only: no query string, no fragment, nothing a person typed. */
    private function landingPath(Request $request): string
    {
        return mb_substr('/'.ltrim($request->path() === '/' ? '' : $request->path(), '/'), 0, 190);
    }
}
