<?php

namespace App\Support\Capture;

/**
 * A social profile as people type it (`@mybusiness`, `mybusiness`, `instagram.com/mybusiness`, a full link) read
 * into the profile's link on the platform the field belongs to. Where the text cannot be read with confidence the
 * person is asked; a profile is never made up. A link only says where the profile is, not who controls it.
 */
final class SocialProfile
{
    /**
     * Each platform a profile field can belong to: its name, the hosts its profiles live on, the shape of a
     * username, and first path words that lead somewhere other than a profile.
     *
     * @var array<string, array{label: string, hosts: list<string>, handle: string, not_profiles: list<string>, example: string}>
     */
    public const PLATFORMS = [
        'linkedin' => [
            'label' => 'LinkedIn', 'hosts' => ['linkedin.com'], 'handle' => '/^[\p{L}\p{N}\-_%.]{2,100}$/u',
            'not_profiles' => ['feed', 'posts', 'pulse', 'jobs', 'groups', 'learning', 'login', 'signup', 'search'], 'example' => 'linkedin.com/company/your-business',
        ],
        'facebook' => [
            'label' => 'Facebook', 'hosts' => ['facebook.com', 'fb.com', 'fb.me'], 'handle' => '/^[A-Za-z0-9.]{5,50}$/',
            'not_profiles' => ['sharer', 'sharer.php', 'share', 'watch', 'events', 'photo', 'photo.php', 'story.php', 'login', 'groups', 'marketplace', 'reel', 'permalink.php'],
            'example' => 'facebook.com/yourbusiness',
        ],
        'instagram' => [
            'label' => 'Instagram', 'hosts' => ['instagram.com', 'instagr.am'], 'handle' => '/^(?!.*\.\.)(?!.*\.$)[A-Za-z0-9._]{1,30}$/',
            'not_profiles' => ['p', 'reel', 'reels', 'explore', 'stories', 'accounts', 'tv', 'direct'], 'example' => 'instagram.com/yourbusiness',
        ],
        'x' => [
            'label' => 'X', 'hosts' => ['x.com', 'twitter.com'], 'handle' => '/^[A-Za-z0-9_]{1,15}$/',
            'not_profiles' => ['home', 'i', 'search', 'hashtag', 'intent', 'share', 'explore', 'settings', 'messages', 'notifications'], 'example' => 'x.com/yourbusiness',
        ],
        'youtube' => [
            'label' => 'YouTube', 'hosts' => ['youtube.com', 'youtu.be'], 'handle' => '/^[\p{L}\p{N}._\-]{3,30}$/u',
            'not_profiles' => ['watch', 'shorts', 'playlist', 'results', 'feed', 'embed', 'live'], 'example' => 'youtube.com/@yourbusiness',
        ],
        'tiktok' => [
            'label' => 'TikTok', 'hosts' => ['tiktok.com', 'vm.tiktok.com', 'vt.tiktok.com'], 'handle' => '/^(?!.*\.$)[A-Za-z0-9._]{2,24}$/',
            'not_profiles' => ['tag', 'music', 'discover', 'foryou', 'video', 't', 'explore', 'live', 'search', 'embed'], 'example' => 'tiktok.com/@yourbusiness',
        ],
        'whatsapp' => [
            'label' => 'WhatsApp', 'hosts' => ['wa.me', 'whatsapp.com', 'api.whatsapp.com', 'chat.whatsapp.com'], 'handle' => '/^\d{7,15}$/',
            'not_profiles' => ['channel', 'download', 'business', 'legal', 'privacy'], 'example' => 'wa.me/27820000000',
        ],
    ];

    /** Sub-domains that are the same site: the mobile site, and LinkedIn's country sites. */
    private const SAME_SITE = '/^(www|m|mobile|web|touch|mbasic|[a-z]{2})\./';

    public static function label(string $platform): string
    {
        return self::PLATFORMS[$platform]['label'] ?? ucfirst($platform);
    }

    /** What to say under the field before anything is typed. */
    public static function hint(string $platform): string
    {
        $label = self::label($platform);

        return match ($platform) {
            'linkedin' => 'Paste the link to your LinkedIn page. We will tidy it for you.',
            'whatsapp' => 'Type the number the business uses on WhatsApp, or paste its wa.me link. Without a country code it is read as a number in '.Country::name(Country::HOME).'.',
            default => "Type your $label username or paste the link. We will format it for you.",
        };
    }

    /** @param  string|null  $country  two-letter code of the country a WhatsApp number typed without a code belongs to */
    public static function resolve(string $platform, mixed $typed, ?string $country = null): Captured
    {
        $text = WebAddress::clean($typed);
        if ($text === '' || ! isset(self::PLATFORMS[$platform])) {
            return new Captured($text, $text === '' ? null : $text);
        }

        $link = self::asLink($text);
        if ($platform === 'whatsapp' && ($link === null || self::platformOf($link['host']) === 'whatsapp')) {
            return self::whatsapp($text, $link, $country);
        }

        return $link === null ? self::fromHandle($platform, $text) : self::fromLink($platform, $text, $link);
    }

