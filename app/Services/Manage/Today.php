<?php

namespace App\Services\Manage;

use App\Models\SupportEnquiry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * How InfoDot is doing today, in one sentence and a few figures. Every figure is a count of people on record; what was never recorded says so.
 *
 * @phpstan-import-type Member from Members
 */
class Today
{
    /**
     * @param  Collection<int, covariant Member>  $members
     * @return array{headline: string, lines: list<string>, members: int, joined: int, joined_before: int, known: int, back: int, week: int, month: int, closed: int, closed_since: string}
     */
    public function for(Collection $members, int $forYou): array
    {
        $known = $members->whereNotNull('came_back');
        $back = $known->where('came_back', true)->count();
        $joined = $members->filter(fn (array $m) => $m['joined']->gte(now()->subDays(30)))->count();
        $before = $members->filter(fn (array $m) => $m['joined']->lt(now()->subDays(30)) && $m['joined']->gte(now()->subDays(60)))->count();
        $seen = fn (int $days): int => $members->filter(fn (array $m) => $m['last_seen']?->gte(now()->subDays($days)) === true)->count();
        $emailed = $members->filter(fn (array $m) => $m['emailed_at']?->gte(now()->subDays(7)) === true);

        $lines = [];
        if ($emailed->isNotEmpty()) {
            $returned = $emailed->where('back_after_email', true)->count();
            $lines[] = $this->people($emailed->count()).' got an email in the last 7 days, and '.($returned === 0 ? 'nobody has' : $returned.' '.($returned === 1 ? 'has' : 'have')).' come back since.';
        }
        $lines[] = $forYou === 0 ? 'Nobody is waiting for you today.' : ($forYou === 1 ? '1 person is' : $forYou.' people are').' waiting for you.';

        return [
            'headline' => match (true) {
                $members->isEmpty() => 'Nobody has joined InfoDot yet',
                $known->count() >= Attention::MIN_PEOPLE && $back * 2 < $known->count() => 'Most people do not come back after they join',
                $joined === 0 => 'Nobody has joined in the last 30 days',
                $joined > $before => 'More people are joining than last month',
                default => $joined === 1 ? '1 person joined in the last 30 days' : $joined.' people joined in the last 30 days',
            },
            'lines' => $lines, 'members' => $members->count(), 'joined' => $joined, 'joined_before' => $before,
            'known' => $known->count(), 'back' => $back, 'week' => $seen(7), 'month' => $seen(30),
            'closed' => DB::table('account_closures')->count(),
            'closed_since' => $this->countingSince(),
        ];
    }

    /** @return array{platforms: int, emailed: int, returned: int, support: int, friction: bool} */
    public function facts(Collection $members): array
    {
        $emailed = $members->whereNotNull('emailed_at');

        return [
            'platforms' => DB::table('sso_platform_sessions')->whereIn('user_id', $members->pluck('id'))->distinct()->count('user_id'),
            'emailed' => $emailed->count(), 'returned' => $emailed->where('back_after_email', true)->count(),
            'support' => SupportEnquiry::query()->whereNotIn('status', [SupportEnquiry::RESOLVED, SupportEnquiry::CLOSED])->count(),
            'friction' => (bool) config('ux.enabled'),
        ];
    }

    /** The day closed accounts began to be counted: the day the switch for this page was registered. */
    private function countingSince(): string
    {
        $at = DB::table('platform_features')->where('platform_key', 'infodot')->where('key', ManageFeature::KEY)->value('created_at');

        return now()->parse($at)->setTimezone((string) config('app.display_timezone', 'Africa/Johannesburg'))->format('j F Y');
    }

    private function people(int $n): string
    {
        return $n === 1 ? '1 person' : $n.' people';
    }
}
