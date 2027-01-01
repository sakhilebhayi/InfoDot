<?php

namespace App\Services\Manage;

use App\Models\BusinessProcess;
use App\Models\EmailSuppression;
use App\Models\MemberFollowUp;
use App\Models\ProcessRun;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\Journey;
use App\Services\Journey\JourneyMailer;
use App\Support\GettingStarted;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Every member of InfoDot and how far they got, read from what InfoDot already keeps. The official account is never a member here. The
 * business and what its page still needs come from the same rules the next-step emails use, so the page and the emails cannot disagree.
 * What is not on record is null ("Not known"), never a guess.
 *
 * @phpstan-type Member array{id: int, name: string, business: ?Team, joined: CarbonInterface, last_seen: ?CarbonInterface, came_back: ?bool, stage: string, missing: list<string>, leave: bool, emailed_at: ?CarbonInterface, reminder: ?CarbonInterface, write_from: ?CarbonInterface, back_after_email: bool, status: string, next: string}
 */
class Members
{
    /** How far somebody got, in order; each is what they have still to do. */
    public const STAGES = ['confirm' => 'Address not confirmed', 'business' => 'No business added', 'page' => 'Business page unfinished', 'start' => 'No process started', 'finish' => 'Process not finished', 'going' => 'Finished a process'];

    /** The moment every account was given when "last active" was added (2026-12-05). It says nothing about the person, so it is not used. */
    public const FILLED_IN = '2026-12-05 00:11:50';

    public function __construct(private readonly JourneyMailer $mailer) {}

    /** @return Collection<int, covariant Member> newest first */
    public function all(): Collection
    {
        $official = User::officialAccountId();
        $users = User::query()->when($official, fn ($q) => $q->whereKeyNot($official))
            ->with(['ownedTeams.profile', 'teams.profile', 'teams.users'])->latest('created_at')->latest('id')->get();

        $days = DB::table('user_login_days')->selectRaw('user_id, max(day) as last')->groupBy('user_id')->pluck('last', 'user_id');
        $platforms = DB::table('sso_platform_sessions')->selectRaw('user_id, max(last_issued_at) as last')->groupBy('user_id')->pluck('last', 'user_id');
        $emails = DB::table('journey_emails')->where('status', 'sent')->orderBy('sent_at')->get(['user_id', 'sequence', 'step', 'sent_at'])->groupBy('user_id');
        $decisions = MemberFollowUp::query()->whereIn('id', MemberFollowUp::query()->selectRaw('max(id)')->groupBy('user_id'))->get()->keyBy('user_id');
        $blocked = EmailSuppression::query()->pluck('email')->flip();
        $runs = $this->runs();

        return $users->map(function (User $user) use ($days, $platforms, $emails, $decisions, $blocked, $runs): array {
            $business = GettingStarted::managedBusiness($user);
            $missing = $business === null ? [] : Journey::missingEssentials($business, $business->profile);
            $stage = $this->stage($user, $business, $missing, $runs);
            $seen = $this->lastSeen($user, $days[$user->id] ?? null, $platforms[$user->id] ?? null);
            $sent = $emails->get($user->id, collect());
            $emailed = $sent->isEmpty() ? null : Carbon::parse($sent->last()->sent_at);
            $isBlocked = $blocked->has(mb_strtolower(trim((string) $user->email)));
            $reminder = in_array($stage, ['confirm', 'business', 'page'], true) ? $this->mailer->nextFixedEmail($user, $business, $sent, $isBlocked) : null;
            // Nobody writes to an address that was never confirmed (owner, 2027-01-01), so there is no day for it.
            $writeFrom = $stage === 'confirm' ? null : $this->mailer->roomToWriteFrom($user, $business, $sent, $isBlocked || ! in_array($stage, ['business', 'page'], true));
            $decision = $decisions->get($user->id);

            return [
                'id' => $user->id, 'name' => (string) $user->name, 'business' => $business, 'joined' => $user->created_at ?? now(), 'last_seen' => $seen,
                // Nobody can come back on the day they joined, so that day is not held against them.
                'came_back' => $seen === null || $user->created_at->isToday() ? null : $seen->toDateString() > $user->created_at->toDateString(),
                'stage' => $stage, 'missing' => $missing, 'leave' => $user->isSuspended() || ($stage !== 'confirm' && $user->journey_emails_off_at !== null), 'emailed_at' => $emailed, 'reminder' => $reminder, 'write_from' => $writeFrom,
                'back_after_email' => $emailed !== null && $seen !== null && $seen->gt($emailed),
                'status' => $decision !== null && ($decision->stage === $stage || $decision->status === MemberFollowUp::LEAVE_ALONE) ? $decision->status : MemberFollowUp::TO_DO,
                'next' => $this->next($user, $stage, $missing, $reminder, $writeFrom),
            ];
        });
    }

