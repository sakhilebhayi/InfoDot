<?php

namespace App\Console\Commands;

use App\Mail\JourneyMail;
use App\Models\EmailSuppression;
use App\Models\JourneyEmail;
use App\Models\Team;
use App\Models\User;
use App\Services\Knowledge\FieldQuestions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

/**
 * Invites business owners to answer questions in their own field (market brief, owner 2026-12-15). Run by hand, never on a schedule:
 * name the businesses by code, or pass --all for every business. Each owner gets this email once. Owners who stopped guidance emails, or
 * whose address is suppressed, are skipped, as is a business with no question waiting in its field.
 */
class InviteAnswers extends Command
{
    public const SEQUENCE = 'answer_invite';

    protected $signature = 'community:invite-answers {--code=* : Business codes, for example PURA} {--all : Every business} {--dry-run : List who would get it without sending}';

    protected $description = 'Email business owners the questions in their field that no business has answered from experience yet';

    public function handle(FieldQuestions $questions): int
    {
        $codes = array_map(fn ($c) => strtoupper(trim((string) $c)), (array) $this->option('code'));
        if ($codes === [] && ! $this->option('all')) {
            $this->error('Name the businesses with --code, or pass --all.');

            return self::FAILURE;
        }

        $teams = Team::query()->where('personal_team', false)->when($codes !== [], fn ($q) => $q->whereIn('code', $codes))->orderBy('id')->get();
        $sent = 0;

        foreach ($teams as $team) {
            /** @var User|null $owner */
            $owner = $team->owner;
            $skip = match (true) {
                $owner === null || $owner->email_verified_at === null => 'the owner has not confirmed an email address',
                $owner->journey_emails_off_at !== null => 'the owner stopped guidance emails',
                EmailSuppression::covers((string) $owner->email) => 'the address is suppressed',
                JourneyEmail::query()->where(['user_id' => $owner->id, 'sequence' => self::SEQUENCE, 'status' => 'sent'])->exists() => 'already invited',
                default => null,
            };
            $list = $skip === null ? $questions->for($team) : collect();
            if ($skip === null && $list->isEmpty()) {
                $skip = 'no question is waiting in its field';
            }
            if ($skip !== null) {
                $this->line($team->name.' ('.$team->code.'): skipped, '.$skip.'.');

                continue;
            }

            $field = $questions->field($team);
            $name = trim((string) $team->name);
            $copy = [
                'subject' => 'Your experience could help other business owners on InfoDot',
                'heading' => 'Your experience could answer these',
                'lines' => [
                    $field !== null
                        ? 'These questions on InfoDot are close to your work in '.mb_strtolower($field).', and no business has shared its own experience on them yet:'
                        : 'These questions come up for many businesses on InfoDot, and no business has shared its own experience on them yet:',
                    ...$list->map(fn ($q) => $q->question)->all(),
                    'A few lines about what worked for '.$name.' is enough. You will find these questions on your business home whenever you sign in.',
                ],
                'action' => 'Answer a question',
            ];

            if ($this->option('dry-run')) {
                $this->line($team->name.' ('.$team->code.'): would send to the owner, '.$list->count().' '.($list->count() === 1 ? 'question' : 'questions').'.');

                continue;
            }

            $url = route('questions.view', ['qid' => $list->first()->id]);
            Mail::to($owner->email)->send(new JourneyMail($owner, $copy, $url, URL::signedRoute('journey.unsubscribe', ['user' => $owner->id])));
            JourneyEmail::query()->updateOrCreate(['user_id' => $owner->id, 'sequence' => self::SEQUENCE, 'step' => 'first'], ['status' => 'sent', 'sent_at' => now(), 'attempts' => 1, 'failure' => null]);
            $sent++;
            $this->line($team->name.' ('.$team->code.'): sent.');
        }

        $this->info($this->option('dry-run') ? 'Dry run: nothing was sent.' : 'Sent '.$sent.' '.($sent === 1 ? 'invitation' : 'invitations').'.');

        return self::SUCCESS;
    }
}
