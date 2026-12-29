<?php

namespace App\Services\Workspace;

use App\Models\BookingSetting;
use App\Models\PlatformActivity;
use App\Models\Team;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Platforms\AccessDecision;
use App\Services\Platforms\PlatformAccess;
use App\Support\Input;
use App\Support\Processes\Rhythm;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Business workspace, W4: takes in what a Dot platform reports about a company's work, and reads it back for one person.
 *
 * A report says what changed for the company: items it sends are added or replaced, ids it lists as removed go, and a complete report
 * (the platform's whole current set) also drops anything it no longer lists. The time of the report is kept so a quiet platform shows as quiet. Every item is checked: the company must hold the platform, a person named must
 * belong to the company, and the link must point at the platform's own address over https.
 *
 * Digital office, O1: an item may also say its kind and due date, and a report may carry up to six summary figures for the platform's card,
 * each for everyone or only for owners and admins. A report without figures leaves the last ones in place.
 *
 * B28 data: each figure's latest value is also kept for its week, so the card can say what it was last week; and Dot.HR may say who is on
 * leave and until when, for the People panel. A report without that list leaves the last one in place.
 */
class PlatformActivityFeed
{
    /** After this long without a report, the workspace says the platform has gone quiet. */
    public const QUIET_HOURS = 24;

    public const MAX_ITEMS = 100;

    public const MAX_FIGURES = 6;

    /** A report may send more figures than are kept, so one bad figure does not cost a good one; past this the report is refused. */
    public const MAX_FIGURES_SENT = 20;

    /** At most this many people in one report of who is away. */
    public const MAX_AWAY = 500;

    /** Only these platforms may say who is away, and why. */
    public const AWAY_FROM = ['hr' => 'leave'];

    /** How a figure reads on its card: something wrong, something to watch, plain, or good news. */
    public const TONES = ['attention', 'warning', 'normal', 'good'];

    /** Priorities from most to least pressing, for ordering work across platforms. */
    private const RANK = ['critical' => 0, 'high' => 1, 'normal' => 2, 'information' => 3];

    /** @var array<string, list<string>> platforms each person may use, per company, for this request */
    private array $usable = [];

    public function __construct(private PlatformAccess $platforms) {}

    /**
     * @param  list<mixed>  $items
     * @param  list<mixed>  $removed
     * @param  list<mixed>|null  $summary  the platform's figures for its card; null keeps the last ones
     * @param  list<mixed>|null  $away  who is away and until when (Dot.HR only); null keeps the last list
     * @return array{saved: int, removed: int, refused: list<string>, figures: int|null, away?: int}|null null when the company does not hold the platform
     */
    public function receive(string $platform, Team $team, array $items, array $removed, bool $complete = false, ?array $summary = null, ?array $away = null): ?array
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

        $figures = $summary === null ? null : $this->figures($platform, $summary);
        $people = $away === null || ! isset(self::AWAY_FROM[$platform]) ? null : $this->away($team, $away);

        $removedCount = DB::transaction(function () use ($platform, $team, $rows, $gone, $complete, $figures, $people) {
            foreach ($rows as $row) {
                PlatformActivity::updateOrCreate(['platform' => $platform, 'team_id' => $team->id, 'external_id' => $row['external_id']], $row);
            }

            $count = $gone === [] ? 0 : PlatformActivity::where('platform', $platform)->where('team_id', $team->id)->whereIn('external_id', $gone)->delete();

            // A complete report is the whole current set: anything the platform no longer lists has been dealt with.
            if ($complete) {
                $count += PlatformActivity::where('platform', $platform)->where('team_id', $team->id)
                    ->whereNotIn('external_id', array_column($rows, 'external_id'))->delete();
            }

            $feed = ['platform' => $platform, 'team_id' => $team->id, 'reported_at' => now()];

            $update = ['reported_at'];

            if ($figures !== null) {
                $feed['summary'] = json_encode($figures);
                $update[] = 'summary';
                $this->keepWeek($platform, $team, $figures);
            }

            if ($people !== null) {
                $feed['away'] = json_encode($people);
                $update[] = 'away';
            }

            // Every row in one upsert must have the same columns: fill the ones this report leaves alone only when inserting.
            DB::table('platform_activity_feeds')->upsert([$feed + ['summary' => $feed['summary'] ?? null, 'away' => $feed['away'] ?? null]], ['platform', 'team_id'], $update);

            return $count;
        });

        return ['saved' => count($rows), 'removed' => (int) $removedCount, 'refused' => array_values(array_filter($refused)), 'figures' => $figures === null ? null : count($figures)]
            + ($people === null ? [] : ['away' => count($people)]);
    }

    /**
     * The items this person may see, newest first.
     *
     * @return list<array{key: string, title: string, what: string, who: ?string, at: CarbonInterface, url: ?string, priority: string}>
     */
    public function for(Team $team, User $user, bool $approver, Carbon $since): array
    {
        $names = (array) config('ecosystem.platforms', []);

        return $this->visible($team, $user, $approver)->where('happened_at', '>=', $since)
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
        $zone = BookingSetting::forTeam($team)->zone();
        $names = (array) config('ecosystem.platforms', []);

        return DB::table('platform_activity_feeds')->where('team_id', $team->id)->whereIn('platform', $this->held($team))->orderBy('platform')->get()
            ->map(function ($f) use ($names, $zone) {
                $at = Carbon::parse($f->reported_at)->setTimezone($zone);

                return ['platform' => (string) $f->platform, 'name' => (string) ($names[$f->platform]['name'] ?? $f->platform), 'reported_at' => $at, 'quiet' => $at->lt(now()->subHours(self::QUIET_HOURS))];
            })->values()->all();
    }

    /**
     * Digital office: each platform the company holds that has reported, with its freshness, the figures this person may see and the
     * items open for them, most pressing first. Read from what the platforms last sent; no platform is called.
     *
     * @return list<array{platform: string, name: string, reported_at: Carbon, quiet: bool, figures: list<array{label: string, count: int, amount: ?string, tone: string, url: ?string, last_week: ?int}>, items: list<array<string, mixed>>}>
     */
    public function office(Team $team, User $user, bool $approver): array
    {
        $items = collect($this->open($team, $user, $approver))->groupBy('platform');

        return array_map(fn (array $feed) => $feed + ['items' => $items->get($feed['platform'], collect())->values()->all()], $this->reported($team, $approver));
    }

    /**
     * The latest figures this person may see, by platform: only from a platform the company holds and they may use, and those kept for
     * owners and administrators only when they are one. No work item is read and no platform is called.
     *
     * @return array<string, array{platform: string, name: string, reported_at: Carbon, quiet: bool, figures: list<array{label: string, count: int, amount: ?string, tone: string, url: ?string, last_week: ?int}>}>
     */
    public function figuresFor(Team $team, User $user, bool $approver): array
    {
        return collect($this->reported($team, $approver))->whereIn('platform', $this->usable($team, $user))->keyBy('platform')->all();
    }

    /**
     * @return list<array{platform: string, name: string, reported_at: Carbon, quiet: bool, figures: list<array{label: string, count: int, amount: ?string, tone: string, url: ?string, last_week: ?int}>}>
     */
    private function reported(Team $team, bool $approver): array
    {
        $summaries = DB::table('platform_activity_feeds')->where('team_id', $team->id)->pluck('summary', 'platform');
        $before = DB::table('platform_figure_weeks')->where('team_id', $team->id)->where('week_of', Rhythm::monday()->subWeek()->toDateString())
            ->get()->mapWithKeys(fn ($w) => [$w->platform.'|'.$w->label => (int) $w->count]);

        return array_map(function (array $feed) use ($summaries, $approver, $before) {
            $figures = json_decode((string) ($summaries[$feed['platform']] ?? 'null'), true);
            $figures = is_array($figures) ? $figures : [];

            return $feed + [
                'figures' => array_values(array_map(
                    fn (array $f) => ['label' => $f['label'], 'count' => $f['count'], 'amount' => $f['amount'], 'tone' => $f['tone'], 'url' => $f['url'], 'last_week' => $before[$feed['platform'].'|'.$f['label']] ?? null],
                    array_filter($figures, fn ($f) => is_array($f) && ($f['audience'] === 'everyone' || $approver)),
                )),
            ];
        }, $this->freshness($team));
    }

    /**
     * Digital office: what needs this person across every platform, most pressing first. Critical and high items, and anything due today
     * or earlier; ordered by priority, then due date, then the oldest first, so a new routine item never outranks an old urgent one.
     *
     * @return list<array<string, mixed>>
     */
    public function attention(Team $team, User $user, bool $approver, int $limit = 8): array
    {
        $today = Rhythm::today();

        return array_slice(array_values(array_filter(
            $this->open($team, $user, $approver),
            fn (array $i) => self::RANK[$i['priority']] <= 1 || ($i['due'] !== null && $i['due']->lte($today)),
        )), 0, $limit);
    }

    /**
     * Business Operating System R5: what a platform says is waiting for this person's decision. Sent to everyone, it does not say who decides,
     * so only the owner and administrators are shown it; anyone else sees what was sent to them by name.
     *
     * @return list<array{key: string, platform: string, name: string, title: string, what: string, url: string, priority: string, kind: ?string, due: ?Carbon, at: Carbon}>
     */
    public function decisions(Team $team, User $user, bool $approver): array
    {
        return $this->open($team, $user, $approver, 'approval', $approver ? null : 'person');
    }

    /**
     * Every item open for this person, or every one of a kind, ranked for the office.
     *
     * @return list<array{key: string, platform: string, name: string, title: string, what: string, url: string, priority: string, kind: ?string, due: ?Carbon, at: Carbon}>
     */
    private function open(Team $team, User $user, bool $approver, ?string $kind = null, ?string $audience = null): array
    {
        $names = (array) config('ecosystem.platforms', []);

        return $this->visible($team, $user, $approver)->when($kind !== null, fn (Builder $q) => $q->where('kind', $kind))
            ->when($audience !== null, fn (Builder $q) => $q->where('audience', $audience))->limit(500)->get()
            ->map(fn (PlatformActivity $a) => [
                'key' => 'platform:'.$a->platform.':'.$a->external_id,
                'platform' => $a->platform,
                'name' => (string) ($names[$a->platform]['name'] ?? $a->platform),
                'title' => $a->title,
                'what' => $a->what,
                'url' => $a->url,
                'priority' => $a->priority,
                'kind' => $a->kind,
                'due' => $a->due_on,
                'at' => $a->happened_at,
            ])
            ->sortBy([
                fn ($a, $b) => (self::RANK[$a['priority']] ?? 9) <=> (self::RANK[$b['priority']] ?? 9),
                fn ($a, $b) => ($a['due'] === null ? PHP_INT_MAX : $a['due']->timestamp) <=> ($b['due'] === null ? PHP_INT_MAX : $b['due']->timestamp),
                fn ($a, $b) => $a['at']->timestamp <=> $b['at']->timestamp,
            ])->values()->all();
    }

    /**
     * Items this person may see: from a platform the company holds and this person may use (a platform limited to selected people, or
     * one they hold no licence for, shows them nothing), and then for everyone, for owners and admins when they are one, or for them.
     *
     * @return Builder<PlatformActivity>
     */
    private function visible(Team $team, User $user, bool $approver): Builder
    {
        return PlatformActivity::where('team_id', $team->id)
            ->where(function ($q) use ($user, $approver) {
                $q->where('audience', 'everyone')->orWhere(fn ($p) => $p->where('audience', 'person')->where('user_id', $user->id));
                if ($approver) {
                    $q->orWhere('audience', 'approvers');
                }
            })
            ->whereIn('platform', $this->usable($team, $user));
    }

    /**
     * The platforms the company holds that this person may use here. One that cannot be reached right now still counts: the person keeps
     * its work in view, as the office keeps its desk, marked unavailable.
     *
     * @return list<string>
     */
    private function usable(Team $team, User $user): array
    {
        return $this->usable[$team->id.'|'.$user->id] ??= array_values(array_filter($this->held($team), function (string $key) use ($team, $user) {
            $decision = $this->platforms->decideFor($user, $team, $key);

            return $decision->allowed || $decision->reason === AccessDecision::TEMPORARILY_UNAVAILABLE;
        }));
    }

    /**
     * The figures a platform sent, each checked on its own; a bad figure is dropped, never stored, and at most six are kept.
     *
     * @param  list<mixed>  $summary
     * @return list<array{label: string, count: int, amount: ?string, tone: string, url: ?string, audience: string}>
     */
    private function figures(string $platform, array $summary): array
    {
        $figures = [];

        foreach ($summary as $f) {
            if (count($figures) === self::MAX_FIGURES) {
                break;
            }

            if (! is_array($f)) {
                continue;
            }

            $label = is_string($f['label'] ?? null) ? Input::text($f['label']) : '';
            $count = $f['count'] ?? null;
            $tone = $f['tone'] ?? 'normal';
            $audience = $f['audience'] ?? 'everyone';
            $amount = isset($f['amount']) && is_string($f['amount']) ? Input::text($f['amount']) : null;
            $url = $f['url'] ?? null;

            if ($label === '' || mb_strlen($label) > 60 || ! is_int($count) || $count < 0 || $count > 1_000_000_000
                || ! in_array($tone, self::TONES, true) || ! in_array($audience, ['everyone', 'approvers'], true)
                || ($amount !== null && ($amount === '' || mb_strlen($amount) > 40))
                || ($url !== null && ! $this->onPlatform($platform, $url))) {
                continue;
            }

            $figures[] = ['label' => $label, 'count' => $count, 'amount' => $amount, 'tone' => $tone, 'url' => $url, 'audience' => $audience];
        }

        return $figures;
    }

    /**
     * Who a platform says is away, for this company's people only, from today on: user id to the last day away and why.
     *
     * @return array<int, array{until: string, why: string}>
     */
    public function awayIn(Team $team): array
    {
        $today = Rhythm::today()->toDateString();
        $out = [];

        foreach (DB::table('platform_activity_feeds')->where('team_id', $team->id)->whereIn('platform', array_keys(self::AWAY_FROM))->whereIn('platform', $this->held($team))->get(['platform', 'away']) as $feed) {
            foreach ((array) json_decode((string) ($feed->away ?? 'null'), true) as $id => $until) {
                if (is_string($until) && $until >= $today && (! isset($out[(int) $id]) || $out[(int) $id]['until'] < $until)) {
                    $out[(int) $id] = ['until' => $until, 'why' => self::AWAY_FROM[$feed->platform]];
                }
            }
        }

        return $out;
    }

    /**
     * The people a platform says are away, each checked: a real date, someone in this company. Kept as user id to the last day away.
     *
     * @param  list<mixed>  $away
     * @return array<int, string>
     */
    private function away(Team $team, array $away): array
    {
        $wanted = [];

        foreach ($away as $a) {
            $person = is_array($a) && is_string($a['person'] ?? null) && Str::isUuid($a['person']) ? $a['person'] : null;
            $until = is_array($a) && is_string($a['until'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $a['until']) === 1 ? $a['until'] : null;
            $date = $until === null ? null : rescue(fn () => Carbon::createFromFormat('!Y-m-d', $until), null, false);

            if ($person !== null && $date instanceof Carbon && $date->format('Y-m-d') === $until) {
                $wanted[$person] = max($wanted[$person] ?? '', $until);
            }
        }

        $members = $team->allUsers()->pluck('id', 'uuid');
        $out = [];

        foreach ($wanted as $uuid => $until) {
            if (isset($members[$uuid])) {
                $out[(int) $members[$uuid]] = $until;
            }
        }

        return $out;
    }

    /**
     * Keeps each figure's latest value for this week, so next week the card can say what it was.
     *
     * @param  list<array{label: string, count: int}>  $figures
     */
    private function keepWeek(string $platform, Team $team, array $figures): void
    {
        // The week turns at midnight in South Africa, as it does on the platforms: by UTC, a new week's empty count would replace last week's.
        $week = Rhythm::monday()->toDateString();
        $rows = array_map(fn (array $f) => ['team_id' => $team->id, 'platform' => $platform, 'label' => $f['label'], 'week_of' => $week, 'count' => $f['count'], 'created_at' => now(), 'updated_at' => now()], $figures);

        if ($rows !== []) {
            DB::table('platform_figure_weeks')->upsert($rows, ['team_id', 'platform', 'label', 'week_of'], ['count', 'updated_at']);
        }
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
        $kind = $item['kind'] ?? null;
        $due = $item['due'] ?? null;
        $dueOn = $this->dueOn($due);

        if (($kind !== null && ! in_array($kind, PlatformActivity::KINDS, true)) || ($due !== null && $dueOn === null)) {
            return $id;
        }

        if (! $this->complete($title, $what, $audience, $priority, $at) || ! $this->onPlatform($platform, $item['url'] ?? null)) {
            return $id;
        }

        $userId = null;

        if ($audience === 'person') {
            $userId = $this->memberId($team, $item['person'] ?? null);

            if ($userId === null) {
                return $id;
            }
        }

        return [
            'external_id' => $id, 'audience' => $audience, 'user_id' => $userId,
            'title' => mb_substr($title, 0, 160), 'what' => mb_substr($what, 0, 160), 'url' => (string) $item['url'],
            'priority' => $priority, 'kind' => $kind, 'due_on' => $dueOn?->toDateString(), 'happened_at' => $at->gt(now()) ? now() : $at,
        ];
    }

    /** A due date as Y-m-d, or null. createFromFormat rolls 30 February over into March; a date that does not read back the same is not a real date. */
    private function dueOn(mixed $due): ?Carbon
    {
        $dueOn = is_string($due) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) === 1 ? rescue(fn () => Carbon::createFromFormat('!Y-m-d', $due), null, false) : null;

        return $dueOn instanceof Carbon && $dueOn->format('Y-m-d') === $due ? $dueOn : null;
    }

    /**
     * The item says what it is and when, to a known audience, at a known priority.
     *
     * @phpstan-assert-if-true Carbon $at
     */
    private function complete(string $title, string $what, mixed $audience, mixed $priority, ?Carbon $at): bool
    {
        return $title !== '' && $what !== '' && in_array($audience, PlatformActivity::AUDIENCES, true)
            && is_string($priority) && isset(UserNotice::PRIORITIES[$priority]) && $at !== null;
    }

    /** The id of the person an item is for, when they belong to the company. */
    private function memberId(Team $team, mixed $uuid): ?int
    {
        $person = is_string($uuid) ? User::where('uuid', $uuid)->first() : null;

        return $person !== null && $person->belongsToTeam($team) ? $person->id : null;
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
