<?php

namespace App\Services\Platforms;

use App\Models\Team;
use App\Models\User;
use App\Services\Sso\ResumeAuthorize;
use App\Support\EcosystemHandoff;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Turns a refused access decision into the page a person reads (R-50 section 5): what happened, in plain words, and
 * the one next step that fits them (switch the platform on, ask the owner, open Dot.Finance, try later). Every door
 * that refuses a person in a browser answers with this same page, so a refusal never looks like an outage.
 */
class PlatformRefusal
{
    public function __construct(private readonly PlatformAccess $access) {}

    public function response(User $user, string $key, AccessDecision $decision, ?string $redirect = null, int $status = 403): Response
    {
        // R-54: a refused OIDC sign-in is parked so that switching the platform on resumes it (see ResumeAuthorize).
        ResumeAuthorize::remember(request());

        return response()->view('platforms.access', $this->explain($user, $key, $decision, $redirect), $status)
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /** @return array<string, mixed> */
    public function explain(User $user, string $key, AccessDecision $decision, ?string $redirect = null): array
    {
        $team = $decision->team;
        $reason = (string) $decision->reason;
        $facts = $this->facts($user, $key, $team, $reason);
        [$title, $message] = $this->wording($reason, $facts);

        return [
            'key' => $key,
            'platform' => $facts['platform'],
            'reason' => $reason,
            'title' => $title,
            'message' => $message,
            'companyUuid' => $team?->uuid,
            'canActivate' => $facts['canActivate'],
            'redirect' => EcosystemHandoff::safeRedirect($redirect),
            'financeUrl' => $this->toFinance($reason, $facts) ? EcosystemHandoff::launchUrl($user, 'finance') : null,
            'createCompany' => $reason === AccessDecision::NO_PERSONAL_ACCESS,
            'support' => $reason === AccessDecision::SUSPENDED,
        ];
    }

    /**
     * What the page needs to know about the platform and the reader: its name, the company's name, whether the reader
     * manages its platforms or owns it, whether they can switch the platform on here, and who to ask otherwise.
     *
     * @return array{platform: string, company: ?string, manages: bool, owns: bool, canActivate: bool, free: string, ask: string}
     */
    private function facts(User $user, string $key, ?Team $team, string $reason): array
    {
        $platform = (string) ($this->access->entry($key)->name ?? config('ecosystem.platforms.'.$key.'.name', $key));
        $company = $team !== null && ! $team->personal_team ? (string) $team->name : null;
        $manages = $team !== null && Gate::forUser($user)->check('managePlatforms', $team);
        $offer = $this->access->offer($key);
        $owner = $this->ownerName($team, $user);

        return [
            'platform' => $platform,
            'company' => $company,
            'manages' => $manages,
            'owns' => $team !== null && ! $team->personal_team && $user->ownsTeam($team),
            'canActivate' => $manages && $offer !== 'paid' && in_array($reason, [AccessDecision::NOT_ACTIVATED, AccessDecision::CANCELLED, AccessDecision::EXPIRED], true),
            'free' => $offer === 'free'
                ? "{$platform} is free to switch on."
                : "{$platform} is free while its pricing is being finalised. Nothing is charged now, and nothing will be charged later unless the owner agrees to a price first.",
            'ask' => $owner !== null ? "Ask {$owner}, who owns {$company}," : 'Ask the owner or an administrator of your company',
        ];
    }

    /**
     * The page's title and message for a reason.
     *
     * @param  array{platform: string, company: ?string, manages: bool, owns: bool, canActivate: bool, free: string, ask: string}  $f
     * @return array{0: string, 1: string}
     */
    private function wording(string $reason, array $f): array
    {
        ['platform' => $platform, 'company' => $company, 'ask' => $ask] = $f;

        return match ($reason) {
            AccessDecision::NOT_ACTIVATED, AccessDecision::CANCELLED, AccessDecision::EXPIRED => $this->switchedOff($reason, $f),
            AccessDecision::TRIAL_ENDED, AccessDecision::PAYMENT_REQUIRED, AccessDecision::NOT_LICENSED => $this->unpaid($reason, $f),
            AccessDecision::SUSPENDED => [
                "{$platform} is suspended for {$company}",
                "An InfoDot administrator has paused {$company}'s use of {$platform}. Nothing was deleted. Contact support to find out why and what happens next.",
            ],
            AccessDecision::NOT_PERMITTED_FOR_YOU => [
                "You have not been added to {$platform}",
                "{$company} uses {$platform} with selected people, and you are not one of them yet. {$ask} to add you.",
            ],
            AccessDecision::NO_PERSONAL_ACCESS => [
                "{$platform} is for companies",
                'Your personal workspace includes '.$this->coreNames().". To use {$platform}, switch to a company you belong to or create one.",
            ],
            AccessDecision::TEMPORARILY_UNAVAILABLE => [
                "{$platform} is temporarily unavailable",
                "Nothing is wrong with your account or your company's access. {$platform} is being worked on; try again later.",
            ],
            AccessDecision::NOT_LAUNCHED => ["We are getting {$platform} ready", "{$platform} opens here as soon as it is ready, and there is nothing to switch on until then."],
            AccessDecision::NOT_A_MEMBER => ['You are not in that company', "You can open {$platform} only for a company you belong to. Switch to one of your companies and try again."],
            default => ["Sign in to open {$platform}", 'Sign in with a verified email address, then try again.'],
        };
    }

    /**
     * The company has not switched the platform on, switched it off, or let it lapse: the reader switches it on here
     * when they may, and otherwise asks, or (an owner whose access ended) renews in Dot.Finance.
     *
     * @param  array{platform: string, company: ?string, manages: bool, owns: bool, canActivate: bool, free: string, ask: string}  $f
     * @return array{0: string, 1: string}
     */
    private function switchedOff(string $reason, array $f): array
    {
        ['platform' => $platform, 'company' => $company, 'manages' => $manages, 'owns' => $owns, 'canActivate' => $canActivate, 'free' => $free, 'ask' => $ask] = $f;

        return match ($reason) {
            AccessDecision::NOT_ACTIVATED => [
                "{$company} has not switched on {$platform}",
                $canActivate ? "{$free} Switching it on opens it for everyone in {$company}."
                    : ($manages ? "{$platform} has a price, and paid plans cannot be started yet. Nothing has been charged." : "{$ask} to switch it on. It takes them a moment."),
            ],
            AccessDecision::CANCELLED => [
                "{$company} switched {$platform} off",
                $canActivate ? "Nothing was deleted: what the company kept in {$platform} is still there. {$free}" : "Nothing was deleted. {$ask} to switch it on again.",
            ],
            default => [
                "{$company}'s access to {$platform} has ended",
                $canActivate ? "Nothing was deleted. {$free}" : ($owns ? 'Nothing was deleted. Renewing is done in Dot.Finance.' : "Nothing was deleted. {$ask} to renew it."),
            ],
        };
    }

    /**
     * A trial ended, a payment is waiting, or the reader has no licence: the owner is told where to settle it, anyone
     * else who to ask.
     *
     * @param  array{platform: string, company: ?string, manages: bool, owns: bool, canActivate: bool, free: string, ask: string}  $f
     * @return array{0: string, 1: string}
     */
    private function unpaid(string $reason, array $f): array
    {
        ['platform' => $platform, 'company' => $company, 'owns' => $owns, 'ask' => $ask] = $f;

        return match ($reason) {
            AccessDecision::TRIAL_ENDED => [
                "The trial of {$platform} has ended",
                $owns ? "What {$company} made during the trial is kept, and nothing was charged. Choosing a plan is done in Dot.Finance." : "What {$company} made during the trial is kept, and nothing was charged. {$ask} to choose a plan.",
            ],
            AccessDecision::PAYMENT_REQUIRED => [
                "{$platform} is waiting for a payment",
                $owns ? "{$company}'s payment for {$platform} has not been confirmed. Payments are handled in Dot.Finance; the platform opens again as soon as one is confirmed." : "{$company}'s payment for {$platform} has not been confirmed. {$ask} to settle it in Dot.Finance.",
            ],
            default => [
                "You do not have a licence in {$company} right now",
                $owns ? 'Open Team Licences to give someone a licence. Nothing was deleted.' : "Your account, your content and your place in {$company} are all still here. {$ask} to give you a licence; it takes them a moment.",
            ],
        };
    }

    /**
     * Whether the page opens Dot.Finance: for the owner, when a payment or a plan choice is what is missing, or when
     * the access ended and they cannot simply switch it on again.
     *
     * @param  array{platform: string, company: ?string, manages: bool, owns: bool, canActivate: bool, free: string, ask: string}  $f
     */
    private function toFinance(string $reason, array $f): bool
    {
        return $f['owns'] && (in_array($reason, [AccessDecision::PAYMENT_REQUIRED, AccessDecision::TRIAL_ENDED], true) || (! $f['canActivate'] && $reason === AccessDecision::EXPIRED));
    }

    /** The owner's name, for "ask ...": only for a company, and never when the reader is the owner. */
    private function ownerName(?Team $team, User $user): ?string
    {
        if ($team === null || $team->personal_team || $user->ownsTeam($team)) {
            return null;
        }

        $name = trim((string) $team->owner?->name);

        return $name === '' ? null : $name;
    }

    private function coreNames(): string
    {
        $names = $this->access->catalogue()->filter(fn ($entry) => $entry->is_core && $entry->key !== 'infodot')->pluck('name')->values()->all();
        $last = array_pop($names);

        return $names === [] ? (string) $last : implode(', ', $names).' and '.$last;
    }
}
