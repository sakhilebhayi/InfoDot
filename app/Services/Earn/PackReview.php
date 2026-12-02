<?php

namespace App\Services\Earn;

use App\Models\BusinessPack;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Every business pack is reviewed before it is published (R-76 rule 6). A reviewer is a moderator or a platform administrator signed in with
 * two-factor; they can correct the words, then publish, send back or withdraw. Editing a published pack takes it back to review, so nothing
 * unreviewed is ever shown.
 */
class PackReview
{
    public static function canReview(?User $user): bool
    {
        return $user !== null && ($user->isModerator() || ($user->isPlatformAdmin() && $user->hasSecuredSignIn()));
    }

    /** @param array<string, string> $words */
    public function edit(User $reviewer, BusinessPack $pack, array $words): void
    {
        $this->mustReview($reviewer);
        $changed = false;

        foreach (['title', 'offer', ...array_keys(BusinessPack::SECTIONS)] as $field) {
            if (array_key_exists($field, $words) && $words[$field] !== $pack->getAttribute($field)) {
                $pack->setAttribute($field, $words[$field]);
                $changed = true;
            }
        }

        if ($changed) {
            $pack->forceFill(['status' => BusinessPack::IN_REVIEW, 'version' => $pack->version + 1])->save();
        }
    }

    public function publish(User $reviewer, BusinessPack $pack, ?string $note): void
    {
        $this->mustReview($reviewer);

        if ((int) $pack->drafted_by_user_id === (int) $reviewer->getKey()) {
            throw ValidationException::withMessages(['pack' => 'A pack is published by someone other than the person who drafted it.']);
        }

        $pack->forceFill(['status' => BusinessPack::PUBLISHED, 'reviewed_by_user_id' => $reviewer->getKey(), 'reviewed_at' => now(), 'review_note' => $note,
            'published_at' => $pack->published_at ?? now()])->save();
    }

    public function withdraw(User $reviewer, BusinessPack $pack, string $note): void
    {
        $this->mustReview($reviewer);
        $pack->forceFill(['status' => BusinessPack::WITHDRAWN, 'reviewed_by_user_id' => $reviewer->getKey(), 'reviewed_at' => now(), 'review_note' => $note])->save();
    }

    private function mustReview(User $user): void
    {
        abort_unless(self::canReview($user), 404);
    }
}
