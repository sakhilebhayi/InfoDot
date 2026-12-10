<?php

namespace App\Services\Workspace;

use App\Models\PlatformActivity;
use App\Models\Team;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Platforms\PlatformAccess;
use App\Support\Input;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Business workspace, W4: takes in what a Dot platform reports about a company's work, and reads it back for one person.
 *
 * A report says what changed for the company: items it sends are added or replaced, ids it lists as removed go, and a complete report
 * (the platform's whole current set) also drops anything it no longer lists. The time of the report is kept so a quiet platform shows as quiet. Every item is checked: the company must hold the platform, a person named must
 * belong to the company, and the link must point at the platform's own address over https.
 */
class PlatformActivityFeed
{
    /** After this long without a report, the workspace says the platform has gone quiet. */
    public const QUIET_HOURS = 24;

    public const MAX_ITEMS = 100;

    public function __construct(private PlatformAccess $platforms) {}

    /**
     * @param  list<mixed>  $items
     * @param  list<mixed>  $removed
     * @return array{saved: int, removed: int, refused: list<string>}|null null when the company does not hold the platform
     */
    public function receive(string $platform, Team $team, array $items, array $removed, bool $complete = false): ?array
    {
        if (! $this->platforms->companyHolds($team, $platform)) {
            return null;
        }

        $refused = [];
        $rows = [];

        foreach (array_slice($items, 0, self::MAX_ITEMS) as $item) {
            $row = is_array($item) ? $this->row($platform, $team, $item) : null;

            if (is_string($row)) {
                $refused[] = $row;
            } elseif ($row === null) {
                $refused[] = '';
            } else {
                $rows[] = $row;
            }
        }

        $gone = array_values(array_filter(array_map(fn ($id) => is_string($id) ? Input::text($id) : '', $removed), fn ($id) => $id !== '' && strlen($id) <= 100));

        $removedCount = DB::transaction(function () use ($platform, $team, $rows, $gone, $complete) {
            foreach ($rows as $row) {
                PlatformActivity::updateOrCreate(['platform' => $platform, 'team_id' => $team->id, 'external_id' => $row['external_id']], $row);
            }

            $count = $gone === [] ? 0 : PlatformActivity::where('platform', $platform)->where('team_id', $team->id)->whereIn('external_id', $gone)->delete();

            // A complete report is the whole current set: anything the platform no longer lists has been dealt with.
            if ($complete) {
                $count += PlatformActivity::where('platform', $platform)->where('team_id', $team->id)
                    ->whereNotIn('external_id', array_column($rows, 'external_id'))->delete();
            }

            DB::table('platform_activity_feeds')->upsert(
                [['platform' => $platform, 'team_id' => $team->id, 'reported_at' => now()]],
                ['platform', 'team_id'], ['reported_at'],
            );

            return $count;
        });

        return ['saved' => count($rows), 'removed' => (int) $removedCount, 'refused' => array_values(array_filter($refused))];
    }

    /**
     * The items this person may see, newest first.
     *
     * @return list<array{key: string, title: string, what: string, who: ?string, at: CarbonInterface, url: ?string, priority: string}>
     */
    public function for(Team $team, User $user, bool $approver, Carbon $since): array
    {
        $names = (array) config('ecosystem.platforms', []);

        return PlatformActivity::where('team_id', $team->id)->where('happened_at', '>=', $since)
            ->where(function ($q) use ($user, $approver) {
                $q->where('audience', 'everyone')->orWhere(fn ($p) => $p->where('audience', 'person')->where('user_id', $user->id));
                if ($approver) {
                    $q->orWhere('audience', 'approvers');
                }
            })
            ->whereIn('platform', $this->held($team))
            ->latest('happened_at')->limit(200)->get()
            ->map(fn (PlatformActivity $a) => [
                'key' => 'platform:'.$a->platform.':'.$a->external_id,
                'title' => $a->title,
                'what' => $a->what.' in '.($names[$a->platform]['name'] ?? $a->platform),
                'who' => null,
                'at' => $a->happened_at,
                'url' => $a->url,
                'priority' => $a->priority,
            ])->values()->all();
    }

    /**
     * When each platform the company holds last reported, and whether it has gone quiet. Platforms that have never reported are left out.
     *
     * @return list<array{platform: string, name: string, reported_at: Carbon, quiet: bool}>
     */
    public function freshness(Team $team): array
    {
        $names = (array) config('ecosystem.platforms', []);

        return DB::table('platform_activity_feeds')->where('team_id', $team->id)->whereIn('platform', $this->held($team))->orderBy('platform')->get()
            ->map(function ($f) use ($names) {
                $at = Carbon::parse($f->reported_at);

                return ['platform' => (string) $f->platform, 'name' => (string) ($names[$f->platform]['name'] ?? $f->platform), 'reported_at' => $at, 'quiet' => $at->lt(now()->subHours(self::QUIET_HOURS))];
            })->values()->all();
    }

    /** @return list<string> */
    private function held(Team $team): array
    {
        return array_values(array_filter(array_keys((array) config('ecosystem.platforms', [])), fn ($key) => is_string($key) && $this->platforms->companyHolds($team, $key)));
    }

    /**
     * @param  array<mixed>  $item
     * @return array<string, mixed>|string|null the row, or the item's id with why it was refused
     */
    private function row(string $platform, Team $team, array $item): array|string|null
    {
        $id = is_string($item['id'] ?? null) ? Input::text($item['id']) : '';

        if ($id === '' || strlen($id) > 100) {
            return null;
        }

        $title = is_string($item['title'] ?? null) ? Input::text($item['title']) : '';
        $what = is_string($item['what'] ?? null) ? Input::text($item['what']) : '';
        $audience = $item['audience'] ?? 'everyone';
        $priority = $item['priority'] ?? 'normal';
        $at = is_string($item['at'] ?? null) ? rescue(fn () => Carbon::parse($item['at']), null, false) : null;

        if ($title === '' || $what === '' || ! in_array($audience, PlatformActivity::AUDIENCES, true) || ! is_string($priority) || ! isset(UserNotice::PRIORITIES[$priority]) || $at === null) {
            return $id;
        }

        if (! $this->onPlatform($platform, $item['url'] ?? null)) {
            return $id;
        }

        $userId = null;

        if ($audience === 'person') {
            $person = is_string($item['person'] ?? null) ? User::where('uuid', $item['person'])->first() : null;

            if ($person === null || ! $person->belongsToTeam($team)) {
                return $id;
            }

            $userId = $person->id;
        }

        return [
            'external_id' => $id, 'audience' => $audience, 'user_id' => $userId,
            'title' => mb_substr($title, 0, 160), 'what' => mb_substr($what, 0, 160), 'url' => (string) $item['url'],
            'priority' => $priority, 'happened_at' => $at->gt(now()) ? now() : $at,
        ];
    }

    /** The link opens on the platform itself: https, the platform's own host, no more than 500 characters. */
    private function onPlatform(string $platform, mixed $url): bool
    {
        $base = config('ecosystem.platforms.'.$platform.'.url');

        if (! is_string($url) || strlen($url) > 500 || ! is_string($base)) {
            return false;
        }

        $parts = parse_url($url);
        $home = parse_url($base, PHP_URL_HOST);

        return is_array($parts) && ($parts['scheme'] ?? '') === 'https' && ! isset($parts['user']) && ! isset($parts['pass'])
            && is_string($home) && strcasecmp((string) ($parts['host'] ?? ''), $home) === 0;
    }
}
