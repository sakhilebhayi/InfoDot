<?php

namespace App\Services\Journey;

use App\Mail\JourneyMail;
use App\Models\EmailSuppression;
use App\Models\JourneyEmail;
use App\Models\SavedSolution;
use App\Models\SsoPlatformSession;
use App\Models\Team;
use App\Models\User;
use App\Services\Onboarding\Joining;
use App\Support\GettingStarted;
use App\Support\MailText;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Decides who is due which journey email, and sends it. Event-driven: every run re-reads the person's real situation (Journey facts), so an
 * email whose purpose is already met is never sent. Written once per person, sequence and step; a failed send is retried a few times; one
 * email per person per `min_gap_hours` and `max_per_week` in seven days; guidance emails respect the person's opt-out and any suppressed address.
 */
class JourneyMailer
{
    /**
     * @return list<array{user: int, sequence: string, step: string}> what was (or, in a dry run, would be) sent
     */
    public function run(bool $dryRun = false, ?CarbonInterface $now = null): array
    {
        if (! config('journey_mail.enabled') && ! $dryRun) {
            return [];
        }

        $now ??= now();
        $limit = (int) config('journey_mail.per_run');
        $done = [];
        $since = $now->copy()->subDays((int) config('journey_mail.max_age_days'));

        $candidates = User::query()
            ->whereNull('suspended_at')
            ->where(fn ($q) => $q->where('created_at', '>=', $since)
                ->orWhere('email_verified_at', '>=', $since)
                ->orWhere('last_active_at', '<=', $now->copy()->subDays(7)))
            ->orderBy('id')
            ->lazyById(200);

        foreach ($candidates as $user) {
            if (count($done) >= $limit) {
                break;
            }

            try {
                $due = $this->nextDue($user, $now);
                $counts = $due !== null && ($dryRun || $this->send($user, $due, $now));
            } catch (\Throwable $e) {
                // One person whose situation cannot be read must not keep the others from their email.
                report($e);

                continue;
            }

            if ($counts) {
                $done[] = ['user' => $user->id, 'sequence' => $due['sequence'], 'step' => $due['step']];
            }
        }

        return $done;
    }

    /** @return array{sequence: string, step: string, copy: array<string, mixed>, url: string, extra: list<string>}|null */
    public function nextDue(User $user, CarbonInterface $now): ?array
    {
        if ($this->inGap($user, $now)) {
            return null;
        }

        $journey = Journey::for($user);

        foreach (config('journey_mail.sequences') as $key => $sequence) {
            if (! $this->mayReceive($user, $key, $sequence)) {
                continue;
            }
            if (EmailSuppression::covers($user->email)) {
                return null;
            }

            $due = $this->dueIn($key, $sequence, $user, $journey, $now);

            if ($due !== null) {
                return $due;
            }
        }

        return null;
    }

    /**
     * When the next of the fixed emails (confirm your address, business profile) goes to this person, for the page that lists who to follow
     * up; in the past when it goes with the next run, null when none is coming. It follows the rules of nextDue() and the tests hold the two
     * together. What was sent and whether the address is blocked are given, so a list of people does not ask for them one by one.
     *
     * @param  Collection<int, \stdClass>  $sent  the emails sent to this person, oldest first
     */
    public function nextFixedEmail(User $user, ?Team $business, Collection $sent, bool $blocked): ?CarbonInterface
    {
        return $this->nextFixed($user, $business, $sent, $blocked)['at'] ?? null;
    }

    /**
     * From when somebody at InfoDot may write to this person without going over the limits these emails keep: after the fixed emails still to
     * come, and with every email already sent counted. Null when the limits leave room now.
     *
     * @param  Collection<int, \stdClass>  $sent  the emails sent to this person, oldest first
     */
    public function roomToWriteFrom(User $user, ?Team $business, Collection $sent, bool $blocked): ?CarbonInterface
    {
        $all = $sent->values();
        while (($next = $this->nextFixed($user, $business, $all, $blocked)) !== null) {
            $all = $all->concat([(object) ['sequence' => $next['sequence'], 'step' => $next['step'], 'sent_at' => $next['at']->max(now())]]);
        }

        $times = $all->map(fn ($row) => Carbon::parse($row->sent_at))->sortBy(fn (Carbon $at) => $at->getTimestamp())->values();
        $most = (int) config('journey_mail.max_per_week');
        $from = collect([
            $times->last()?->copy()->addHours((int) config('journey_mail.min_gap_hours')),
            $times->count() >= $most ? $times->get($times->count() - $most)->copy()->addDays(7) : null,
        ])->filter()->sortBy(fn (Carbon $at) => $at->getTimestamp())->last();

        return $from?->isFuture() ? $from : null;
    }

