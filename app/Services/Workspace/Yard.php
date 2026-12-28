<?php

namespace App\Services\Workspace;

use App\Models\BookingSetting;
use App\Models\Team;
use App\Models\User;
use App\Services\Platforms\CompanyCatalogue;
use App\Support\Processes\Rhythm;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Digital office, B28 layout: the pieces the office page adds around the departments O2 already builds. The week (what falls due on each
 * day, read from the same attention lines), who in the company is signed in, and the rooms the business could add. Nothing is invented:
 * a day with nothing due says so, a person never seen has no time, and a suggestion is a real platform the company does not hold yet.
 */
class Yard
{
    /** A person counts as in when their last request was this recent. */
    public const ONLINE_MINUTES = 5;

    /** Rooms suggested in the empty plot. */
    public const SUGGESTIONS = 2;

    /**
     * Monday to Sunday of this week, each with how many attention lines fall due that day, and how many were already overdue before Monday.
     *
     * The day is South Africa's, as the greeting beside it: in universal time the week changed day two hours after midnight.
     *
     * @param  list<array<string, mixed>>  $attention  Office::for()['attention']
     * @return array{from: Carbon, to: Carbon, before: int, days: list<array{date: Carbon, due: int, today: bool, past: bool}>}
     */
    public function week(array $attention): array
    {
        $today = Carbon::instance(Rhythm::today());
        $monday = Carbon::instance(Rhythm::monday());
        $dues = collect($attention)->pluck('due')->filter(fn ($d) => $d instanceof Carbon);

        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $monday->copy()->addDays($i);
            $days[] = ['date' => $day, 'due' => $dues->filter(fn (Carbon $d) => $d->isSameDay($day))->count(), 'today' => $day->isSameDay($today), 'past' => $day->lt($today)];
        }

        return ['from' => $monday, 'to' => $monday->copy()->addDays(6), 'before' => $dues->filter(fn (Carbon $d) => $d->lt($monday))->count(), 'days' => $days];
    }

    public function __construct(private PlatformActivityFeed $feed) {}

    /**
     * The company's people with their role, when each was last active (from their sign-in sessions) and, when Dot.HR reports it, the last
     * day of leave of anyone on leave today. Only for someone who manages the company: a member does not see when colleagues were last in.
     *
     * @param  Collection<int, User>  $people
     * @return list<array{user: User, role: string, online: bool, seen: ?Carbon, away: ?Carbon}>
     */
    public function people(Team $team, Collection $people): array
    {
        $seen = collect();

        if (config('session.driver') === 'database') {
            $seen = DB::table(config('session.table', 'sessions'))->whereIn('user_id', $people->pluck('id'))
                ->groupBy('user_id')->selectRaw('user_id, max(last_activity) as at')->pluck('at', 'user_id');
        }

        $away = $this->feed->awayIn($team);
        $zone = BookingSetting::forTeam($team)->zone();

        return $people->map(function (User $person) use ($team, $seen, $away, $zone) {
            $at = isset($seen[$person->id]) ? Carbon::createFromTimestamp((int) $seen[$person->id], $zone) : null;

            return [
                'user' => $person,
                'role' => $person->ownsTeam($team) ? 'Owner' : (string) ($person->teamRole($team)->name ?? 'Member'),
                'online' => $at !== null && $at->gte(now()->subMinutes(self::ONLINE_MINUTES)),
                'seen' => $at,
                'away' => isset($away[$person->id]) ? Carbon::createFromFormat('!Y-m-d', $away[$person->id]['until']) : null,
            ];
        })->sortByDesc(fn (array $p) => [$p['online'], $p['seen']->timestamp ?? 0])->values()->all();
    }

    /**
     * Platforms the company does not hold that would add a room to the office, ones it can switch on for nothing first.
     *
     * @param  Collection<string, array<string, mixed>>  $rows  CompanyCatalogue rows
     * @return list<array{platform: string, name: string, about: string, logo: ?string, url: string}>
     */
    public function suggestions(Collection $rows): array
    {
        $office = collect(Office::DEPARTMENTS)->pluck('platforms')->flatten()->all();

        return $rows->filter(fn (array $row, string $key) => $row['held'] !== true && in_array($key, $office, true))
            ->sortBy(fn (array $row) => in_array($row['state'], CompanyCatalogue::SWITCHABLE, true) ? 0 : 1)
            ->take(self::SUGGESTIONS)
            ->map(fn (array $row, string $key) => ['platform' => $key, 'name' => (string) $row['name'], 'about' => (string) $row['tagline'], 'logo' => Office::logo($key), 'url' => route('platforms.show', $key)])
            ->values()->all();
    }
}
