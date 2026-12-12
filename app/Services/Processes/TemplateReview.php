<?php

namespace App\Services\Processes;

use App\Models\ProcessTemplate;
use App\Models\User;
use App\Services\Earn\PackReview;
use Illuminate\Validation\ValidationException;

/**
 * Every process template is reviewed before it is published, on the same rules as a business pack: a moderator, or a platform administrator
 * signed in with two-factor, corrects the words and publishes or withdraws. The person who drafted a template never publishes it, except the
 * official InfoDot account, which publishes the library it drafted (owner decision, 10 December 2026). A template without sources is never
 * published, and changing a published template takes it back to review as the next version.
 */
class TemplateReview
{
    public static function canReview(?User $user): bool
    {
        return PackReview::canReview($user);
    }

    /** @param array<string, mixed> $words */
    public function edit(User $reviewer, ProcessTemplate $template, array $words): bool
    {
        $this->mustReview($reviewer);
        $changed = false;

        foreach (['title', 'function', 'maturity', 'stage', 'summary', 'review_months', 'steps', 'platforms', 'indicators', ...array_keys(ProcessTemplate::SECTIONS)] as $field) {
            if (array_key_exists($field, $words) && $words[$field] != $template->getAttribute($field)) {
                $template->setAttribute($field, $words[$field]);
                $changed = true;
            }
        }

        if ($changed) {
            $template->forceFill(['status' => ProcessTemplate::IN_REVIEW, 'version' => $template->version + 1])->save();
        }

        return $changed;
    }

    /**
     * Moves a template to another journey level. The level only says where the template sits on a business's journey, not what it says, so a
     * published template stays published.
     */
    public function setJourneyLevel(User $reviewer, ProcessTemplate $template, ?int $level): bool
    {
        $this->mustReview($reviewer);

        if ($level === null || $level === $template->journey_level) {
            return false;
        }

        $template->forceFill(['journey_level' => $level])->save();

        return true;
    }

    public function publish(User $reviewer, ProcessTemplate $template, ?string $note): void
    {
        $this->mustReview($reviewer);

        if ((int) $template->drafted_by_user_id === (int) $reviewer->getKey() && ! $reviewer->isOfficialAccount()) {
            throw ValidationException::withMessages(['template' => 'A template is published by someone other than the person who drafted it.']);
        }

        if (collect($template->sourceLinks())->whereNotNull('url')->isEmpty()) {
            throw ValidationException::withMessages(['template' => 'Add at least one source with its web address before publishing.']);
        }

        $template->forceFill(['status' => ProcessTemplate::PUBLISHED, 'reviewed_by_user_id' => $reviewer->getKey(), 'reviewed_at' => now(),
            'review_note' => $note, 'published_at' => $template->published_at ?? now()])->save();
    }

    /**
     * Publishes, in one action, the waiting templates the reviewer had in front of them. The same rules hold as for one template: a template the
     * reviewer drafted, or one without a source address, is left in review and named, and a template that arrived after the page was loaded
     * is not touched because its id was not on the page.
     *
     * @param  list<int>  $ids
     * @return array{published: int, left: list<string>}
     */
    public function publishAll(User $reviewer, array $ids, ?string $note): array
    {
        $this->mustReview($reviewer);
        $published = 0;
        $left = [];

        foreach (ProcessTemplate::whereKey($ids)->where('status', ProcessTemplate::IN_REVIEW)->orderBy('title')->get() as $template) {
            try {
                $this->publish($reviewer, $template, $note);
                $published++;
            } catch (ValidationException) {
                $left[] = $template->title;
            }
        }

        return ['published' => $published, 'left' => $left];
    }

    public function withdraw(User $reviewer, ProcessTemplate $template, string $note): void
    {
        $this->mustReview($reviewer);
        $template->forceFill(['status' => ProcessTemplate::WITHDRAWN, 'reviewed_by_user_id' => $reviewer->getKey(), 'reviewed_at' => now(), 'review_note' => $note])->save();
    }

    private function mustReview(User $user): void
    {
        abort_unless(self::canReview($user), 404);
    }
}
