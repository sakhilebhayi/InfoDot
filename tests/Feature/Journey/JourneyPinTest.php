<?php

namespace Tests\Feature\Journey;

use App\Models\Enquiry;
use App\Models\PlatformEntitlement;
use App\Models\Team;
use App\Models\TeamProfile;
use App\Models\User;
use App\Services\Journey\Journey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Refactoring Phase 4g: pins the exact result of Journey::for() (every stage state, done, counted and the next action, plus the stage
 * urls and which stages can be set aside) so moving the facts and the per-stage state into their own methods cannot change it.
 */
class JourneyPinTest extends TestCase
{
    use RefreshDatabase;

    private function person(bool $verified = true): User
    {
        $user = User::factory()->create(['email_verified_at' => $verified ? Carbon::now() : null]);
        $personal = Team::factory()->create(['user_id' => $user->id, 'personal_team' => true]);
        $user->forceFill(['current_team_id' => $personal->id, 'platform_opened_at' => null])->save();

        return $user->fresh();
    }

    private function company(User $owner, array $attrs = []): Team
    {
        $team = Team::factory()->create($attrs + ['user_id' => $owner->id, 'personal_team' => false, 'name' => 'Karoo Boreholes']);
        $owner->forceFill(['current_team_id' => $team->id])->save();

        return $team;
    }

    private function profileFor(Team $team, array $attrs): TeamProfile
    {
        return TeamProfile::forceCreate($attrs + ['team_id' => $team->id]);
    }

    private function hold(Team $team, string $platform): void
    {
        PlatformEntitlement::create(['team_id' => $team->id, 'platform_key' => $platform, 'status' => 'active', 'source' => 'free']);
    }