    /**
     * @param  Collection<int, \stdClass>  $sent
     * @return array{sequence: string, step: string, at: CarbonInterface}|null
     */
    private function nextFixed(User $user, ?Team $business, Collection $sent, bool $blocked): ?array
    {
        $key = $user->email_verified_at === null ? 'verify' : 'profile';
        $sequence = config('journey_mail.sequences.'.$key);
        $anchor = $key === 'verify' ? $user->created_at : $user->email_verified_at;

        if (! config('journey_mail.enabled') || $user->isSuspended() || ! $this->mayReceive($user, $key, $sequence) || $blocked) {
            return null;
        }

        $times = $sent->mapWithKeys(fn ($row) => [$row->sequence.':'.$row->step => Carbon::parse($row->sent_at)]);
        $hoursBefore = 0;
        $before = null;

        foreach ($sequence['steps'] as $step => $builtIn) {
            if (isset($builtIn['needs_business']) && $builtIn['needs_business'] !== ($business !== null)) {
                continue;
            }
            $copy = JourneyMailSettings::step($key, $step, $builtIn);
            $step = $builtIn['records_as'] ?? $step;
            if ($copy === null) {
                continue;
            }

            $between = (int) $copy['after_hours'] - $hoursBefore;
            $previous = $before === null ? null : $times->get($key.':'.$before);
            $hoursBefore = (int) $copy['after_hours'];
            $before = $step;

            if ($times->has($key.':'.$step)) {
                continue;
            }

            $recent = $times->filter(fn (Carbon $at) => $at->gt(now()->subDays(7)))->sort()->values();
            $at = collect([
                $anchor->copy()->addHours((int) $copy['after_hours']),
                $previous?->copy()->addHours(max(0, $between)),
                $recent->last()?->copy()->addHours((int) config('journey_mail.min_gap_hours')),
                $recent->count() >= (int) config('journey_mail.max_per_week') ? $recent->get($recent->count() - (int) config('journey_mail.max_per_week'))->copy()->addDays(7) : null,
            ])->filter()->sortBy(fn (CarbonInterface $t) => $t->getTimestamp())->last();

            return $anchor->lt($at->copy()->subDays((int) config('journey_mail.max_age_days'))) ? null : ['sequence' => $key, 'step' => (string) $step, 'at' => $at];
        }

        return null;
    }

    /**
     * Whether this person may get emails of this sequence at all: staff have not switched it off, and guidance goes
     * only to a confirmed person who has not turned it off (the confirmation reminder is transactional and always may).
     *
     * @param  array<string, mixed>  $sequence
     */
    private function mayReceive(User $user, string $key, array $sequence): bool
    {
        if (! JourneyMailSettings::sequenceEnabled($key)) {
            return false;
        }

        return (bool) $sequence['transactional'] || ($user->journey_emails_off_at === null && $user->email_verified_at !== null);
    }

    /**
     * The email of this sequence that is due now and not yet sent, if any.
     *
     * @param  array<string, mixed>  $sequence
     * @param  array<string, mixed>  $journey
     * @return array{sequence: string, step: string, copy: array<string, mixed>, url: string, extra: list<string>}|null
     */
    private function dueIn(string $key, array $sequence, User $user, array $journey, CarbonInterface $now): ?array
    {
        return match ($key) {
            'stalled' => $this->unsent($user, $this->stalled($user, $sequence, $now)),
            'education' => $this->unsent($user, $this->education($user, $now, (int) $sequence['after_days'])),
            'inactive' => $this->inactive($user, $sequence, $now),
            default => $this->anchored($key, $sequence, $user, $journey, $now),
        };
    }

