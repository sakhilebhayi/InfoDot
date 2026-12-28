<?php

namespace Tests\Feature\Onboarding;

use App\Models\BusinessKind;
use App\Models\JourneySetting;
use App\Models\OnboardingEvent;
use App\Models\ProcessRun;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\TeamProfile;
use App\Models\User;
use App\Services\Onboarding\Joining;
use App\Support\Processes\SkillCatalogue;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Guided onboarding G2: five short screens that end on real work, and nothing written until the person says so. */
class JoiningTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        $this->user = User::factory()->create(['email_verified_at' => now()]);
        $personal = Team::factory()->create(['user_id' => $this->user->id, 'personal_team' => true]);
        $this->user->forceFill(['current_team_id' => $personal->id])->save();

        foreach ([...(array) glob(database_path('processes/templates_*.php')), ...(array) glob(database_path('processes/industry_*.php'))] as $file) {
            TemplateDrafts::load((string) $file);
        }
        ProcessTemplate::query()->update(['status' => ProcessTemplate::PUBLISHED]);
        foreach (['journey_desk', 'journey_fit', 'joining'] as $key) {
            $this->switch($key, 'available');
        }
        $this->actingAs($this->user);
    }

    private function switch(string $key, string $state): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', $key)->update(['state' => $state]);
    }

    private function business(): Team
    {
        return Team::where('user_id', $this->user->id)->where('personal_team', false)->sole();
    }

    public function test_somebody_with_only_an_idea_reaches_a_first_step_without_inventing_a_name(): void
    {
        $this->get(route('onboarding.business'))->assertRedirect(route('joining.situation'));
        $this->get(route('joining.situation'))->assertOk()->assertSee('What brings you here?')->assertSee('I am exploring an idea');
        $this->post(route('joining.situation.save'), ['situation' => 'idea'])->assertRedirect(route('joining.kind'));
        $this->get(route('joining.kind'))->assertOk()->assertSee('What is the idea?')->assertSee(route('earn.finder'));
        $this->post(route('joining.kind.save'))->assertRedirect(route('joining.name'));
        $this->assertSame(0, Team::where('personal_team', false)->count(), 'nothing exists until the name screen');

        $this->get(route('joining.name'))->assertOk()->assertSee('I have no name yet');
        $response = $this->post(route('joining.name.save'), ['no_name' => 1]);
        $team = $this->business();
        $response->assertRedirect(route('joining.now', $team));
        $this->assertSame(Joining::NO_NAME, $team->name);
        $this->assertSame([TeamProfile::PRIVATE, 'idea'], [$team->profile->visibility, $team->profile->stage]);

        $this->get(route('joining.now', $team))->assertOk()->assertSee('What do you most need help with?')->assertDontSee('Does anyone work for you?')->assertDontSee('How far along is it?');
        $this->post(route('joining.now.save', $team), ['challenge' => 'idea'])->assertRedirect(route('joining.first', $team));
        $page = $this->get(route('joining.first', $team))->assertOk()->assertSee('Start here')->assertSee('Start this now')->assertSee('give it to your business here');

        preg_match('#/journey/templates/([^/"]+)/start#', (string) $page->getContent(), $m);
        $this->post(route('business.journey.start', [$team, $m[1]]))->assertRedirect();
        $this->assertSame(1, ProcessRun::where('team_id', $team->id)->count());
        $this->assertSame(1, OnboardingEvent::where('step', 'first_process_started')->where('team_id', $team->id)->count());
    }

    public function test_the_answers_shape_the_business_and_its_journey(): void
    {
        $this->post(route('joining.situation.save'), ['situation' => 'have']);
        $this->get(route('joining.kind', ['q' => 'hair salon']))->assertOk()->assertSee('closest');
        $this->post(route('joining.kind.save'), ['kind' => 'restaurant']);
        $this->post(route('joining.name.save'), ['name' => 'Example Kitchen', 'visibility' => 'members']);
        $team = $this->business();

        $this->assertSame(['Example Kitchen', 'hospitality', 'members'], [$team->name, $team->industry, $team->profile->visibility]);
        $this->assertTrue(BusinessKind::where('team_id', $team->id)->where('kind', 'restaurant')->sole()->main);
        $this->assertNull($team->profile->stage, 'having a business does not say how far along it is');

        $this->post(route('joining.now.save', $team), ['stage' => 'running', 'employs' => 'yes', 'challenge' => 'customers']);
        $profile = $team->profile()->first();
        $this->assertSame(['running', 'yes', ['customers']], [$profile->stage, JourneySetting::where('team_id', $team->id)->value('employs'), $profile->challenges]);
        $this->get(route('joining.first', $team))->assertOk()->assertSee('from earlier levels to confirm')
            ->assertSee('What you asked for help with')->assertSee('Planning and running a marketing campaign');
    }

    public function test_a_skill_that_is_not_a_business_yet_starts_as_an_idea_and_can_say_otherwise(): void
    {
        $this->post(route('joining.situation.save'), ['situation' => 'skills']);
        $this->post(route('joining.name.save'), ['no_name' => 1]);
        $team = $this->business();
        $this->assertSame('idea', $team->profile->stage);
        $this->get(route('joining.now', $team))->assertOk()->assertSee('value="idea" checked', false);

        $this->post(route('joining.now.save', $team), ['stage' => 'running']);
        $this->assertSame('running', $team->profile()->value('stage'));
    }

    public function test_words_that_are_not_in_the_list_are_kept(): void
    {
        $this->post(route('joining.situation.save'), ['situation' => 'start']);
        $this->get(route('joining.kind', ['q' => 'zzyzx']))->assertOk()->assertSee('Nothing in the list matches')->assertSee('Keep my words');
        $this->post(route('joining.kind.save'), ['words' => 'zzyzx']);
        $this->post(route('joining.name.save'), ['no_name' => 1]);

        $this->assertSame('zzyzx', BusinessKind::where('team_id', $this->business()->id)->whereNull('kind')->value('words'));
    }

    public function test_only_the_first_screen_needs_an_answer_and_who_sees_a_named_business_is_never_assumed(): void
    {
        $this->get(route('joining.kind'))->assertRedirect(route('joining.situation'));
        $this->post(route('joining.name.save'), ['no_name' => 1])->assertRedirect(route('joining.situation'));
        $this->post(route('joining.situation.save'))->assertSessionHasErrors('situation');

        $this->post(route('joining.situation.save'), ['situation' => 'self']);
        $this->post(route('joining.name.save'), ['name' => 'Example Works'])->assertSessionHasErrors('visibility');
        $this->assertSame(0, Team::where('personal_team', false)->count());

        $this->post(route('joining.name.save'), ['name' => 'Example Works', 'visibility' => 'private']);
        $team = $this->business();
        $this->post(route('joining.now.save', $team), [])->assertRedirect(route('joining.first', $team));
        $this->assertSame(0, OnboardingEvent::where('step', 'place_given')->count());
        $this->get(route('joining.first', $team))->assertOk()->assertSee('Start this now');
    }

    public function test_a_second_tap_or_the_back_button_makes_nothing_twice(): void
    {
        $this->post(route('joining.situation.save'), ['situation' => 'start']);
        $this->post(route('joining.name.save'), ['no_name' => 1]);
        $team = $this->business();
        $this->post(route('joining.name.save'), ['no_name' => 1])->assertRedirect(route('joining.now', $team));
        $this->get(route('joining.situation'))->assertRedirect(route('joining.now', $team));
        $this->business();

        $this->get(route('joining.first', $team))->assertOk();
        $this->get(route('joining.situation'))->assertRedirect(route('dashboard'));
    }

    public function test_the_answers_land_on_the_business_in_the_address_and_only_for_those_who_run_it(): void
    {
        $first = Team::factory()->create(['user_id' => $this->user->id, 'personal_team' => false]);
        $second = Team::factory()->create(['user_id' => $this->user->id, 'personal_team' => false]);
        $this->user->forceFill(['current_team_id' => $first->id])->save();

        $this->post(route('joining.now.save', $second), ['stage' => 'growing']);
        $this->assertSame('growing', $second->profile()->value('stage'));
        $this->assertNull($first->profile()->value('stage'));

        // The same for the longer discovery questions, opened for one business and sent after switching to another.
        $this->get(route('journey.discovery'))->assertSee($first->uuid);
        $this->user->forceFill(['current_team_id' => $second->id])->save();
        $this->post(route('journey.discovery.update'), ['business' => $first->uuid, 'stage' => 'running'])->assertRedirect();
        $this->assertSame(['running', 'growing'], [$first->profile()->value('stage'), $second->profile()->value('stage')]);

        $other = Team::factory()->create(['user_id' => User::factory()->create()->id, 'personal_team' => false]);
        $this->get(route('joining.now', $other))->assertNotFound();
        $this->post(route('journey.discovery.update'), ['business' => $other->uuid, 'stage' => 'running'])->assertNotFound();
        $other->users()->attach($this->user, ['role' => 'member']);
        $this->get(route('joining.first', $other))->assertForbidden();
    }

    public function test_a_trade_still_being_checked_says_so_and_shows_none_of_it(): void
    {
        $trade = SkillCatalogue::all()['plumbing'];
        ProcessTemplate::whereIn('slug', [$trade['start'], $trade['run']])->update(['status' => ProcessTemplate::IN_REVIEW]);
        $this->post(route('joining.situation.save'), ['situation' => 'skills']);
        $this->post(route('joining.kind.save'), ['kind' => 'plumbing']);
        $this->post(route('joining.name.save'), ['no_name' => 1]);

        $this->get(route('joining.first', $this->business()))->assertOk()->assertSee('still being checked')->assertSee('Check this first.')
            ->assertDontSee($trade['restricted'])->assertDontSee(ProcessTemplate::where('slug', $trade['start'])->value('title'));
    }

    public function test_the_whole_form_stays_for_those_who_ask_and_takes_the_answers_along(): void
    {
        $this->post(route('joining.situation.save'), ['situation' => 'have']);
        $this->post(route('joining.kind.save'), ['kind' => 'restaurant']);
        $this->get(route('onboarding.business', ['form' => 1]))->assertOk()->assertSee('Set up your company');
        $this->post(route('onboarding.business.store'), ['name' => 'Example Kitchen', 'description' => 'We cook.', 'visibility' => 'private'])->assertRedirect(route('joining.now', $this->business()));
        $this->assertSame('restaurant', BusinessKind::where('team_id', $this->business()->id)->value('kind'));
    }

    public function test_switched_off_everything_is_as_it_was(): void
    {
        foreach (['joining', 'journey_fit'] as $key) {
            $this->switch('joining', 'available');
            $this->switch('journey_fit', 'available');
            $this->switch($key, 'development');
            $this->app->forgetScopedInstances();
            $this->get(route('onboarding.business'))->assertOk()->assertSee('Set up your company');
            $this->get(route('joining.situation'))->assertNotFound();
        }
    }
}
