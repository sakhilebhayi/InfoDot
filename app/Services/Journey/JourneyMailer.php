<?php

namespace App\Services\Journey;

use App\Mail\JourneyMail;
use App\Models\EmailSuppression;
use App\Models\JourneyEmail;
use App\Models\SavedSolution;
use App\Models\User;
use App\Support\GettingStarted;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

/**
 * Decides who is due which journey email, and sends it. Event-driven: every run re-reads the person's real situation (Journey facts), so an
 * email whose purpose is already met is never sent. Written once per person, sequence and step; a failed send is retried a few times; one
 * email per person per `min_gap_hours`; guidance emails respect the person's opt-out and any suppressed address.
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

        $candidates = User::query()
            ->whereNull('suspended_at')
            ->where(fn ($q) => $q->where('created_at', '>=', $now->copy()->subDays((int) config('journey_mail.max_age_days')))
                ->orWhere('last_active_at', '<=', $now->copy()->subDays(7)))
            ->orderBy('id')
            ->lazyById(200);

        foreach ($candidates as $user) {
            if (count($done) >= $limit) {
                break;
            }

            $due = $this->nextDue($user, $now);

            if ($due === null) {
                continue;
            }

            if ($dryRun) {
                $done[] = ['user' => $user->id, 'sequence' => $due['sequence'], 'step' => $due['step']];

                continue;
            }

            if ($this->send($user, $due, $now)) {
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
        $states = collect($journey['stages'])->pluck('state', 'key')->all();
        $maxAge = $now->copy()->subDays((int) config('journey_mail.max_age_days'));
        $verified = $user->email_verified_at;

        foreach (config('journey_mail.sequences') as $key => $sequence) {
            $transactional = (bool) $sequence['transactional'];

            if (! JourneyMailSettings::sequenceEnabled($key)) {
                continue;
            }

            if (! $transactional && ($user->journey_emails_off_at !== null || $verified === null)) {
                continue;
            }
            if (EmailSuppression::covers($user->email)) {
                return null;
            }

            $anchor = match ($key) {
                'verify' => $verified === null && $user->created_at >= $maxAge ? $user->created_at : null,
                'profile' => $verified !== null && $verified >= $maxAge && ! in_array($states['profile'], [Journey::DONE, Journey::SET_ASIDE], true) ? $verified : null,
                'platforms' => $verified !== null && $verified >= $maxAge && $states['profile'] === Journey::DONE && ! in_array($states['tools'], [Journey::DONE, Journey::SET_ASIDE], true) ? $verified : null,
                'team' => $verified !== null && $verified >= $maxAge && $states['tools'] === Journey::DONE && ! in_array($states['operations'], [Journey::DONE, Journey::SET_ASIDE], true) ? $verified : null,
                default => null,
            };

            if ($key === 'stalled') {
                $due = $this->stalled($user, $journey, $now, (int) $sequence['after_idle_days']);
                if ($due !== null && ! $this->already($user, 'stalled', $due['step'])) {
                    return $due;
                }

                continue;
            }

            if ($key === 'education') {
                $due = $this->education($user, $now, (int) $sequence['after_days']);
                if ($due !== null && ! $this->already($user, 'education', $due['step'])) {
                    return $due;
                }

                continue;
            }

            if ($key === 'inactive') {
                $active = $user->last_active_at;
                if ($active === null || $verified === null) {
                    continue;
                }
                foreach ($sequence['steps'] as $step => $builtIn) {
                    $copy = JourneyMailSettings::step('inactive', $step, $builtIn);

                    if ($copy !== null && $active->lte($now->copy()->subDays((int) $copy['after_days'])) && ! $this->already($user, 'inactive', $step)) {
                        return ['sequence' => 'inactive', 'step' => $step, 'copy' => $copy, 'url' => route('dashboard'), 'extra' => []];
                    }
                }

                continue;
            }

            if ($anchor === null) {
                continue;
            }

            foreach ($sequence['steps'] as $step => $builtIn) {
                $copy = JourneyMailSettings::step($key, $step, $builtIn);

                if ($copy !== null && $anchor->copy()->addHours((int) $copy['after_hours'])->lte($now) && ! $this->already($user, $key, $step)) {
                    return ['sequence' => $key, 'step' => $step, 'copy' => $copy, 'url' => $this->urlFor($key, $journey), 'extra' => []];
                }
            }
        }

        return null;
    }

    /** @return array{sequence: string, step: string, copy: array<string, mixed>, url: string, extra: list<string>}|null */
    private function stalled(User $user, array $journey, CarbonInterface $now, int $idleDays): ?array
    {
        $next = $this->deskNext($user) ?? $journey['next'];
        $active = $user->last_active_at;

        if ($next === null || $active === null || $user->email_verified_at === null) {
            return null;
        }
        // Idle for a week or more, but not so long that the "gone quiet" emails already speak for it.
        if ($active->gt($now->copy()->subDays($idleDays)) || $active->lte($now->copy()->subDays(30))) {
            return null;
        }

        return [
            'sequence' => 'stalled',
            'step' => 'stalled_'.$next['stage'],
            'copy' => [
                'subject' => "You're closer than you think",
                'heading' => 'Your next step is ready when you are',
                'lines' => ['Here is exactly what is left: '.$next['title'].'.', $next['why']],
                'action' => $next['action'],
            ],
            'url' => $next['url'],
            'extra' => [],
        ];
    }

    /**
     * Phase C5: while the journey desk is open, the stalled reminder names the business journey's next move (the step up next, or the
     * first process of the current level not yet started) and opens the desk, instead of the earlier journey's stage.
     *
     * @return array{stage: string, title: string, why: string, action: string, url: string}|null
     */
    private function deskNext(User $user): ?array
    {
        $business = GettingStarted::managedBusiness($user);

        if ($business === null || ! app(JourneyDeskFeature::class)->available()) {
            return null;
        }

        $desk = app(JourneyDesk::class)->for($business, $user);
        $step = $desk['next'];
        $todo = collect($desk['items'])->firstWhere('state', 'todo');

        return match (true) {
            $step !== null => ['stage' => 'desk_step_'.$step->id, 'title' => $step->title.' ('.$step->run->process->name.')', 'why' => 'It is the next step in your business journey.', 'action' => 'Open your business desk', 'url' => route('dashboard')],
            $todo !== null => ['stage' => 'desk_start_'.$todo['template']->slug, 'title' => 'start '.$todo['template']->title, 'why' => 'It is the next process at your level of the business journey.', 'action' => 'Open your business desk', 'url' => route('dashboard')],
            default => null,
        };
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
        $active = $user->last_active_at;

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
                'lines' => [$pick['about'].' InfoDot has '.$pick['solutions'].' '.($pick['solutions'] === 1 ? 'solution' : 'solutions').' on this from other businesses.', 'This is general information, not professional advice. Save the ones you want to come back to.'],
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

    private function inGap(User $user, CarbonInterface $now): bool
    {
        return JourneyEmail::query()->where('user_id', $user->id)->where('status', 'sent')
            ->where('sent_at', '>', $now->copy()->subHours((int) config('journey_mail.min_gap_hours')))->exists();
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
        $row = JourneyEmail::firstOrNew(['user_id' => $user->id, 'sequence' => $due['sequence'], 'step' => $due['step']]);

        try {
            Mail::to($user->email)->send(new JourneyMail($user, $due['copy'], $due['url'], $unsubscribe));
            $row->forceFill(['status' => 'sent', 'sent_at' => $now, 'attempts' => ($row->exists ? $row->attempts + 1 : 1), 'failure' => null])->save();

            return true;
        } catch (\Throwable $e) {
            $row->forceFill(['status' => 'failed', 'attempts' => ($row->exists ? $row->attempts + 1 : 1), 'failure' => mb_substr($e::class, 0, 120)])->save();
            report($e);

            return false;
        }
    }
}
