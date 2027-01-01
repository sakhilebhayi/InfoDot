<?php

namespace App\Services\Growth;

use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The numbers the owner reads every week (market brief, 2026-12-15): how many people arrived, how many built a business here, and how
 * many used it (adopted a process, ran one to the end, asked or answered a question). Each measure is counted for the last complete
 * week (Monday to Sunday, South African time), the week before it, and in all. Work by the official InfoDot account is not counted as
 * a member's: the library it publishes says nothing about whether members use InfoDot.
 */
class WeeklyNumbers
{
    public function __construct(private readonly OnboardingInsights $insights) {}

    /**
     * @return array{from: CarbonImmutable, to: CarbonImmutable, rows: list<array{key: string, label: string, week: int, before: int, total: int}>, retention: list<array{days: int, cohort: int, returned: int, share: ?float}>}
     */
    public function report(?CarbonInterface $now = null): array
    {
        $zone = (string) config('app.display_timezone', 'Africa/Johannesburg');
        $local = CarbonImmutable::instance($now ?? now())->setTimezone($zone);
        $from = $local->startOfWeek(CarbonInterface::MONDAY)->subWeek();
        $to = $from->addWeek()->subSecond();
        $official = User::officialAccountId();

        $rows = [];
        foreach ($this->measures($official) as $key => [$label, $count]) {
            $rows[] = [
                'key' => $key,
                'label' => $label,
                'week' => $count($from, $to),
                'before' => $count($from->subWeek(), $to->subWeek()),
                'total' => $count(null, null),
            ];
        }

        return ['from' => $from, 'to' => $to, 'rows' => $rows, 'retention' => $this->insights->retention()['windows']];
    }

    /** @return array<string, array{0: string, 1: callable(?CarbonImmutable, ?CarbonImmutable): int}> */
    private function measures(?int $official): array
    {
        $between = fn (string $table, string $column) => fn (?CarbonImmutable $from, ?CarbonImmutable $to): Builder => DB::table($table)
            ->when($from, fn (Builder $q) => $q->where($column, '>=', $from->utc()))
            ->when($to, fn (Builder $q) => $q->where($column, '<=', $to->utc()))
            ->whereNotNull($column);
        $notOfficial = fn (Builder $q): Builder => $official === null ? $q : $q->where('user_id', '!=', $official);

        $people = fn (Builder $q): Builder => $official === null ? $q : $q->where('id', '!=', $official);
        // A business's own work: not the businesses of the official account.
        $theirs = fn (Builder $q): Builder => $official === null ? $q : $q->whereNotIn('team_id', DB::table('teams')->where('user_id', $official)->select('id'));

        return [
            'accounts' => ['New accounts', fn ($f, $t) => $people($between('users', 'created_at')($f, $t))->count()],
            'verified' => ['Email confirmed', fn ($f, $t) => $people($between('users', 'email_verified_at')($f, $t))->count()],
            'signed_in' => ['People who signed in', fn ($f, $t) => $notOfficial(DB::table('user_login_days'))
                ->when($f, fn (Builder $q) => $q->where('day', '>=', $f->toDateString()))
                ->when($t, fn (Builder $q) => $q->where('day', '<=', $t->toDateString()))
                ->distinct()->count('user_id')],
            'businesses' => ['Businesses added', fn ($f, $t) => $notOfficial($between('teams', 'created_at')($f, $t))->where('personal_team', false)->count()],
            'described' => ['Businesses described', fn ($f, $t) => $notOfficial($between('onboarding_events', 'occurred_at')($f, $t))->where('step', 'profile_established')->distinct()->count('team_id')],
            'adopted' => ['Processes adopted', fn ($f, $t) => $theirs($between('business_processes', 'created_at')($f, $t))->count()],
            'runs_started' => ['Process runs started', fn ($f, $t) => $theirs($between('process_runs', 'created_at')($f, $t))->count()],
            'runs_finished' => ['Process runs finished', fn ($f, $t) => $theirs($between('process_runs', 'completed_at')($f, $t))->count()],
            'questions' => ['Questions from members', fn ($f, $t) => $notOfficial($between('questions', 'created_at')($f, $t))->count()],
            'answers' => ['Answers from members', fn ($f, $t) => $notOfficial($between('answers', 'created_at')($f, $t))->count()],
            'bookings' => ['Bookings made', fn ($f, $t) => $between('bookings', 'created_at')($f, $t)->count()],
        ];
    }
}