    /**
     * @param  array{sequence: string, step: string, copy: array<string, mixed>, url: string, extra: list<string>}|null  $due
     * @return array{sequence: string, step: string, copy: array<string, mixed>, url: string, extra: list<string>}|null
     */
    private function unsent(User $user, ?array $due): ?array
    {
        return $due !== null && ! $this->already($user, $due['sequence'], $due['step']) ? $due : null;
    }

    /**
     * "Gone quiet": the first step whose days of silence have passed and that was not sent yet.
     *
     * @param  array<string, mixed>  $sequence
     * @return array{sequence: string, step: string, copy: array<string, mixed>, url: string, extra: list<string>}|null
     */
    private function inactive(User $user, array $sequence, CarbonInterface $now): ?array
    {
        $active = $this->lastSeen($user);
        if ($active === null || $user->email_verified_at === null) {
            return null;
        }
        foreach ($sequence['steps'] as $step => $builtIn) {
            $copy = JourneyMailSettings::step('inactive', $step, $builtIn);

            if ($copy !== null && $active->lte($now->copy()->subDays((int) $copy['after_days'])) && ! $this->already($user, 'inactive', $step)) {
                return ['sequence' => 'inactive', 'step' => $step, 'copy' => $copy, 'url' => route('dashboard'), 'extra' => []];
            }
        }

        return null;
    }

    /**
     * The fixed-step sequences (verify, profile, platforms, team): each counts its hours from one moment, and only while
     * the journey is at the stage the sequence is about and that moment is recent enough.
     *
     * @param  array<string, mixed>  $sequence
     * @param  array<string, mixed>  $journey
     * @return array{sequence: string, step: string, copy: array<string, mixed>, url: string, extra: list<string>}|null
     */
    private function anchored(string $key, array $sequence, User $user, array $journey, CarbonInterface $now): ?array
    {
        $anchor = $this->anchorFor($key, $user, collect($journey['stages'])->pluck('state', 'key')->all(), $now->copy()->subDays((int) config('journey_mail.max_age_days')));

        if ($anchor === null) {
            return null;
        }

        $business = $journey['business'];
        $hoursBefore = 0;
        $before = null;

        foreach ($sequence['steps'] as $step => $builtIn) {
            if (isset($builtIn['needs_business']) && $builtIn['needs_business'] !== ($business !== null)) {
                continue;
            }
            $copy = JourneyMailSettings::step($key, $step, $builtIn);
            $step = $builtIn['records_as'] ?? $step;
            if ($copy === null) {
                continue;
            }

            // Somebody the emails reach long after the moment they count from still gets the same days between one and the next.
            $between = (int) $copy['after_hours'] - $hoursBefore;
            $early = $before !== null && JourneyEmail::query()->where(['user_id' => $user->id, 'sequence' => $key, 'step' => $before, 'status' => 'sent'])
                ->where('sent_at', '>', $now->copy()->subHours(max(0, $between)))->exists();
            $hoursBefore = (int) $copy['after_hours'];
            $before = $step;

            if (! $early && $anchor->copy()->addHours((int) $copy['after_hours'])->lte($now) && ! $this->already($user, $key, $step)) {
                return ['sequence' => $key, 'step' => $step, 'copy' => self::fill($copy, $business), 'url' => $this->urlFor($key, $journey), 'extra' => []];
            }
        }

        return null;
    }

    /** @param array<string, string> $states the journey's stage states by key */
    private function anchorFor(string $key, User $user, array $states, CarbonInterface $maxAge): ?CarbonInterface
    {
        $verified = $user->email_verified_at;
        $open = fn (string $stage) => ! in_array($states[$stage], [Journey::DONE, Journey::SET_ASIDE], true);
        $recent = $verified !== null && $verified >= $maxAge;

        return match ($key) {
            'verify' => $verified === null && $user->created_at >= $maxAge ? $user->created_at : null,
            'profile' => $recent && $open('profile') ? $verified : null,
            'platforms' => $recent && $states['profile'] === Journey::DONE && $open('tools') ? $verified : null,
            'team' => $recent && $states['tools'] === Journey::DONE && $open('operations') ? $verified : null,
            default => null,
        };
    }

