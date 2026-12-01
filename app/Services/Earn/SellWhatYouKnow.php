<?php

namespace App\Services\Earn;

use App\Models\User;
use App\Services\Knowledge\AchievementService;
use App\Services\Seminars\SeminarService;

/**
 * Sell what you know (R-76 P4): the path from helpful answers to paid teaching. Helpful work that someone else accepted or verified is the level
 * at which a person may charge for a seminar, once paid seminars are open. Hosting a free seminar needs no level, as before (R-13).
 */
class SellWhatYouKnow
{
    public function __construct(private readonly AchievementService $achievements, private readonly SeminarService $seminars) {}

    /** @return array{accepted: int, verified: int, hosted: int, reached: bool, need_accepted: int, need_verified: int} */
    public function progress(User $user): array
    {
        $counts = $this->achievements->counts($user);
        $needAccepted = (int) config('earn.sell.min_accepted_answers');
        $needVerified = (int) config('earn.sell.min_verified_solutions');

        return [
            'accepted' => (int) $counts['accepted'], 'verified' => (int) $counts['verified'], 'hosted' => (int) ($this->seminars->hostStats($user)['hosted'] ?? 0),
            'reached' => $counts['accepted'] >= $needAccepted || $counts['verified'] >= $needVerified,
            'need_accepted' => $needAccepted, 'need_verified' => $needVerified,
        ];
    }

    /** Why this person may not charge for a seminar yet, or null. Only applies while the Sell what you know feature is open. */
    public function whyNotCharge(User $user): ?string
    {
        if (! app(EarnFeatures::class)->available('sell_what_you_know') || $this->progress($user)['reached']) {
            return null;
        }

        return 'Paid seminars are for people who have shown what they know on InfoDot: '.config('earn.sell.min_accepted_answers').' answers accepted by someone else, or '
            .config('earn.sell.min_verified_solutions').' verified solution. You can host free seminars now.';
    }
}