    /**
     * How many members reached each step, in order. Everybody who is past a step has reached it, so no step is larger than the one before.
     *
     * @param  Collection<int, covariant Member>  $members
     * @return list<array{label: string, people: int, stopped: int, most: bool}>
     */
    public function journey(Collection $members): array
    {
        $at = $members->countBy('stage');
        $labels = ['Signed up', 'Confirmed their address', 'Added a business', 'Finished the business page', 'Started a process', 'Finished a process'];
        $left = $members->count();
        $steps = [];

        foreach (array_keys(self::STAGES) as $i => $stage) {
            $before = $i === 0 ? 0 : (int) $at->get(array_keys(self::STAGES)[$i - 1], 0);
            $left -= $before;
            $steps[] = ['label' => $labels[$i], 'people' => $left, 'stopped' => $before, 'most' => false];
        }

        $most = collect($steps)->max('stopped');

        return array_map(fn (array $s) => ['most' => $most > 1 && $s['stopped'] === $most] + $s, $steps);
    }

    /**
     * The businesses that started a process, and whether they finished one. A list of the usual week starts by itself, so it does not count.
     *
     * @return Collection<int|string, int> team id to the number of finished runs
     */
    private function runs(): Collection
    {
        return ProcessRun::query()->whereIn('process_id', BusinessProcess::query()->whereNull('usual')->select('id'))
            ->selectRaw("team_id, sum(case when status = '".ProcessRun::DONE."' then 1 else 0 end) as finished")->groupBy('team_id')
            ->toBase()->pluck('finished', 'team_id')->map(fn ($n) => (int) $n);
    }

    /**
     * @param  list<string>  $missing
     * @param  Collection<int|string, int>  $runs
     */
    private function stage(User $user, ?Team $business, array $missing, Collection $runs): string
    {
        return match (true) {
            $user->email_verified_at === null => 'confirm',
            $business === null => 'business',
            $missing !== [] => 'page',
            ! $runs->has($business->id) => 'start',
            $runs[$business->id] === 0 => 'finish',
            default => 'going',
        };
    }

    /** The latest sign of the person: using InfoDot, signing in, or signing in to another Dot platform through it. */
    private function lastSeen(User $user, ?string $day, ?string $platform): ?CarbonInterface
    {
        $active = $user->last_active_at?->format('Y-m-d H:i:s') === self::FILLED_IN ? null : $user->last_active_at;

        return collect([$active, $day === null ? null : Carbon::parse($day), $platform === null ? null : Carbon::parse($platform)])
            ->filter()->sortBy(fn (CarbonInterface $at) => $at->getTimestamp())->last();
    }

    /** @param list<string> $missing */
    private function next(User $user, string $stage, array $missing, ?CarbonInterface $reminder, ?CarbonInterface $writeFrom): string
    {
        return match (true) {
            $user->isSuspended() => 'This account is suspended. Leave it alone.',
            $reminder !== null && $reminder->lte(now()) => 'Wait: an email goes out today',
            $reminder !== null => 'Wait: reminder due '.$reminder->copy()->setTimezone((string) config('app.display_timezone', 'Africa/Johannesburg'))->format('j M'),
            $stage === 'confirm' => 'Nothing to do. They never confirmed their address, so we do not write to them.',
            $user->journey_emails_off_at !== null => 'They stopped the guidance emails. Wait until they write to you.',
            $stage !== 'going' && $writeFrom !== null => 'Wait: you can write from '.$writeFrom->copy()->setTimezone((string) config('app.display_timezone', 'Africa/Johannesburg'))->format('j M'),
            $stage === 'business' => 'Ask what stopped them from adding a business',
            $stage === 'page' => 'Help them finish the page',
            $stage === 'start' => 'Suggest a first process',
            $stage === 'finish' => 'Ask how the process is going',
            default => 'Nothing to do',
        };
    }
}