    /** The profile's address without its scheme, a leading www or a closing slash. */
    public static function shown(string $value): string
    {
        return WebAddress::shown($value);
    }

    /**
     * The text as a link, when it is one: it starts with a scheme, or with the host of a platform this class knows.
     * A username with a dot in it (`my.business`) is not a link.
     *
     * @return array{host: string, path: string, query: string}|null
     */
    private static function asLink(string $text): ?array
    {
        if (preg_match('/\s/u', $text) === 1) {
            return null;
        }
        $hasScheme = preg_match('#^https?://#i', $text) === 1;
        $parts = parse_url($hasScheme ? $text : 'https://'.ltrim($text, '/'));
        if ($parts === false || ! isset($parts['host'])) {
            return null;
        }
        $host = self::site(strtolower($parts['host']));
        if (! $hasScheme && self::platformOf($host) === null) {
            return null;
        }

        return ['host' => $host, 'path' => trim((string) ($parts['path'] ?? ''), '/'), 'query' => (string) ($parts['query'] ?? '')];
    }

    /** @param  array{host: string, path: string, query: string}  $link */
    private static function fromLink(string $platform, string $text, array $link): Captured
    {
        $label = self::label($platform);
        $found = self::platformOf($link['host']);
        if ($found === null) {
            return new Captured($text, message: "That link is not on $label. ".ucfirst(self::ask($platform)).($platform === 'linkedin' ? '.' : ", or paste the link to your $label page."));
        }
        if ($found !== $platform) {
            $other = self::label($found);

            return new Captured($text, message: 'That is '.(in_array($found, ['x', 'instagram'], true) ? 'an' : 'a')." $other link. Put it in the $other box, and ".self::ask($platform).' here.');
        }

        $segments = $link['path'] === '' ? [] : explode('/', $link['path']);
        $first = $segments[0] ?? '';
        if ($first === '' && ! ($platform === 'facebook' && $link['query'] !== '')) {
            return new Captured($text, message: "That is the $label home page. Add your username, for example ".self::PLATFORMS[$platform]['example']);
        }
        if (in_array(strtolower($first), self::PLATFORMS[$platform]['not_profiles'], true) || in_array($link['host'], ['youtu.be', 'vm.tiktok.com', 'vt.tiktok.com'], true)) {
            return new Captured($text, message: "That link opens a post or a page on $label, not your profile. Type your $label username instead.");
        }

        return match ($platform) {
            'linkedin' => self::linkedin($text, $segments),
            'facebook' => self::facebook($text, $segments, $link['query']),
            'youtube' => self::youtube($text, $segments),
            default => self::fromHandle($platform, $text, $first),
        };
    }

    private static function fromHandle(string $platform, string $text, ?string $handle = null): Captured
    {
        $label = self::label($platform);
        $example = self::PLATFORMS[$platform]['example'];
        if ($handle === null) {
            // "Instagram: @mybusiness" and "instagram mybusiness" name the platform the box already belongs to.
            $handle = (string) preg_replace('/^('.preg_quote($label, '/').'|'.preg_quote($platform, '/').($platform === 'x' ? '|twitter' : '').')\s*[:\-]?\s+/iu', '', $text);
            $handle = ltrim($handle, '@');
            if ($platform === 'linkedin') {
                return new Captured($text, message: "Paste the link to your LinkedIn page, for example $example. A name alone could be a company page or a person.");
            }
            if (preg_match('/\s/u', $handle) === 1) {
                return new Captured($text, message: "Type just your $label username, without spaces, or paste the link to your $label page.");
            }
        }
        $handle = ltrim($handle, '@');
        if (preg_match(self::PLATFORMS[$platform]['handle'], $handle) !== 1) {
            return new Captured($text, message: "That does not look like a username on $label. Check it, or paste the link to your $label page, for example $example");
        }

        $value = match ($platform) {
            'instagram' => "https://www.instagram.com/$handle/",
            'x' => "https://x.com/$handle",
            'youtube' => "https://www.youtube.com/@$handle",
            'tiktok' => "https://www.tiktok.com/@$handle",
            default => "https://www.facebook.com/$handle",
        };

        return new Captured($text, $value, shown: self::shown($value));
    }

    /** @param  list<string>  $segments */
    private static function linkedin(string $text, array $segments): Captured
    {
        $kind = strtolower($segments[0]);
        $slug = $segments[1] ?? '';
        if (! in_array($kind, ['company', 'in', 'school', 'showcase'], true) || preg_match(self::PLATFORMS['linkedin']['handle'], $slug) !== 1) {
            return new Captured($text, message: 'Paste the link to your LinkedIn page, for example '.self::PLATFORMS['linkedin']['example']);
        }
        $value = "https://www.linkedin.com/$kind/$slug/";

        return new Captured($text, $value, shown: self::shown($value));
    }

