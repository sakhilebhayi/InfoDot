<?php

namespace App\Services\Journey;

use App\Models\Enquiry;
use App\Models\Team;
use App\Models\TeamProfile;
use App\Models\User;
use App\Support\GettingStarted;
use Illuminate\Support\Facades\DB;

/**
 * Where a person's business stands on the journey from sign-up to growth, and the one thing to do next.
 *
 * Every stage is judged from facts already in the database (a company, its essentials, answers given, platforms held, a colleague, an enquiry
 * received). A stage is done only when its action happened, never because a page was opened. A logo and a team are encouraged on the business page and the teams page but never required to finish a stage. Stages with no fact to read yet are "untracked",
 * and are never shown as done. A stage that does not apply to this business (planning, for one that is already running) is "skipped".
 */
final class Journey
{
    public const DONE = 'done';

    public const CURRENT = 'current';

    public const UPCOMING = 'upcoming';

    public const SKIPPED = 'skipped';

    public const UNTRACKED = 'untracked';

    /** The person chose to leave this step for now. It is not counted as done, and it can be brought back. */
    public const SET_ASIDE = 'set_aside';

    /** Steps a person may set aside. The account step cannot be: an unconfirmed address blocks everything else. */
    public const SKIPPABLE = ['profile', 'discovery', 'planning', 'tools', 'operations', 'customers'];

    /**
     * @return array{stages: list<array{key: string, label: string, state: string, milestone: string}>, done: int, counted: int, next: array{stage: string, title: string, why: string, url: string, action: string}|null, business: ?Team}
     */
    public static function for(User $user): array
    {
        $business = GettingStarted::managedBusiness($user);
        $profile = $business?->profile()->first();
        $held = $business === null ? [] : self::heldPlatforms($business);

        $facts = self::facts($user, $business, $profile, $held);
        $setAside = DB::table('journey_skips')->where('user_id', $user->id)->pluck('stage')->all();
        $planningNeeded = in_array($profile?->stage, (array) config('journey.planning_stages'), true);

        $stages = [];
        $currentSet = false;
        $done = 0;
        $counted = 0;

        foreach (config('journey.stages') as $key => $meta) {
            $state = self::state($key, $facts, $setAside, $planningNeeded, $currentSet);
            if ($state === self::DONE || $state === self::CURRENT || $state === self::UPCOMING) {
                $counted++;
            }
            if ($state === self::DONE) {
                $done++;
            }
            if ($state === self::CURRENT) {
                $currentSet = true;
            }
            $stages[] = ['key' => $key, 'label' => $meta['label'], 'state' => $state, 'milestone' => $meta['milestone'], 'url' => self::stageUrl($key, $business), 'can_set_aside' => in_array($key, self::SKIPPABLE, true)];
        }

        $current = collect($stages)->firstWhere('state', self::CURRENT);

        return [
            'stages' => $stages,
            'done' => $done,
            'counted' => $counted,
            'next' => $current === null ? null : self::nextAction($current['key'], $business),
            'business' => $business,
        ];
    }

    /**
     * What is true of the person and their business, stage by stage.
     *
     * @param  list<string>  $held
     * @return array<string, bool>
     */
    private static function facts(User $user, ?Team $business, ?TeamProfile $profile, array $held): array
    {
        return [
            'account' => $user->hasVerifiedEmail(),
            'profile' => $business !== null && self::essentialsComplete($business),
            'discovery' => $profile !== null && filled($profile->stage) && filled($profile->offering) && (! empty($profile->challenges) || ! empty($profile->objectives)),
            'planning' => array_intersect($held, (array) config('journey.planning_platforms')) !== [],
            'tools' => $held !== [],
            // A solo owner who has switched a platform on and opened it is running the business with it; a colleague is encouraged, never required.
            'operations' => $business !== null && $held !== [] && $user->platform_opened_at !== null,
            // Customers can reach the business: a public page that accepts enquiries (or, whatever the settings now, one has already arrived).
            // Whether anyone writes is not in the owner's hands, so it is not the test.
            'customers' => $business !== null && (
                ($profile?->visibility === TeamProfile::PUBLIC && (bool) ($profile->accepts_enquiries ?? false))
                || Enquiry::query()->where('team_id', $business->id)->received()->exists()
            ),
        ];
    }

