<?php

namespace App\Services\Manage;

use App\Models\MemberFollowUp;
use App\Models\SupportEnquiry;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What needs the owner's attention: plain rules, each with the number behind it. Nothing is guessed; a possible cause is said to be one. A
 * rule about a pattern needs at least MIN_PEOPLE people. People waiting for an answer come first, then whatever touches the most people.
 *
 * @phpstan-import-type Member from Members
 *
 * @phpstan-type Advice array{key: string, title: string, why: string, who_label: string, who: string, cause: string, do: string, measure: string, action: string, url: string, urgent: bool, people: int}
 */
class Attention
{
    public const LIMIT = 3;

    public const MIN_PEOPLE = 3;

    public const QUIET_DAYS = 14;

    /**
     * @param  Collection<int, covariant Member>  $members
     * @return list<Advice>
     */
    public function for(Collection $members): array
    {
        return collect([$this->support(), $this->failedEmails(), $this->notReturning($members), $this->stuck($members), $this->waiting($members), $this->nobodyJoins($members)])
            ->filter()->sortBy([['urgent', 'desc'], ['people', 'desc']])->take(self::LIMIT)->values()->all();
    }

    /** @return Advice|null */
    private function support(): ?array
    {
        $n = SupportEnquiry::query()->whereNull('first_response_at')->whereNotIn('status', [SupportEnquiry::RESOLVED, SupportEnquiry::CLOSED])->count();

        return $n === 0 ? null : $this->advice('support', $this->people($n, 'person is', 'people are').' waiting for an answer from support', 'They asked for help and have heard nothing yet.',
            $this->count($n, 'message').' without an answer', 'The message may not have been seen.', 'Answer the oldest one first.', 'No message is waiting', 'Open the support desk', route('admin.support'), $n, true);
    }

    /** @return Advice|null */
    private function failedEmails(): ?array
    {
        $n = DB::table('journey_emails')->where('status', 'failed')->where('updated_at', '>=', now()->subDays(7))->distinct()->count('user_id');

        return $n === 0 ? null : $this->advice('emails', 'Some emails could not be sent', 'These people did not get the help meant for them.',
            $this->count($n, 'person', 'people').' in the last 7 days', 'The address may be wrong, or the mail server was not reachable.', 'Look at which emails failed. InfoDot tries each one up to three times.', 'No failed emails in the next 7 days', 'Open the emails', route('admin.growth', ['tab' => 'emails']), $n, true);
    }

    /**
     * @param  Collection<int, covariant Member>  $members
     * @return Advice|null
     */
    private function notReturning(Collection $members): ?array
    {
        $known = $members->whereNotNull('came_back');
        $away = $known->where('came_back', false);
        $n = $away->count();

        if ($n < self::MIN_PEOPLE || $n * 2 < $known->count()) {
            return null;
        }

        // Only people who may be written to, and not before the limit of the emails leaves room for it.
        $open = $away->filter(fn (array $m) => $m['stage'] !== 'confirm' && ! $m['leave']);
        $from = $open->pluck('write_from')->filter()->max();
        $do = match (true) {
            $open->isEmpty() => 'Look at what a new member sees first. None of these people can be written to: they have not confirmed their address, or they stopped the emails.',
            $from === null => 'Write one by one to those who confirmed their address, and ask what they were looking for.',
            default => 'Give the emails time. From '.$this->moment($from).', write to those who confirmed their address and have not returned.',
        };

        return $this->advice('away', 'Most people do not come back after the first day', 'InfoDot can only help a business that returns to it.',
            $n.' of the '.$known->count().' people whose visits are on record', 'They may not see what to do next.', $do,
            'More than '.($known->count() - $n).' of the '.$known->count().' come back', 'See these people', route('admin.manage', ['show' => 'away']).'#people', $n);
    }