    private function setAside(User $user, string $stage): void
    {
        DB::table('journey_skips')->insert(['user_id' => $user->id, 'stage' => $stage, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function journeyOf(User $user): array
    {
        return Journey::for($user->fresh());
    }

    private function statesOf(array $journey): array
    {
        return collect($journey['stages'])->pluck('state', 'key')->all();
    }

    /** A business with every fact in place: verified owner, essentials, discovery, an idea-stage profile, docs held, a platform opened, public enquiries. */
    private function everythingDone(): array
    {
        $user = $this->person();
        $team = $this->company($user, ['industry' => 'construction']);
        $this->profileFor($team, [
            'description' => 'Boreholes', 'contact_email' => 'a@b.co', 'stage' => 'idea', 'offering' => 'services',
            'challenges' => ['customers'], 'visibility' => TeamProfile::PUBLIC, 'accepts_enquiries' => true,
        ]);
        $this->hold($team, 'docs');
        $user->forceFill(['platform_opened_at' => now()])->save();

        return [$user, $team];
    }

    public function test_a_new_unverified_person_with_no_business(): void
    {
        $user = $this->person(verified: false);
        $j = $this->journeyOf($user);

        $this->assertSame([
            'account' => 'current', 'profile' => 'upcoming', 'discovery' => 'upcoming', 'planning' => 'upcoming', 'tools' => 'upcoming',
            'operations' => 'upcoming', 'customers' => 'upcoming', 'revenue' => 'untracked', 'growth' => 'untracked',
        ], $this->statesOf($j));
        $this->assertSame(0, $j['done']);
        $this->assertSame(7, $j['counted']);
        $this->assertSame([
            'stage' => 'account', 'title' => 'Confirm your email address', 'why' => 'It keeps your account safe and lets us reach you about your business.',
            'url' => route('verification.notice'), 'action' => 'Confirm my email',
        ], $j['next']);
        $this->assertNull($j['business']);
    }

    public function test_urls_and_set_aside_flags_with_no_business(): void
    {
        $j = $this->journeyOf($this->person());

        $this->assertSame([
            'account' => null, 'profile' => route('onboarding.business'), 'discovery' => null, 'planning' => null, 'tools' => null,
            'operations' => null, 'customers' => null, 'revenue' => null, 'growth' => null,
        ], collect($j['stages'])->pluck('url', 'key')->all());
        $this->assertSame([
            'stage' => 'profile', 'title' => 'Create your company profile',
            'why' => 'Your company is what you manage on InfoDot: its page, its people and its platforms. A name and a sentence is enough to start.',
            'url' => route('onboarding.business'), 'action' => 'Create your company',
        ], $j['next']);
    }

    public function test_verified_with_a_business_and_nothing_else(): void
    {
        $user = $this->person();
        $team = $this->company($user);
        $j = $this->journeyOf($user);

        $this->assertSame([
            'account' => 'done', 'profile' => 'current', 'discovery' => 'upcoming', 'planning' => 'upcoming', 'tools' => 'upcoming',
            'operations' => 'upcoming', 'customers' => 'upcoming', 'revenue' => 'untracked', 'growth' => 'untracked',
        ], $this->statesOf($j));
        $this->assertSame(1, $j['done']);
        $this->assertSame(7, $j['counted']);
        $this->assertSame([
            'stage' => 'profile', 'title' => 'Finish your business profile',
            'why' => 'A complete profile shows customers and partners who you are, and helps InfoDot suggest what fits.',
            'url' => route('business.edit', $team), 'action' => 'Complete the profile',
        ], $j['next']);
        $this->assertSame($team->id, $j['business']->id);
    }

    public function test_every_stage_url_label_milestone_and_set_aside_flag_with_a_business(): void
    {
        $user = $this->person();
        $team = $this->company($user);
        $stages = $this->journeyOf($user)['stages'];

        $this->assertSame([
            'account' => null,
            'profile' => route('business.edit', $team),
            'discovery' => route('journey.discovery'),
            'planning' => route('onboarding.recommendations'),
            'tools' => route('onboarding.recommendations'),
            'operations' => route('teams.show', $team).'#members',
            'customers' => route('journey.customers'),
            'revenue' => route('journey.growth'),
            'growth' => route('journey.growth'),
        ], collect($stages)->pluck('url', 'key')->all());
        $this->assertSame([
            'account' => false, 'profile' => true, 'discovery' => true, 'planning' => true, 'tools' => true,
            'operations' => true, 'customers' => true, 'revenue' => false, 'growth' => false,
        ], collect($stages)->pluck('can_set_aside', 'key')->all());
        $this->assertSame(array_keys(config('journey.stages')), collect($stages)->pluck('key')->all());
        foreach ($stages as $stage) {
            $this->assertSame(['key', 'label', 'state', 'milestone', 'url', 'can_set_aside'], array_keys($stage));
            $this->assertSame(config("journey.stages.{$stage['key']}.label"), $stage['label']);
            $this->assertSame(config("journey.stages.{$stage['key']}.milestone"), $stage['milestone']);
        }
    }

    public function test_planning_is_skipped_for_a_running_business_and_not_counted(): void
    {
        $user = $this->person();
        $team = $this->company($user);
        $this->profileFor($team, ['stage' => 'running']);
        $j = $this->journeyOf($user);

        $this->assertSame([
            'account' => 'done', 'profile' => 'current', 'discovery' => 'upcoming', 'planning' => 'skipped', 'tools' => 'upcoming',
            'operations' => 'upcoming', 'customers' => 'upcoming', 'revenue' => 'untracked', 'growth' => 'untracked',
        ], $this->statesOf($j));
        $this->assertSame(1, $j['done']);
        $this->assertSame(6, $j['counted']);
        $this->assertSame('profile', $j['next']['stage']);
    }

    public function test_planning_is_needed_at_the_idea_stage_and_done_by_a_planning_platform(): void
    {
        $user = $this->person();
        $team = $this->company($user);
        $this->profileFor($team, ['stage' => 'idea']);
        $this->hold($team, 'sheet');
        $j = $this->journeyOf($user);

        $this->assertSame([
            'account' => 'done', 'profile' => 'current', 'discovery' => 'upcoming', 'planning' => 'done', 'tools' => 'done',
            'operations' => 'upcoming', 'customers' => 'upcoming', 'revenue' => 'untracked', 'growth' => 'untracked',
        ], $this->statesOf($j));
        $this->assertSame(3, $j['done']);
        $this->assertSame(7, $j['counted']);
        $this->assertSame('profile', $j['next']['stage']);
    }

    public function test_a_non_planning_platform_does_tools_but_not_planning(): void
    {
        $user = $this->person();
        $team = $this->company($user);
        $this->profileFor($team, ['stage' => 'starting']);
        $this->hold($team, 'tasks');
        $j = $this->journeyOf($user);

        $this->assertSame([
            'account' => 'done', 'profile' => 'current', 'discovery' => 'upcoming', 'planning' => 'upcoming', 'tools' => 'done',
            'operations' => 'upcoming', 'customers' => 'upcoming', 'revenue' => 'untracked', 'growth' => 'untracked',
        ], $this->statesOf($j));
        $this->assertSame(2, $j['done']);
        $this->assertSame(7, $j['counted']);
    }

    public function test_a_set_aside_stage_not_done_is_set_aside_and_not_counted(): void
    {
        $user = $this->person();
        $this->company($user);
        $this->setAside($user, 'profile');
        $this->setAside($user, 'tools');
        $j = $this->journeyOf($user);

        $this->assertSame([
            'account' => 'done', 'profile' => 'set_aside', 'discovery' => 'current', 'planning' => 'upcoming', 'tools' => 'set_aside',
            'operations' => 'upcoming', 'customers' => 'upcoming', 'revenue' => 'untracked', 'growth' => 'untracked',
        ], $this->statesOf($j));
        $this->assertSame(1, $j['done']);
        $this->assertSame(5, $j['counted']);
        $this->assertSame([
            'stage' => 'discovery', 'title' => 'Tell us where your business is',
            'why' => 'A few questions (about two minutes) let InfoDot suggest the right knowledge and tools. You can skip any you are not sure about and change them later.',
            'url' => route('journey.discovery'), 'action' => 'Answer a few questions',
        ], $j['next']);
    }

    public function test_a_set_aside_stage_that_is_done_stays_done_and_counted(): void
    {
        $user = $this->person();
        $team = $this->company($user);
        $this->hold($team, 'tasks');
        $this->setAside($user, 'tools');
        $j = $this->journeyOf($user);

        $this->assertSame([
            'account' => 'done', 'profile' => 'current', 'discovery' => 'upcoming', 'planning' => 'upcoming', 'tools' => 'done',
            'operations' => 'upcoming', 'customers' => 'upcoming', 'revenue' => 'untracked', 'growth' => 'untracked',
        ], $this->statesOf($j));
        $this->assertSame(2, $j['done']);
        $this->assertSame(7, $j['counted']);
    }

    public function test_customers_is_done_by_an_existing_enquiry_while_the_profile_is_private(): void
    {
        $user = $this->person();
        $team = $this->company($user);
        $this->profileFor($team, ['stage' => 'running', 'visibility' => TeamProfile::PRIVATE, 'accepts_enquiries' => false]);
        Enquiry::forceCreate(['uuid' => (string) Str::uuid(), 'team_id' => $team->id, 'subject' => 'Quote', 'category' => 'general', 'status' => Enquiry::NEW]);
        $j = $this->journeyOf($user);

        $this->assertSame([
            'account' => 'done', 'profile' => 'current', 'discovery' => 'upcoming', 'planning' => 'skipped', 'tools' => 'upcoming',
            'operations' => 'upcoming', 'customers' => 'done', 'revenue' => 'untracked', 'growth' => 'untracked',
        ], $this->statesOf($j));
        $this->assertSame(2, $j['done']);
        $this->assertSame(6, $j['counted']);
    }

    public function test_a_private_profile_with_no_enquiry_leaves_customers_open(): void
    {
        $user = $this->person();
        $team = $this->company($user);
        $this->profileFor($team, ['stage' => 'running', 'visibility' => TeamProfile::PRIVATE, 'accepts_enquiries' => true]);

        $this->assertSame('upcoming', $this->statesOf($this->journeyOf($user))['customers']);
    }

    public function test_operations_is_not_done_when_no_platform_was_opened_though_one_is_held(): void
    {
        [$user] = $this->everythingDone();
        $user->forceFill(['platform_opened_at' => null])->save();
        $j = $this->journeyOf($user);

        $this->assertSame([
            'account' => 'done', 'profile' => 'done', 'discovery' => 'done', 'planning' => 'done', 'tools' => 'done',
            'operations' => 'current', 'customers' => 'done', 'revenue' => 'untracked', 'growth' => 'untracked',
        ], $this->statesOf($j));
        $this->assertSame(6, $j['done']);
        $this->assertSame(7, $j['counted']);
        $this->assertSame([
            'stage' => 'operations', 'title' => 'Bring your colleagues in',
            'why' => 'Running a business should not mean doing everything alone. Invite a colleague and open one of your platforms; you decide who can see what.',
            'url' => route('teams.show', $this->journeyOf($user)['business']).'#members', 'action' => 'Invite someone',
        ], $j['next']);
    }

    public function test_everything_done_leaves_no_next_step(): void
    {
        [$user, $team] = $this->everythingDone();
        $j = $this->journeyOf($user);

        $this->assertSame([
            'account' => 'done', 'profile' => 'done', 'discovery' => 'done', 'planning' => 'done', 'tools' => 'done',
            'operations' => 'done', 'customers' => 'done', 'revenue' => 'untracked', 'growth' => 'untracked',
        ], $this->statesOf($j));
        $this->assertSame(7, $j['done']);
        $this->assertSame(7, $j['counted']);
        $this->assertNull($j['next']);
        $this->assertSame($team->id, $j['business']->id);
    }
}