    /**
     * One stage's state. Revenue and growth are not tracked; planning is skipped when the business is past needing it; a stage the
     * person set aside stays aside until it is done. The rest are done, or the first one not done is current and the others upcoming.
     *
     * @param  array<string, bool>  $facts
     * @param  list<string>  $setAside
     */
    private static function state(string $key, array $facts, array $setAside, bool $planningNeeded, bool $currentSet): string
    {
        if (in_array($key, ['revenue', 'growth'], true)) {
            return self::UNTRACKED;
        }
        if ($key === 'planning' && ! $planningNeeded) {
            return self::SKIPPED;
        }
        if (in_array($key, $setAside, true) && ! $facts[$key]) {
            return self::SET_ASIDE;
        }
        if ($facts[$key]) {
            return self::DONE;
        }

        return $currentSet ? self::UPCOMING : self::CURRENT;
    }

    /** Where a person goes to look at, or change, what a stage is about. Null when there is nothing to open yet. */
    private static function stageUrl(string $stage, ?Team $business): ?string
    {
        return match ($stage) {
            'profile' => $business === null ? route('onboarding.business') : route('business.edit', $business),
            'discovery' => $business === null ? null : route('journey.discovery'),
            'planning', 'tools' => $business === null ? null : route('onboarding.recommendations'),
            'operations' => $business === null ? null : route('teams.show', $business).'#members',
            'customers' => $business === null ? null : route('journey.customers'),
            'revenue', 'growth' => $business === null ? null : route('journey.growth'),
            default => null,
        };
    }

    /** @return array{stage: string, title: string, why: string, url: string, action: string} */
    private static function nextAction(string $stage, ?Team $business): array
    {
        $needsCompany = $business === null;

        return match (true) {
            $stage === 'profile' && $needsCompany => ['stage' => $stage, 'title' => 'Create your company profile', 'why' => 'Your company is what you manage on InfoDot: its page, its people and its platforms. A name and a sentence is enough to start.', 'url' => route('onboarding.business'), 'action' => 'Create your company'],
            $stage === 'profile' => ['stage' => $stage, 'title' => 'Finish your business profile', 'why' => 'A complete profile shows customers and partners who you are, and helps InfoDot suggest what fits.', 'url' => route('business.edit', $business), 'action' => 'Complete the profile'],
            $stage === 'discovery' => ['stage' => $stage, 'title' => 'Tell us where your business is', 'why' => 'A few questions (about two minutes) let InfoDot suggest the right knowledge and tools. You can skip any you are not sure about and change them later.', 'url' => route('journey.discovery'), 'action' => 'Answer a few questions'],
            $stage === 'planning' => ['stage' => $stage, 'title' => 'Start planning your business', 'why' => 'Write the plan and work out the numbers in Dot.Docs, Dot.Sheet or Dot.Projects. You can switch one off again at any time.', 'url' => route('onboarding.recommendations'), 'action' => 'Choose a planning tool'],
            $stage === 'tools' => ['stage' => $stage, 'title' => 'Switch on your first tools', 'why' => 'Pick the platforms that fit what you told us. Each one is explained before you switch it on.', 'url' => route('onboarding.recommendations'), 'action' => 'See the suggestions'],
            $stage === 'account' => ['stage' => $stage, 'title' => 'Confirm your email address', 'why' => 'It keeps your account safe and lets us reach you about your business.', 'url' => route('verification.notice'), 'action' => 'Confirm my email'],
            $stage === 'customers' => ['stage' => $stage, 'title' => 'Help customers find you', 'why' => 'A published business page that accepts enquiries is how customers write to you. Check that yours says what you offer.', 'url' => route('business.edit', $business), 'action' => 'Review the business page'],
            default => ['stage' => $stage, 'title' => 'Bring your colleagues in', 'why' => 'Running a business should not mean doing everything alone. Invite a colleague and open one of your platforms; you decide who can see what.', 'url' => $business === null ? route('onboarding.business') : route('teams.show', $business).'#members', 'action' => 'Invite someone'],
        };
    }

    /** @return list<string> keys of platforms the company has switched on beyond the core */
    private static function heldPlatforms(Team $business): array
    {
        return DB::table('platform_entitlements')->where('team_id', $business->id)
            ->whereIn('status', ['active', 'trial'])->where('source', '!=', 'core')
            ->pluck('platform_key')->unique()->values()->all();
    }

    private static function essentialsComplete(Team $business): bool
    {
        return self::missingEssentials($business) === [];
    }

    /**
     * @param  TeamProfile|null  $profile  when a list of businesses has read it already
     * @return list<string> what the business's page still needs, in words that finish "Still to add:"
     */
    public static function missingEssentials(Team $business, ?TeamProfile $profile = null): array
    {
        $profile ??= $business->profile()->first();

        return array_keys(array_filter([
            'a description' => blank($profile?->description),
            'your industry' => blank($business->industry) || $business->industry === 'general',
            'a way to contact you' => blank($profile?->website) && blank($profile?->contact_email) && blank($profile?->contact_phone),
        ]));
    }
}