    /**
     * @param  Collection<int, covariant Member>  $members
     * @return Advice|null
     */
    private function stuck(Collection $members): ?array
    {
        $stage = $members->where('stage', '!=', 'going')->countBy('stage')->sortDesc()->keys()->first();
        $n = $members->where('stage', $stage)->count();

        if ($stage === null || $n < self::MIN_PEOPLE) {
            return null;
        }

        $order = array_keys(Members::STAGES);
        $reached = $members->filter(fn (array $m) => array_search($m['stage'], $order, true) >= array_search($stage, $order, true))->count();
        [$title, $why, $cause, $do, $measure] = match ($stage) {
            'confirm' => ['have not confirmed their email address', 'They cannot use InfoDot until they do.', 'The email may be in their spam folder, or the address may have a mistake in it.', 'Check that the confirmation email arrives in Gmail and Outlook.', 'confirmed addresses'],
            'business' => ['have not added a business', 'InfoDot has nothing to work with until there is one.', 'They may not have a business yet, or may not see that an idea is enough.', 'Sign up as a new member would, and see where adding a business is unclear.', 'people with a business'],
            'page' => ['have not finished their business page', 'An unfinished page is harder for customers to find and trust.', 'The page may ask for things people do not have at hand.', $this->mostMissing($members), 'finished pages'],
            'start' => ['have not started a business process', 'Processes are how InfoDot helps a business run.', 'They may not know which one to begin with.', 'Suggest one process to each of them that fits their kind of business.', 'businesses with a process'],
            default => ['started a process and have not finished it', 'The help only counts when the work gets done.', 'A step may be unclear, or may take longer than they have.', 'Ask them which step they are at.', 'businesses that finished a process'],
        };

        return $this->advice('stage_'.$stage, $n.' of '.$reached.' people '.$title, $why, $this->count($n, 'person', 'people').' stopped here', $cause, $do,
            'More '.$measure.' than the '.($reached - $n).' today', 'See these people', route('admin.manage', ['show' => $stage]).'#people', $n);
    }

    /**
     * People no email will reach any more, so only the owner can.
     *
     * @param  Collection<int, covariant Member>  $members
     * @return Advice|null
     */
    private function waiting(Collection $members): ?array
    {
        $n = $this->forYou($members)->count();

        return $n === 0 ? null : $this->advice('yours', $this->people($n, 'person is', 'people are').' waiting for you', 'No automatic email is planned for them, so nobody else will follow up.',
            $this->count($n, 'person', 'people').' still to do', 'The emails have been sent, or there is none for where they are.', 'Work through the list and set each one to contacted or done.', 'Nobody is left on the to do list', 'See these people', route('admin.manage', ['show' => 'yours']).'#people', $n);
    }

    /**
     * @param  Collection<int, covariant Member>  $members
     * @return Advice|null
     */
    private function nobodyJoins(Collection $members): ?array
    {
        if ($members->isEmpty() || $members->contains(fn (array $m) => $m['joined']->gte(now()->subDays(self::QUIET_DAYS)))) {
            return null;
        }

        $month = $members->filter(fn (array $m) => $m['joined']->gte(now()->subDays(30)))->count();

        return $this->advice('joins', 'Nobody has joined in the last two weeks', 'Fewer new people means fewer businesses to help and learn from.',
            'Nobody in 14 days, '.$month.' in the last 30', 'Fewer people may be seeing InfoDot, or the sign-up page may put them off.', 'Check which links brought people in before, and use those again.', 'At least 2 people join in a week', 'See where people come from', route('admin.growth', ['tab' => 'channels']), 0, false, 'How many joined');
    }

    /**
     * Members the owner has to act on: still to do, a confirmed address (nobody writes to any other), not suspended, not somebody who stopped the guidance emails, no email on the way and room for one more within the limit.
     *
     * @param  Collection<int, covariant Member>  $members
     * @return Collection<int, covariant Member>
     */
    public function forYou(Collection $members): Collection
    {
        return $members->filter(fn (array $m) => ! in_array($m['stage'], ['confirm', 'going'], true) && $m['status'] === MemberFollowUp::TO_DO && $m['reminder'] === null && $m['write_from'] === null && ! $m['leave']);
    }

    /** @param Collection<int, covariant Member> $members */
    private function mostMissing(Collection $members): string
    {
        $missing = $members->where('stage', 'page')->flatMap(fn (array $m) => $m['missing'])->countBy()->sortDesc();
        $most = str_replace(['your', 'you'], ['their', 'them'], (string) $missing->keys()->first());

        return 'Look at why '.$most.' is left out most ('.$this->count((int) $missing->first(), 'page').').';
    }

    /** @return Advice */
    private function advice(string $key, string $title, string $why, string $who, string $cause, string $do, string $measure, string $action, string $url, int $people, bool $urgent = false, string $label = 'Who'): array
    {
        return ['key' => $key, 'title' => $title, 'why' => $why, 'who_label' => $label, 'who' => $who, 'cause' => $cause, 'do' => $do, 'measure' => $measure, 'action' => $action, 'url' => $url, 'urgent' => $urgent, 'people' => $people];
    }

    private function people(int $n, string $one, string $many): string
    {
        return $n.' '.($n === 1 ? $one : $many);
    }

    private function count(int $n, string $one, ?string $many = null): string
    {
        return $n.' '.($n === 1 ? $one : ($many ?? $one.'s'));
    }

    /** The day and the first full hour that is not too early. */
    private function moment(CarbonInterface $at): string
    {
        return $at->copy()->ceilHour()->setTimezone((string) config('app.display_timezone', 'Africa/Johannesburg'))->format('j F, H:i');
    }
}