    /** @param  list<string>  $segments */
    private static function facebook(string $text, array $segments, string $query): Captured
    {
        $first = $segments[0] ?? '';
        parse_str($query, $params);
        $id = is_string($params['id'] ?? null) ? $params['id'] : '';
        if (strtolower($first) === 'profile.php') {
            return ctype_digit($id)
                ? new Captured($text, "https://www.facebook.com/profile.php?id=$id", shown: "facebook.com/profile.php?id=$id")
                : new Captured($text, message: 'That Facebook link is missing the page number. Open your page and copy the whole link.');
        }
        // Older page addresses carry the name and a number: facebook.com/pages/My-Business/1234, facebook.com/people/Name/1234, facebook.com/p/Name-1234.
        if (in_array(strtolower($first), ['pages', 'people', 'p'], true)) {
            $rest = array_slice($segments, 1, 2);
            if ($rest === [] || array_filter($rest, fn (string $s) => preg_match('/^[\p{L}\p{N}.\-_%]+$/u', $s) !== 1) !== []) {
                return new Captured($text, message: 'That Facebook link is not complete. Open your page and copy the whole link.');
            }
            $value = 'https://www.facebook.com/'.strtolower($first).'/'.implode('/', $rest);

            return new Captured($text, $value, shown: self::shown($value));
        }
        if (preg_match('/^[\p{L}\p{N}.\-]{1,80}$/u', $first) !== 1) {
            return new Captured($text, message: 'That does not look like a Facebook page. Paste the link to your page, for example '.self::PLATFORMS['facebook']['example']);
        }

        return new Captured($text, "https://www.facebook.com/$first", shown: "facebook.com/$first");
    }

    /** @param  list<string>  $segments */
    private static function youtube(string $text, array $segments): Captured
    {
        $first = $segments[0];
        if (str_starts_with($first, '@')) {
            return self::fromHandle('youtube', $text, $first);
        }
        $slug = $segments[1] ?? '';
        if (in_array(strtolower($first), ['channel', 'c', 'user'], true) && preg_match('/^[\p{L}\p{N}._\-%]{1,100}$/u', $slug) === 1) {
            $value = 'https://www.youtube.com/'.strtolower($first)."/$slug";

            return new Captured($text, $value, shown: self::shown($value));
        }

        return new Captured($text, message: 'That does not look like a YouTube channel. Type your channel name, or paste its link, for example '.self::PLATFORMS['youtube']['example']);
    }

    /**
     * A WhatsApp contact: a phone number, or a wa.me link to a number or to a business's short message link.
     *
     * @param  array{host: string, path: string, query: string}|null  $link
     */
    private static function whatsapp(string $text, ?array $link, ?string $country): Captured
    {
        if ($link === null) {
            $digits = Phone::digits($text, $country);

            return $digits === null
                ? new Captured($text, message: 'That does not look like a WhatsApp number. Type the number with its country code, for example +27 82 000 0000, or paste the wa.me link.')
                : new Captured($text, "https://wa.me/$digits", shown: "wa.me/$digits");
        }
        if ($link['host'] === 'chat.whatsapp.com') {
            return new Captured($text, message: 'That link invites people to a group. Type the number the business uses on WhatsApp instead.');
        }
        $segments = $link['path'] === '' ? [] : explode('/', $link['path']);
        parse_str($link['query'], $params);
        $number = $link['host'] === 'wa.me' ? ($segments[0] ?? '') : (is_string($params['phone'] ?? null) ? $params['phone'] : '');
        if ($link['host'] === 'wa.me' && strtolower($number) === 'message' && preg_match('/^[A-Za-z0-9]{6,40}$/', $segments[1] ?? '') === 1) {
            return new Captured($text, 'https://wa.me/message/'.$segments[1], shown: 'wa.me/message/'.$segments[1]);
        }
        $digits = preg_match('/^\+?[\d\s\-]{7,20}$/', $number) === 1 ? Phone::digits('+'.ltrim($number, '+'), $country) : null;

        return $digits === null
            ? new Captured($text, message: 'That WhatsApp link has no phone number in it. Type the number the business uses on WhatsApp, for example +27 82 000 0000.')
            : new Captured($text, "https://wa.me/$digits", shown: "wa.me/$digits");
    }

    /** What to type in a platform's box, as the middle of a sentence. */
    private static function ask(string $platform): string
    {
        return match ($platform) {
            'linkedin' => 'paste the link to your LinkedIn page',
            'whatsapp' => 'type the number the business uses on WhatsApp',
            default => 'type your '.self::label($platform).' username',
        };
    }

    /** The host without the sub-domains that are the same site. */
    private static function site(string $host): string
    {
        if (self::platformOf($host) !== null) {
            return $host;
        }
        $bare = (string) preg_replace(self::SAME_SITE, '', $host);

        return self::platformOf($bare) !== null ? $bare : $host;
    }

    private static function platformOf(string $host): ?string
    {
        foreach (self::PLATFORMS as $key => $platform) {
            if (in_array($host, $platform['hosts'], true)) {
                return $key;
            }
        }

        return null;
    }
}
