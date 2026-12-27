<?php

namespace App\Services\Attachments;

use App\Models\Answer;
use App\Models\Attachment;
use App\Models\BusinessAppeal;
use App\Models\BusinessReport;
use App\Models\BusinessVerification;
use App\Models\Comment;
use App\Models\EnquiryMessage;
use App\Models\Questions;
use App\Models\Solutions;
use App\Models\Steps;
use App\Models\Team;
use App\Models\User;
use App\Services\Knowledge\AnswerService;
use Illuminate\Database\Eloquent\Model;

/**
 * Refactoring Phase 2g, from AttachmentService: who may see a file. Unbound: its owner only. Bound: exactly who may see what it is part
 * of, and when that content is hidden or withdrawn, only its author, the uploader and moderators.
 */
final class AttachmentAccess
{
    public function __construct(private readonly AnswerService $answers) {}

    public function canView(?User $user, Attachment $attachment): bool
    {
        if ($attachment->isBound() && $attachment->attachable_type === 'team' && $attachment->role !== null) {
            return $this->businessMedia($user, $attachment);
        }

        // Everything else is for signed-in people only.
        if (! $user) {
            return false;
        }

        if (! $attachment->isBound()) {
            return $attachment->user_id === $user->id;
        }

        return match ($attachment->attachable_type) {
            'enquiry_message' => $this->inboxFile($user, $attachment),
            'business_report' => $this->reportFile($user, $attachment),
            'business_appeal' => $this->appealFile($user, $attachment),
            'business_verification' => $this->verificationEvidence($user, $attachment),
            default => $this->contentFile($user, $attachment),
        };
    }

    /**
     * The question or solution that decides visibility, plus whether something on the way there (a hidden or withdrawn answer, a step
     * of a hidden solution) restricts the file to the people involved.
     *
     * @return array{0: Model|null, 1: bool}
     */
    public function contentOf(Model $parent): array
    {
        $restricted = false;

        if ($parent instanceof Steps) {
            $parent = $parent->solution()->withoutGlobalScopes()->first();
        } elseif ($parent instanceof Comment) {
            $parent = $parent->commentable()->withoutGlobalScopes()->first();
        } elseif ($parent instanceof Answer) {
            $restricted = $parent->isHidden() || $parent->deleted_at !== null || $parent->status !== Answer::PUBLISHED;
            $question = $parent->question()->withoutGlobalScopes()->first();

            return [$question, $restricted];
        }

        if (! $parent instanceof Questions && ! $parent instanceof Solutions) {
            return [null, false];
        }

        return [$parent, $restricted];
    }

    /**
     * Business media (R-29, R-33 §11): current branding and gallery are seen by whoever may open the business's page (anyone for a public
     * business, signed-in people for a members-only one, the business's own people for a private one). Superseded history stays with the
     * company's decision-makers and the moderators who may compare against it.
     */
    private function businessMedia(?User $user, Attachment $attachment): bool
    {
        $team = $attachment->attachable()->withoutGlobalScopes()->first();

        if (! $team instanceof Team) {
            return false;
        }

        if ($attachment->superseded_at === null) {
            return $team->isVisibleTo($user) || ($user !== null && $user->belongsToTeam($team));
        }

        return $user !== null
            && ($user->ownsTeam($team) || $user->hasTeamRole($team, 'admin') || $user->isModerator());
    }

    /**
     * Inbox files (R-33): the people in the conversation, the customer and those who handle it for the business. A file on an internal
     * note is for the business side only.
     */
    private function inboxFile(User $user, Attachment $attachment): bool
    {
        $message = $attachment->attachable()->with('enquiry.team')->first();
        $enquiry = $message instanceof EnquiryMessage ? $message->enquiry : null;

        return $enquiry !== null
            && ($user->can('handle', $enquiry) || ($message->isPublic() && $enquiry->isCustomer($user)));
    }

    /** Reports about businesses (R-33 Phase 4a): the person who reported, and reviewers outside the business. */
    private function reportFile(User $user, Attachment $attachment): bool
    {
        $report = $attachment->attachable()->with('team')->first();

        return $report instanceof BusinessReport && $report->team !== null
            && ($report->reporter_id === $user->id || ($user->isModerator() && ! $user->belongsToTeam($report->team)));
    }

    /** Appeals (R-33 Phase 4a): the business's owner and administrators, and reviewers outside the business. */
    private function appealFile(User $user, Attachment $attachment): bool
    {
        $appeal = $attachment->attachable()->with('team')->first();

        return $appeal instanceof BusinessAppeal && $appeal->team !== null
            && ($user->ownsTeam($appeal->team) || $user->hasTeamRole($appeal->team, 'admin') || ($user->isModerator() && ! $user->belongsToTeam($appeal->team)));
    }

    /**
     * Verification evidence (R-29 §25): the business's owner and administrators, and InfoDot reviewers; never the public, never other
     * members, never a search result.
     */
    private function verificationEvidence(User $user, Attachment $attachment): bool
    {
        $verification = $attachment->attachable()->first();
        $team = $verification instanceof BusinessVerification ? $verification->team : null;

        return $team !== null
            && ($user->ownsTeam($team) || $user->hasTeamRole($team, 'admin') || $user->isModerator());
    }

    /** A file on a question, solution, step, answer or comment: whoever may see that content, narrowed while it is hidden or withdrawn. */
    private function contentFile(User $user, Attachment $attachment): bool
    {
        $parent = $attachment->attachable()->withoutGlobalScopes()->first();
        [$content, $restricted] = $parent ? $this->contentOf($parent) : [null, false];

        if (! $content) {
            return false;
        }

        if ($restricted || (method_exists($content, 'isHidden') && $content->isHidden())) {
            return $user->id === $attachment->user_id || $user->id === $content->getAttribute('user_id') || $user->isModerator();
        }

        return $this->answers->canSeeContent($content, $user);
    }
}
