<?php

namespace Tests\Feature\Guide;

use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Guide\GuideSuggestions;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Business Guide G2: the button and panel on signed-in pages, the answer endpoint behind them, and the suggestions they start from. */
class GuidePanelTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['email_verified_at' => now()]);
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false, 'name' => 'Ndlovu Plumbing']);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
    }

    private function switchOn(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->update(['state' => 'available']);
    }

    public function test_the_feature_is_registered_switched_off(): void
    {
        $this->assertSame('development', DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'business_guide')->value('state'));
    }

    public function test_switched_off_there_is_no_button_and_no_answers(): void
    {
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertDontSee('data-guide', false);
        $this->actingAs($this->owner)->postJson(route('guide.answer'), ['q' => 'invoice'])->assertNotFound();
    }

    public function test_switched_on_every_signed_in_page_has_the_button_naming_the_business(): void
    {
        $this->switchOn();

        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()
            ->assertSee('data-guide', false)
            ->assertSee('Business Guide')
            ->assertSee('Answers are for', false)
            ->assertSee('Ndlovu Plumbing')
            ->assertSee(route('help'), false);
    }

    public function test_the_answer_endpoint_answers_as_json_and_marks_the_page_the_person_is_on(): void
    {
        $this->switchOn();
        $here = route('profile.edit');

        $response = $this->actingAs($this->owner)->postJson(route('guide.answer'), ['q' => 'change my password', 'here' => $here])->assertOk();

        $this->assertTrue($response->json('found'));
        $settings = collect($response->json('results'))->firstWhere('title', 'Settings');
        $this->assertNotNull($settings);
        $this->assertTrue($settings['here']);
    }

    public function test_an_address_outside_infodot_is_never_taken_as_the_current_page(): void
    {
        $this->switchOn();

        $response = $this->actingAs($this->owner)->postJson(route('guide.answer'), ['q' => 'change my password', 'here' => 'https://elsewhere.example/user/profile'])->assertOk();

        $this->assertFalse((bool) collect($response->json('results'))->firstWhere('title', 'Settings')['here']);
    }

    public function test_a_question_must_be_given_and_stay_short(): void
    {
        $this->switchOn();

        $this->actingAs($this->owner)->postJson(route('guide.answer'), ['q' => ''])->assertUnprocessable();
        $this->actingAs($this->owner)->postJson(route('guide.answer'), ['q' => str_repeat('a', 201)])->assertUnprocessable();
    }

    public function test_only_a_signed_in_person_can_ask(): void
    {
        $this->switchOn();

        $this->postJson(route('guide.answer'), ['q' => 'invoice'])->assertUnauthorized();
    }

    public function test_every_suggestion_finds_an_answer(): void
    {
        $this->switchOn();
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        foreach ((array) glob(database_path('processes/templates_batch*.php')) as $path) {
            TemplateDrafts::load((string) $path);
        }
        ProcessTemplate::query()->update(['status' => ProcessTemplate::PUBLISHED]);

        foreach (GuideSuggestions::all() as $question) {
            $this->actingAs($this->owner)->postJson(route('guide.answer'), ['q' => $question])->assertOk()->assertJsonPath('found', true);
        }
    }

    public function test_the_page_decides_the_suggestions(): void
    {
        $suggestions = app(GuideSuggestions::class);

        $this->assertContains('How do I change my password?', $suggestions->for('profile.edit'));
        $this->assertContains('Where do I create an invoice?', $suggestions->for(null));
        $this->assertLessThanOrEqual(4, count($suggestions->for('business.processes.mine')));
    }
}
