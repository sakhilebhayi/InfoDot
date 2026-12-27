<?php

namespace Tests\Feature\Guide;

use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Guide\GuidePages;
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

    public function test_the_feature_is_switched_on(): void
    {
        // Owner, 2026-12-26: the guide is open to everyone signed in.
        $this->assertSame('available', DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'business_guide')->value('state'));
    }

    private function switchOff(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'business_guide')->update(['state' => 'development']);
    }

    public function test_switched_off_there_is_no_button_and_no_answers(): void
    {
        $this->switchOff();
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

    private function loadProcesses(?int $publish = null): void
    {
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        foreach ((array) glob(database_path('processes/templates_batch*.php')) as $path) {
            TemplateDrafts::load((string) $path);
        }
        $query = ProcessTemplate::query();
        if ($publish !== null) {
            $query->whereIn('id', ProcessTemplate::query()->orderBy('id')->limit($publish)->pluck('id'));
        }
        $query->update(['status' => ProcessTemplate::PUBLISHED]);
    }

    /** @return list<string> */
    private function suggestionsFor(User $who, string $page, ?Team $team = null): array
    {
        return $this->actingAs($who)->postJson(route('guide.suggestions'), ['page' => $page, 'team' => $team?->id])->assertOk()->json('suggestions');
    }

    public function test_every_suggestion_offered_to_an_owner_a_member_or_a_person_without_a_company_finds_an_answer(): void
    {
        $this->switchOn();
        // Only a few processes published, and the journey and goals switched off, as on a young live site.
        $this->loadProcesses(5);
        DB::table('platform_features')->where('platform_key', 'infodot')->whereIn('key', ['journey_desk', 'journey_goals', 'journey_insights'])->update(['state' => 'development']);
        $member = User::factory()->create(['email_verified_at' => now(), 'current_team_id' => $this->team->id]);
        $this->team->users()->attach($member, ['role' => 'member']);
        $alone = User::factory()->create(['email_verified_at' => now()]);

        foreach ([$this->owner, $member, $alone] as $who) {
            foreach (['dashboard', 'business.processes.mine', 'business.edit', 'teams.show', 'questions', 'profile.edit', 'ecosystem.widget'] as $page) {
                $offered = $this->suggestionsFor($who, $page);
                $this->assertNotEmpty($offered);
                $this->assertLessThanOrEqual(4, count($offered));
                foreach ($offered as $question) {
                    $this->actingAs($who)->postJson(route('guide.answer'), ['q' => $question])->assertOk()->assertJsonPath('found', true);
                }
            }
        }
    }

    public function test_a_member_is_not_invited_to_edit_the_business_page_and_a_person_without_a_company_is_not_offered_its_pages(): void
    {
        $this->switchOn();
        $member = User::factory()->create(['email_verified_at' => now(), 'current_team_id' => $this->team->id]);
        $this->team->users()->attach($member, ['role' => 'member']);
        $alone = User::factory()->create(['email_verified_at' => now()]);

        $this->assertContains('How do I update my business page?', $this->suggestionsFor($this->owner, 'business.edit'));
        $this->assertNotContains('How do I update my business page?', $this->suggestionsFor($member, 'business.edit'));
        $this->assertNotContains('Where can I see my outstanding steps?', $this->suggestionsFor($alone, 'business.processes.mine'));
        $this->assertContains('How do I change my password?', $this->suggestionsFor($alone, 'profile.edit'));
    }

    public function test_the_button_is_on_every_page_the_guide_knows(): void
    {
        $this->switchOn();

        foreach (app(GuidePages::class)->for($this->owner, $this->team) as $key => $page) {
            // Creating a company is a focused step in the guest layout (with signing in and verifying), which carries no guide.
            if ($key === 'new-business') {
                continue;
            }
            $response = $this->actingAs($this->owner)->get($page['url']);
            $this->assertSame(200, $response->status(), "{$key} ({$page['url']}) answered {$response->status()} ".($response->headers->get('Location') ?? ''));
            $this->assertStringContainsString('data-guide', (string) $response->getContent(), "{$key} ({$page['url']}) has no guide");
        }
        // A signed-in person on a public page (the process library) has it too.
        $this->actingAs($this->owner)->get(route('process-library'))->assertOk()->assertSee('data-guide', false);
        // A signed-out visitor never does.
        $this->app['auth']->forgetGuards();
        $this->get(route('process-library'))->assertOk()->assertDontSee('data-guide', false);
    }

    public function test_on_a_business_page_the_guide_answers_for_that_business_not_the_current_one(): void
    {
        $this->switchOn();
        $second = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false, 'name' => 'Khumalo Bakery']);

        $this->actingAs($this->owner)->get(route('business.processes.mine', $second))->assertOk()->assertSee('Khumalo Bakery');
        $steps = collect($this->actingAs($this->owner)->postJson(route('guide.answer'), ['q' => 'my steps', 'team' => $second->id])->json('results'))->firstWhere('title', 'My steps');
        $this->assertSame(route('business.processes.mine', $second), $steps['url']);
    }

    public function test_a_business_the_person_does_not_belong_to_is_never_used(): void
    {
        $this->switchOn();
        $stranger = User::factory()->create();
        $other = Team::factory()->create(['user_id' => $stranger->id, 'personal_team' => false]);

        $steps = collect($this->actingAs($this->owner)->postJson(route('guide.answer'), ['q' => 'my steps', 'team' => $other->id])->json('results'))->firstWhere('title', 'My steps');
        $this->assertSame(route('business.processes.mine', $this->team), $steps['url']);
    }

    public function test_answers_far_weaker_than_the_best_are_left_out(): void
    {
        $this->switchOn();
        $this->loadProcesses();

        $titles = fn (string $q): array => array_column($this->actingAs($this->owner)->postJson(route('guide.answer'), ['q' => $q])->json('results'), 'title');

        $this->assertSame(['Points'], $titles('Where are my points?'));
        $this->assertSame(['I cannot sign in'], $titles('I cannot sign in'));
        $this->assertContains('Dot.HR', $titles('How do I hire an employee?'));
    }
}