    /**
     * The next step on the person's own list, once they have been quiet for a week. Only for the business in view, because the button opens
     * the list of that one. Somebody who moved or set aside everything on the list has decided, and is not reminded of something else instead.
     *
     * @param  array<string, mixed>  $sequence
     * @return array{sequence: string, step: string, copy: array<string, mixed>, url: string, extra: list<string>}|null
     */
    private function stalled(User $user, array $sequence, CarbonInterface $now): ?array
    {
        $active = $this->lastSeen($user);

        // Quiet for a week or more, but not so long that the "gone quiet" emails already speak for it.
        if ($active === null || $user->email_verified_at === null
            || $active->gt($now->copy()->subDays((int) $sequence['after_idle_days'])) || $active->lte($now->copy()->subDays(30))) {
            return null;
        }

        $business = GettingStarted::managedBusiness($user);
        $next = $this->listed($user)['next'] ?? null;

        if ($next === null || $business?->id !== $user->current_team_id) {
            return null;
        }

        return [
            'sequence' => 'stalled',
            'step' => self::stepName($next['stage']),
            'copy' => self::fill($sequence['copy'], $business) + ['item' => ['title' => $next['title'], 'why' => $next['why']]],
            'url' => $next['url'],
            'extra' => [],
        ];
    }

    /** The name a next step is recorded under. The column holds 40 characters and a process name can be longer, so a long one ends in a hash. */
    public static function stepName(string $stage): string
    {
        $name = 'stalled_'.$stage;

        return strlen($name) <= 40 ? $name : substr($name, 0, 27).'_'.substr(sha1($name), 0, 12);
    }

    /**
     * The words with this business's name and what its page still needs filled in.
     *
     * @param  array<string, mixed>  $copy
     * @return array<string, mixed>
     */
    public static function fill(array $copy, ?Team $business): array
    {
        // An apostrophe in a name becomes the curly one, which survives the cleaning.
        $name = $business === null || $business->name === Joining::NO_NAME ? 'your business' : MailText::safe(str_replace("'", '’', (string) $business->name), 'your business');
        $words = [':business' => $name, ':Business' => Str::ucfirst($name), ':missing' => $business === null ? '' : Arr::join(Journey::missingEssentials($business), ', ', ' and ')];

        return array_map(fn ($value) => match (true) {
            is_string($value) => strtr($value, $words),
            is_array($value) => array_map(fn ($line) => strtr((string) $line, $words), $value),
            default => $value,
        }, $copy);
    }

    /** When the person last used InfoDot or signed in to another Dot platform through it: somebody at work in Dot.Tasks is not quiet. */
    private function lastSeen(User $user): ?CarbonInterface
    {
        $signedIn = SsoPlatformSession::where('user_id', $user->id)->max('last_issued_at');

        return collect([$user->last_active_at, $signedIn === null ? null : Carbon::parse($signedIn)])->filter()->sort()->last();
    }

    /**
     * The first line of the person's list of work in the business they run; null while the list is off or they run none, and without `next`
     * when nothing is on it.
     *
     * @return array{next?: array{stage: string, title: string, why: string, action: string, url: string}}|null
     */
    private function listed(User $user): ?array
    {
        $business = GettingStarted::managedBusiness($user);

        if ($business === null || ! app(ContinueFeature::class)->available()) {
            return null;
        }

        $line = app(WorkList::class)->for($business, $user)['lines']->first();

        return $line === null ? [] : ['next' => [
            'stage' => str_replace(['step:', 'process:', ':'], ['desk_step_', 'desk_start_', '_'], $line['key']),
            'title' => $line['title'], 'why' => Str::finish($line['why'], '.'), 'action' => 'Open my list', 'url' => route('dashboard').'#work',
        ]];
    }

