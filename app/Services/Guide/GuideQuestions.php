<?php

namespace App\Services\Guide;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Business Guide: keeps each question asked of the guide with the page it was asked on and whether InfoDot found an answer, as the
 * Privacy Policy section "The Business Guide" says. The link to the person lasts 30 days: every new question first removes it from
 * the questions older than that, so no scheduled job is needed. Only the path of the page is kept.
 */
class GuideQuestions
{
    public const UNLINK_AFTER_DAYS = 30;

    public function record(User $user, string $question, ?string $here, bool $found): void
    {
        $this->unlinkOld();

        $path = $here !== null ? parse_url($here, PHP_URL_PATH) : null;

        DB::table('guide_questions')->insert([
            'user_id' => $user->id,
            'question' => mb_substr(trim($question), 0, 200),
            'page' => is_string($path) ? mb_substr($path, 0, 255) : null,
            'found' => $found,
            'created_at' => now(),
        ]);
    }

    /** Removes the link to the person from every question older than 30 days. Returns how many were unlinked. */
    public function unlinkOld(): int
    {
        return DB::table('guide_questions')
            ->whereNotNull('user_id')
            ->where('created_at', '<', now()->subDays(self::UNLINK_AFTER_DAYS))
            ->update(['user_id' => null]);
    }
}
