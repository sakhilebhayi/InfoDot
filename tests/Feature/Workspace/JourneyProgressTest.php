<?php

namespace Tests\Feature\Workspace;

use App\Models\BusinessProcess;
use App\Models\JourneyAnswer;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\JourneySetup;
use App\Support\IndustryPacks;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Business workspace, W2: how far the business has come. Counts come only from the company's answers and processes; "not for us" never
 * counts; members see it, outsiders get a 404, and it stays closed while the journey desk is closed.
 */
class JourneyProgressTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $member;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        // What each page says before the switches of guided onboarding; what it says with all of them on is in GuidedOnboardingOpenTest.
        DB::table('platform_features')->where('platform_key', 'infodot')->whereIn('key', ['journey_fit', 'continue', 'the_week', 'usual_week'])->update(['state' => 'development']);
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        $this->member = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($this->member, ['role' => 'member']);

        foreach ((array) glob(database_path('processes/templates_*.php')) as $file) {
            TemplateDrafts::load((string) $file);
        }
        ProcessTemplate::query()->update(['status' => ProcessTemplate::PUBLISHED]);
    }

    private function open(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'journey_desk')->update(['state' => 'available']);
    }

    public function test_it_is_closed_while_the_journey_desk_is_closed_and_to_outsiders(): void
    {
        $this->actingAs($this->owner)->get(route('business.journey.progress', $this->team))->assertNotFound();

        $this->open();
        $this->actingAs(User::factory()->create())->get(route('business.journey.progress', $this->team))->assertNotFound();
        $this->actingAs($this->member)->get(route('business.journey.progress', $this->team))->assertOk()->assertSee('data-journey-progress', false);
    }

    public function test_counts_come_from_answers_and_not_for_us_never_counts(): void
    {
        $this->open();
        [$a, $b, $c] = ProcessTemplate::published()->where('journey_level', 1)->orderBy('id')->limit(3)->get()->all();
        // The business has said nothing about its industry, so the processes written for one kind of business are not in its journey.
        $total = ProcessTemplate::published()->get()->reject(fn (ProcessTemplate $t) => IndustryPacks::industryOf($t->slug) !== null)->count();
        app(JourneySetup::class)->answerLevel($this->team, $this->owner, 1, [
            $a->id => JourneyAnswer::IN_PLACE,
            $b->id => JourneyAnswer::NOT_FOR_US,
        ], [$b->id => 'We only sell online.']);

        $page = $this->actingAs($this->owner)->get(route('business.journey.progress', $this->team))->assertOk();

        $page->assertSeeText('1 of '.($total - 1).' established')
            ->assertSeeText('1 established, 0 in progress, '.(ProcessTemplate::published()->where('journey_level', 1)->count() - 2).' outstanding, 1 set aside')
            ->assertSee('not whether it will succeed');
        // The next thing to prioritise is the first outstanding process at the company's level, never the one set aside.
        $this->assertStringContainsString($c->title, (string) $page->getContent());
        $page->assertSee('data-progress-focus', false);
    }

    public function test_a_process_due_for_review_needs_attention(): void
    {
        $this->open();
        BusinessProcess::forceCreate(['uuid' => (string) Str::uuid(), 'team_id' => $this->team->id, 'name' => 'Paying suppliers', 'status' => BusinessProcess::APPROVED, 'created_by' => $this->owner->id, 'next_review_on' => today()->subDay()]);

        $this->actingAs($this->owner)->get(route('business.journey.progress', $this->team))->assertOk()
            ->assertSee('Review Paying suppliers')->assertSee('data-progress-attention', false);
    }

    public function test_the_desk_links_to_it(): void
    {
        $this->open();
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertSee(route('business.journey.progress', $this->team), false);
    }
}