    /**
     * One reading suggestion, once the person has been here a while and has saved nothing: the first knowledge category that answers a challenge they
     * named (or suits their stage) and has at least one solution under it. Never promises results; it says where to read.
     *
     * @return array{sequence: string, step: string, copy: array<string, mixed>, url: string, extra: list<string>}|null
     */
    private function education(User $user, CarbonInterface $now, int $afterDays): ?array
    {
        $verified = $user->email_verified_at;
        $active = $this->lastSeen($user);

        if ($verified === null || $active === null || $verified->gt($now->copy()->subDays($afterDays)) || $verified->lt($now->copy()->subDays((int) config('journey_mail.max_age_days')))) {
            return null;
        }
        if ($active->lte($now->copy()->subDays(30)) || SavedSolution::query()->where('user_id', $user->id)->exists()) {
            return null;
        }

        $pick = collect(JourneyKnowledge::for($user))->first(fn ($c) => $c['why'] !== null && $c['solutions'] > 0);

        if ($pick === null) {
            return null;
        }

        return [
            'sequence' => 'education', 'step' => 'education_'.$pick['slug'],
            'copy' => [
                'subject' => 'A place to start reading: '.mb_strtolower($pick['name']),
                'heading' => $pick['name'],
                'lines' => [$pick['about'].' InfoDot has '.$pick['solutions'].' '.($pick['solutions'] === 1 ? 'solution' : 'solutions').' on this, from InfoDot and from other businesses.', 'This is general information, not professional advice. Save the ones you want to come back to.'],
                'action' => 'Read about '.mb_strtolower($pick['name']),
            ],
            'url' => route('topics.show', $pick['topic']),
            'extra' => [],
        ];
    }

    private function urlFor(string $sequence, array $journey): string
    {
        return match ($sequence) {
            'verify' => route('verification.notice'),
            default => $journey['next']['url'] ?? route('dashboard'),
        };
    }

    /** Too soon after the last email, or already as many in seven days as anybody gets. Every kind counts, the confirmation reminder too. */
    private function inGap(User $user, CarbonInterface $now): bool
    {
        $sent = JourneyEmail::query()->where('user_id', $user->id)->where('status', 'sent')->where('sent_at', '>', $now->copy()->subDays(7))->pluck('sent_at');

        return $sent->count() >= (int) config('journey_mail.max_per_week')
            || $sent->contains(fn ($at) => $at->gt($now->copy()->subHours((int) config('journey_mail.min_gap_hours'))));
    }

    /** Sent already, or failed too often to try again, or failed too recently to retry yet. */
    private function already(User $user, string $sequence, string $step): bool
    {
        $row = JourneyEmail::query()->where(['user_id' => $user->id, 'sequence' => $sequence, 'step' => $step])->first();

        if ($row === null) {
            return false;
        }
        if ($row->status === 'sent') {
            return true;
        }

        return $row->attempts >= (int) config('journey_mail.max_attempts') || $row->updated_at->gt(now()->subHours((int) config('journey_mail.retry_after_hours')));
    }

    /** @param  array{sequence: string, step: string, copy: array<string, mixed>, url: string, extra: list<string>}  $due */
    private function send(User $user, array $due, CarbonInterface $now): bool
    {
        $transactional = (bool) config('journey_mail.sequences.'.$due['sequence'].'.transactional');
        $unsubscribe = $transactional ? null : URL::signedRoute('journey.unsubscribe', ['user' => $user->id]);
        $row = $this->claim($user, $due, $now);

        if ($row === null) {
            return false;
        }

        try {
            Mail::to($user->email)->send(new JourneyMail($user, $due['copy'], $due['url'], $unsubscribe));

            return true;
        } catch (\Throwable $e) {
            $row->forceFill(['status' => 'failed', 'sent_at' => null, 'failure' => mb_substr($e::class, 0, 120)])->save();
            report($e);

            return false;
        }
    }

    /**
     * Puts the email on record as sent before it leaves, and only for one run: a run that stops halfway leaves somebody without an email
     * rather than with the same one twice. Null when another run has it.
     *
     * @param  array{sequence: string, step: string, copy: array<string, mixed>, url: string, extra: list<string>}  $due
     */
    private function claim(User $user, array $due, CarbonInterface $now): ?JourneyEmail
    {
        $key = ['user_id' => $user->id, 'sequence' => $due['sequence'], 'step' => $due['step']];
        $row = JourneyEmail::query()->where($key)->first();

        if ($row === null) {
            try {
                return JourneyEmail::create($key + ['status' => 'sent', 'sent_at' => $now, 'attempts' => 1]);
            } catch (UniqueConstraintViolationException) {
                return null;
            }
        }

        $taken = JourneyEmail::query()->whereKey($row->id)->where('status', 'failed')->where('attempts', $row->attempts)
            ->update(['status' => 'sent', 'sent_at' => $now, 'attempts' => $row->attempts + 1, 'failure' => null]);

        return $taken === 1 ? $row->refresh() : null;
    }
}
