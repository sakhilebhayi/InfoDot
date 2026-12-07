<?php

namespace App\Services\Connect;

use App\Models\DotPlatform;
use App\Models\PlatformCatalogue;
use App\Support\Platforms;

/**
 * The one list of Dot platforms (R-81). InfoDot keeps three records of a platform: its address and flags in
 * config/ecosystem.php, its sign-in registration in `dot_platforms`, and its description and running state in
 * `platform_catalogue`. This joins them by key into the single answer the platforms read, so none of them has to
 * carry its own copy. It reads only; the three records stay where they are and stay the authority for their part.
 *
 * Nothing secret leaves here: no service secret, no sign-in client id, no redirect address.
 */
final class Registry
{
    public function __construct(private Connections $connections) {}

    /**
     * @return array{contract: int, platforms: list<array<string, mixed>>}
     */
    public function all(): array
    {
        $signIn = DotPlatform::query()->get(['slug', 'status'])->keyBy('slug');
        $catalogue = PlatformCatalogue::query()->get()->keyBy('key');
        $owns = (array) config('connect.owns', []);

        $platforms = [];

        foreach ((array) config('ecosystem.platforms', []) as $key => $entry) {
            $key = (string) $key;
            $row = $catalogue->get($key);
            $registered = $signIn->get($key);

            $platforms[] = [
                'key' => $key,
                'name' => (string) ($entry['name'] ?? $key),
                'url' => rtrim((string) ($entry['url'] ?? ''), '/'),
                'icon' => $entry['icon'] ?? null,
                'accent' => $entry['accent'] ?? null,
                // A real application is deployed there.
                'active' => ($entry['active'] ?? true) !== false,
                // A bridge service: platforms talk to it, people never see or open it.
                'internal' => Platforms::isInternal($key, $entry),
                // How people get in: the central sign-in, or the platform's own (Dot.Charts, Dot.Mines until it joins).
                'sign_in' => ($entry['sso'] ?? true) === false ? 'own' : 'central',
                'sign_in_registered' => $registered !== null && $registered->status === 'active',
                // Who decides whether a company may use it: InfoDot's entitlements, or the platform itself.
                'access' => ($entry['access'] ?? null) === 'own' ? 'own' : 'central',
                'tagline' => $row?->tagline,
                'categories' => $row === null ? [] : (array) $row->categories,
                'is_core' => $row !== null && $row->is_core,
                'discoverable' => $key === 'infodot' || ($row !== null && $row->discoverable),
                // The running state an administrator has set (operational, degraded, maintenance, ...), and whether people can use it now.
                'state' => $key === 'infodot' ? PlatformCatalogue::OPERATIONAL : $row?->operational_status,
                'available' => $key === 'infodot' ? true : (bool) $row?->isUsable(),
                // The records this platform is the authority for; others hold references to them, never copies.
                'owns' => array_values((array) ($owns[$key] ?? [])),
                // The platforms this one may call, and for what (see Connections). A pair that is not here gets no token.
                'calls' => (object) ($key === 'infodot' ? array_fill_keys((array) config('connect.event_platforms', []), ['events.deliver']) : $this->connections->from($key)),
                // What this platform can open that another holds: label, file kinds and the address that takes a uuid.
                'opens' => array_values((array) config('connect.opens.'.$key, [])),
                'api' => ['connect' => (int) config('connect.version', 1)],
            ];
        }

        return ['contract' => (int) config('connect.version', 1), 'platforms' => $platforms];
    }

    /** A stable fingerprint of the answer, so a platform can ask "has anything changed?" without downloading it again. */
    public function etag(array $registry): string
    {
        return '"'.hash('sha256', (string) json_encode($registry)).'"';
    }
}
