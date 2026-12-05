<?php

namespace App\Services\Knowledge;

use App\Events\Knowledge\ContentModerationChanged;
use App\Models\Answer;
use App\Models\ContentChange;
use App\Models\ContentReport;
use App\Models\Questions;
use App\Models\Solutions;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What an author may do with their own questions, answers and solutions (R-79 INF-FUN-001): edit, withdraw, and bring a withdrawal back.
 *
 * InfoDot has the last say. The author's power stops wherever a moderator's decision begins:
 *  - content a moderator has hidden cannot be edited, withdrawn or reinstated by its author (they can appeal, as before);
 *  - content with an open report is frozen until a moderator decides, so editing or withdrawing cannot dodge a report;
 *  - a verified solution and an accepted answer are on record as vouched for, so they change only through a moderator;
 *  - a withdrawal is never a hide: a moderator can still hide withdrawn content, and that outranks the author's choice.
 * Every change is written to the append-only change trail with the text as it was, in the same transaction as the change.
 */
final class AuthorContent
{
    public const KINDS = ModerationService::KINDS;

    /** The fields each kind lets the author change, with the rules the screens validate them by. */
    public const FIELDS = [
        'question' => ['question' => 'required|string|min:3|max:255', 'description' => 'required|string|min:3|max:20000'],
        'answer' => ['body' => 'required|string|min:'.AnswerService::MIN_LENGTH.'|max:'.AnswerService::MAX_LENGTH],
        'solution' => ['solution_title' => 'required|string|min:3|max:255', 'solution_description' => 'required|string|min:3|max:20000', 'tags' => 'nullable|string|max:500'],
    ];

    public const SCOPES = ['moderation-visibility', 'knowledge-visibility'];

    /** Why this person cannot do this to this item, or null when they can. Never throws; the screens use it to decide what to offer. */
    public function refusal(Questions|Answer|Solutions $item, ?User $by, string $action): ?string
    {
        if ($by === null || $item->user_id !== $by->id) {
            return 'Only the author can do this.';
        }
        if ($item->isHidden()) {
            return 'A moderator has hidden this, so it cannot be changed or withdrawn. You can appeal on the page.';
        }
        if ($this->hasOpenReport($item)) {
            return 'This has been reported and is waiting for a moderator, so it cannot be changed or withdrawn until they decide.';
        }

        return match ($action) {
            'edit' => $item->isWithdrawn() ? 'Bring it back first, then edit it.' : $this->vouchedFor($item),
            'withdraw' => $item->isWithdrawn() ? 'It is already withdrawn.' : $this->vouchedFor($item),
            'reinstate' => $item->isWithdrawn() ? null : 'It is not withdrawn.',
            default => 'Unknown action.',
        };
    }

    private function vouchedFor(Questions|Answer|Solutions $item): ?string
    {
        if ($item instanceof Solutions && $item->isVerified()) {
            return 'A moderator verified this solution, so it changes only through a moderator. Suggest an improvement on the page instead.';
        }
        if ($item instanceof Answer && $item->isAccepted()) {
            return 'This answer was accepted as the solution, so it changes only through a moderator.';
        }

        return null;
    }

    private function hasOpenReport(Questions|Answer|Solutions $item): bool
    {
        return ContentReport::where('reportable_type', $item->getMorphClass())->where('reportable_id', $item->getKey())->where('status', ContentReport::OPEN)->exists();
    }

    /** @param  array<string, string|null>  $data  only the fields FIELDS allows for this kind, already validated */
    public function edit(Questions|Answer|Solutions $item, User $by, array $data): bool
    {
        $kind = ModerationService::kindOf($item);
        $fields = array_intersect_key($data, self::FIELDS[$kind]);

        return DB::transaction(function () use ($item, $by, $fields): bool {
            $row = $this->lock($item);
            $this->guard($row, $by, 'edit');

            $before = [];
            foreach ($fields as $name => $value) {
                $value = trim((string) $value);
                if ((string) $row->{$name} !== $value) {
                    $before[$name] = $row->{$name};
                    $row->{$name} = $value;
                }
            }
            if ($before === []) {
                return false;
            }
            if ($row instanceof Answer) {
                $row->body_hash = Answer::hashBody($row->body);
            }
            $row->edited_at = now();
            $row->save();
            $this->record($row, $by, ContentChange::EDITED, $before);

            return true;
        });
    }

    public function withdraw(Questions|Answer|Solutions $item, User $by): void
    {
        DB::transaction(function () use ($item, $by): void {
            $row = $this->lock($item);
            $this->guard($row, $by, 'withdraw');
            $row->forceFill(['withdrawn_at' => now()])->save();
            $this->record($row, $by, ContentChange::WITHDRAWN);
            $this->announce($row, 'hidden');
        });
    }

    public function reinstate(Questions|Answer|Solutions $item, User $by): void
    {
        DB::transaction(function () use ($item, $by): void {
            $row = $this->lock($item);
            $this->guard($row, $by, 'reinstate');
            $row->forceFill(['withdrawn_at' => null])->save();
            $this->record($row, $by, ContentChange::REINSTATED);
            $this->announce($row, 'restored');
        });
    }

    /** The edits and withdrawals on an item, newest first: what a moderator reads to see what changed. */
    public function history(Questions|Answer|Solutions $item): Collection
    {
        return ContentChange::where('subject_type', $item->getMorphClass())->where('subject_id', $item->getKey())->orderByDesc('id')->get();
    }

    private function guard(Questions|Answer|Solutions $row, User $by, string $action): void
    {
        $why = $this->refusal($row, $by, $action);
        if ($why !== null) {
            throw ValidationException::withMessages(['content' => $why]);
        }
    }

    private function lock(Questions|Answer|Solutions $item): Questions|Answer|Solutions
    {
        return $item::withoutGlobalScopes(self::SCOPES)->lockForUpdate()->findOrFail($item->getKey());
    }

    /** @param  array<string, mixed>  $before */
    private function record(Questions|Answer|Solutions $row, User $by, string $action, array $before = []): void
    {
        ContentChange::create(['subject_type' => $row->getMorphClass(), 'subject_id' => $row->getKey(), 'user_id' => $by->id, 'action' => $action, 'before' => $before === [] ? null : $before]);
    }

    private function announce(Questions|Answer|Solutions $row, string $change): void
    {
        $kind = ModerationService::kindOf($row);
        DB::afterCommit(fn () => event(new ContentModerationChanged('infodot:'.$kind.':'.$row->getKey(), ['kind' => $kind, 'id' => $row->getKey(), 'change' => $change])));
    }
}
