<?php

namespace App\Services\Onboarding;

use App\Models\BusinessKind;
use App\Models\CompanyProfileImport;
use App\Models\Team;
use App\Models\TeamProfile;
use App\Models\User;
use App\Services\Growth\OnboardingEvents;
use App\Support\BusinessKinds;
use App\Support\NextSteps;
use Illuminate\Contracts\Session\Session;

/**
 * Guided onboarding G2: what a person has answered while joining. Until the business exists the answers stay in the session, so somebody who
 * leaves half way leaves nothing behind. The business is made the ordinary way (CompanyCapture), and then holds the answers itself.
 */
class Joining
{
    private const KEY = 'joining';

    /** What a business is called until its owner names it. */
    public const NO_NAME = 'My business idea';

    /**
     * What brings a person here (owner brief of 2026-12-27). `stages` are the answers that fit on the fourth screen; one stage means the
     * person has already said it, so it is not asked again.
     *
     * @var array<string, array{label: string, hint: string, stages: list<string>}>
     */
    public const SITUATIONS = [
        'start' => ['label' => 'I want to start a new business', 'hint' => 'You know what it will be, or nearly.', 'stages' => ['starting']],
        'have' => ['label' => 'I already have a business', 'hint' => 'It is yours and it is running.', 'stages' => ['starting', 'running', 'growing', 'established']],
        'self' => ['label' => 'I work for myself', 'hint' => 'Self-employed, freelance or contracting.', 'stages' => ['starting', 'running', 'growing', 'established']],
        'skills' => ['label' => 'I want to turn a skill into a business', 'hint' => 'You can do the work. You want to be paid for it.', 'stages' => ['idea', 'starting', 'running']],
        'idea' => ['label' => 'I am exploring an idea', 'hint' => 'Nothing is decided. You do not need a name yet.', 'stages' => ['idea']],
        'manage' => ['label' => 'I manage a business for someone', 'hint' => 'You run it or represent it.', 'stages' => ['starting', 'running', 'growing', 'established']],
    ];

    public function __construct(private JoiningFeature $feature, private CompanyCapture $capture, private OnboardingEvents $events, private Session $session) {}

    public function on(): bool
    {
        return $this->feature->available();
    }

    public function situation(): ?string
    {
        $key = $this->session->get(self::KEY.'.situation');

        return is_string($key) && isset(self::SITUATIONS[$key]) ? $key : null;
    }

    /** The answer to put forward on the first screen: the one given, or what the person chose on the homepage. */
    public function likely(): ?string
    {
        return $this->situation() ?? match (NextSteps::stage($this->session->get('signup.stage'))) {
            null => null,
            'idea' => 'idea',
            'starting' => 'start',
            default => 'have',
        };
    }

    public function setSituation(User $user, string $situation): void
    {
        $this->session->put(self::KEY.'.situation', $situation);
        $this->events->record($user, 'situation_chosen', null, ['situation' => $situation]);
    }

    /** @return array{key: ?string, words: ?string} */
    public function kind(): array
    {
        return ['key' => $this->session->get(self::KEY.'.kind'), 'words' => $this->session->get(self::KEY.'.words')];
    }

    public function setKind(User $user, ?string $key, ?string $words): void
    {
        $this->session->put([self::KEY.'.kind' => $key, self::KEY.'.words' => $words]);
        if ($key !== null || $words !== null) {
            $this->events->record($user, 'kind_chosen');
        }
    }

    /**
     * Makes the business. Without a name it is private and called "My business idea" until its owner names it.
     *
     * @throws DuplicateCompanyFound
     */
    public function create(User $user, ?string $name, string $visibility): Team
    {
        $values = $name === null ? ['name' => self::NO_NAME, 'visibility' => TeamProfile::PRIVATE] : ['name' => $name, 'visibility' => $visibility];
        $industry = BusinessKinds::find($this->kind()['key'])['industry'] ?? null;
        $import = $this->capture->start($user, CompanyProfileImport::MANUAL);
        $this->capture->propose($import, CompanyProfileImport::MANUAL, ['name' => $values['name']]);

        $team = $this->capture->confirm($import, $user, [...$values, 'industry' => $industry]);
        $this->settle($user, $team);

        return $team;
    }

    /** Gives a business that was just made what was answered before it existed. Also used when the person filled in the full form instead. */
    public function settle(User $user, Team $team): void
    {
        ['key' => $key, 'words' => $words] = $this->kind();

        if (BusinessKinds::find($key) !== null) {
            BusinessKind::choose($team, $user, (string) $key);
        } elseif (filled($words)) {
            BusinessKind::keepWords($team, $user, (string) $words);
        }

        // Only a stage the person really named: "I am exploring an idea" is one, "I already have a business" is not. A skill that is not a
        // business yet starts as an idea, already chosen on the fourth screen, where it can be changed.
        $situation = $this->situation() ?? '';
        $stages = self::SITUATIONS[$situation]['stages'] ?? [];
        $stage = count($stages) === 1 || $situation === 'skills' ? $stages[0] : null;
        $profile = $team->profileOrNew();
        if ($stage !== null && blank($profile->stage)) {
            $profile->forceFill(['stage' => $stage])->save();
        }

        $this->session->put(self::KEY.'.team', $team->uuid);
    }

    /** The business made in this visit, so a second tap or the back button goes on instead of starting again. */
    public function made(User $user): ?Team
    {
        $uuid = $this->session->get(self::KEY.'.team');

        return is_string($uuid) ? Team::where('uuid', $uuid)->where('user_id', $user->id)->first() : null;
    }

    public function finish(): void
    {
        $this->session->forget([self::KEY, 'signup.stage']);
    }
}
