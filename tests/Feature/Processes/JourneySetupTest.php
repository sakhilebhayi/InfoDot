<?php

namespace Tests\Feature\Processes;

use App\Models\JourneyAnswer;
use App\Models\JourneySetting;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\JourneySetup;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Business journey, Phase C1: the setup check. Answers belong to the company, only the owner and administrators give them, and they set
 * the company's current level. Closed behind the journey desk switch.
 */
class JourneySetupTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $member;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        $this->member = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($this->member, ['role' => 'member']);

        foreach ((array) glob(database_path('processes/templates_*.php')) as $file) {
            TemplateDrafts::load((string) $file);
        }
        // Levels 1 and 2 published; the rest still in review.
        ProcessTemplate::whereIn('journey_level', [1, 2])->update(['status' => ProcessTemplate::PUBLISHED]);
    }

    private function openDesk(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'journey_desk')->update(['state' => 'available']);
    }

    /** @return array<int, string> every published level 1 template id => answer */
    private function allLevelOne(string $answer): array
    {
        return ProcessTemplate::published()->where('journey_level', 1)->pluck('id')->mapWithKeys(fn ($id) => [$id => $answer])->all();
    }

    public function test_it_is_closed_until_the_journey_desk_is_open(): void
    {
        $this->actingAs($this->owner)->get(route('business.journey.setup', $this->team))->assertNotFound();
        $this->actingAs($this->owner)->post(route('business.journey.setup.employs', $this->team), ['employs' => 'yes'])->assertNotFound();
        $this->actingAs($this->owner)->get(route('business.processes.templates', $this->team))->assertDontSee('Where we stand');
    }

    public function test_the_owner_answers_a_level_and_the_current_level_moves_on(): void
    {
        $this->openDesk();
        $setup = app(JourneySetup::class);
        $this->assertSame(1, $setup->currentLevel($this->team));

        $this->actingAs($this->owner)->get(route('business.processes.templates', $this->team))->assertSee('Where we stand');
        $this->actingAs($this->owner)->get(route('business.journey.setup', $this->team))->assertOk()
            ->assertSee('Do you employ people?')->assertSee('Registering the business')->assertSee('Save the answers for level 1');

        $answers = $this->allLevelOne(JourneyAnswer::IN_PLACE);
        $first = array_key_first($answers);
        $answers[$first] = JourneyAnswer::INFORMAL;
        $this->actingAs($this->owner)->post(route('business.journey.setup.answer', [$this->team, 1]), ['answers' => $answers])
            ->assertRedirect(route('business.journey.setup', [$this->team, 'level' => 1]))->assertSessionHas('status', count($answers).' answers saved.');

        $this->assertSame(count($answers), JourneyAnswer::where('team_id', $this->team->id)->where('answered_by', $this->owner->id)->count());
        // Done informally counts as having it: level 1 is through, so the company is on level 2.
        $this->assertSame(2, $setup->currentLevel($this->team));

        $this->actingAs($this->owner)->post(route('business.journey.setup.answer', [$this->team, 1]), ['answers' => $answers])->assertSessionHas('status', 'No changes.');
    }

    public function test_not_for_us_needs_a_reason_and_other_levels_or_drafts_cannot_be_answered_here(): void
    {
        $this->openDesk();
        $answers = $this->allLevelOne(JourneyAnswer::NOT_YET);
        $id = array_key_first($answers);

        $this->actingAs($this->owner)->post(route('business.journey.setup.answer', [$this->team, 1]), ['answers' => [$id => JourneyAnswer::NOT_FOR_US]])
            ->assertSessionHasErrors("reasons.$id");
        $this->assertSame(0, JourneyAnswer::count());

        $this->actingAs($this->owner)->post(route('business.journey.setup.answer', [$this->team, 1]), ['answers' => [$id => JourneyAnswer::NOT_FOR_US], 'reasons' => [$id => 'We are a branch of a registered company']])->assertRedirect();
        $this->assertSame('We are a branch of a registered company', JourneyAnswer::firstOrFail()->reason);

        // A level 3 template (unpublished) and a level 2 template posted to level 1 are ignored.
        $draft = ProcessTemplate::where('journey_level', 3)->firstOrFail();
        $levelTwo = ProcessTemplate::published()->where('journey_level', 2)->firstOrFail();
        $this->actingAs($this->owner)->post(route('business.journey.setup.answer', [$this->team, 1]), ['answers' => [$draft->id => 'in_place', $levelTwo->id => 'in_place']])->assertSessionHas('status', 'No changes.');
        $this->assertSame(1, JourneyAnswer::count());
    }

    public function test_members_read_the_answers_but_only_owners_and_administrators_give_them(): void
    {
        $this->openDesk();
        $answers = $this->allLevelOne(JourneyAnswer::IN_PLACE);
        $this->actingAs($this->owner)->post(route('business.journey.setup.answer', [$this->team, 1]), ['answers' => $answers])->assertRedirect();

        $this->actingAs($this->member)->get(route('business.journey.setup', [$this->team, 'level' => 1]))->assertOk()
            ->assertSee('In place')->assertDontSee('Save the answers for level 1')->assertSee('The owner and administrators give these answers.');
        $this->actingAs($this->member)->post(route('business.journey.setup.answer', [$this->team, 1]), ['answers' => $answers])->assertForbidden();
        $this->actingAs($this->member)->post(route('business.journey.setup.employs', $this->team), ['employs' => 'yes'])->assertForbidden();

        $outsider = User::factory()->create();
        $this->actingAs($outsider)->get(route('business.journey.setup', $this->team))->assertNotFound();

        $personal = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => true]);
        $this->actingAs($this->owner)->get(route('business.journey.setup', $personal))->assertNotFound();
    }

    public function test_employing_nobody_hides_the_staff_level_and_the_owner_can_choose_a_level(): void
    {
        $this->openDesk();
        $setup = app(JourneySetup::class);

        $this->actingAs($this->owner)->post(route('business.journey.setup.employs', $this->team), ['employs' => JourneySetting::NONE])->assertRedirect();
        $this->assertArrayNotHasKey(4, $setup->levels($this->team));
        $this->actingAs($this->owner)->get(route('business.journey.setup', $this->team))->assertDontSee('4. Taking on and managing staff');
        $this->actingAs($this->owner)->post(route('business.journey.setup.level', $this->team), ['level' => 4])->assertSessionHasErrors('level');

        $this->actingAs($this->owner)->post(route('business.journey.setup.employs', $this->team), ['employs' => JourneySetting::PLANNING])->assertRedirect();
        $this->assertArrayHasKey(4, $setup->levels($this->team));

        $this->actingAs($this->owner)->post(route('business.journey.setup.level', $this->team), ['level' => 3])->assertSessionHas('status', 'Your level is now 3. Running the business.');
        $this->assertSame(3, $setup->currentLevel($this->team));
        $this->actingAs($this->owner)->get(route('business.journey.setup', $this->team))->assertSee('Chosen by the owner');

        $this->actingAs($this->owner)->post(route('business.journey.setup.level', $this->team), ['level' => ''])->assertSessionHas('status', 'Your level now follows your answers.');
        $this->assertSame(1, $setup->currentLevel($this->team));
    }
}
