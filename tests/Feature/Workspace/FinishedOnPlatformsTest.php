<?php

namespace Tests\Feature\Workspace;

use App\Models\PlatformEntitlement;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Week\WeeklyReview;
use App\Services\Workspace\PlatformActivityFeed;
use App\Support\Processes\TemplateDrafts;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Guided onboarding G8: the weekly review also says what the business finished on its Dot platforms, from the totals they report. */
class FinishedOnPlatformsTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->on('2027-01-06 08:00');
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        DB::table('platform_features')->where('platform_key', 'infodot')->whereIn('key', ['journey_desk', 'workspace', 'work_list', 'home_stages', 'the_week'])->update(['state' => 'available']);
        foreach ((array) glob(database_path('processes/templates_*.php')) as $file) {
            TemplateDrafts::load((string) $file);
        }
        ProcessTemplate::query()->update(['status' => ProcessTemplate::PUBLISHED]);
        foreach (['tasks', 'projects', 'forms'] as $key) {
            PlatformEntitlement::create(['team_id' => $this->team->id, 'platform_key' => $key, 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone']);
        }
    }

    /** A time in South Africa. */
    private function on(string $time): void
    {
        $this->travelTo(CarbonImmutable::parse($time, 'Africa/Johannesburg'));
        app()->forgetScopedInstances();
    }

    /** @param  array<string, int>  $figures */
    private function reports(string $platform, array $figures): void
    {
        app(PlatformActivityFeed::class)->receive($platform, $this->team, [], [], true, array_map(fn (string $l): array => ['label' => $l, 'count' => $figures[$l]], array_keys($figures)));
    }

    /** @return list<string>|null */
    private function finished(?User $for = null): ?array
    {
        return app(WeeklyReview::class)->for($this->team, $for ?? $this->owner, collect())['elsewhere'] ?? null;
    }

    public function test_last_weeks_finished_work_is_named_by_platform_and_nothing_else_is(): void
    {
        $this->reports('tasks', ['Done this week' => 14, 'Overdue' => 3]);
        $this->reports('projects', ['Done this week' => 1]);
        $this->reports('forms', ['Sent in this week' => 9]);

        $this->on('2027-01-11 08:00');
        $this->reports('tasks', ['Done this week' => 0, 'Overdue' => 3]);

        $this->assertSame(['1 project task in Dot.Projects', '14 tasks in Dot.Tasks'], collect($this->finished())->sort()->values()->all());
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertSee('data-week-review', false)->assertSee('The business finished ')->assertSee('14 tasks in Dot.Tasks');
    }

    public function test_a_report_just_after_midnight_on_monday_does_not_wipe_last_week(): void
    {
        $this->reports('tasks', ['Done this week' => 14]);
        $this->on('2027-01-11 00:20');
        $this->reports('tasks', ['Done this week' => 0]);

        $this->on('2027-01-11 08:00');
        $this->assertSame(['14 tasks in Dot.Tasks'], $this->finished());
    }

    public function test_a_person_who_may_not_use_the_platform_is_told_nothing_about_it(): void
    {
        $this->reports('projects', ['Done this week' => 5]);
        $member = User::factory()->create();
        $this->team->users()->attach($member, ['role' => 'member']);
        PlatformEntitlement::where('team_id', $this->team->id)->where('platform_key', 'projects')->update(['access_mode' => 'selected']);

        $this->on('2027-01-11 08:00');
        $this->assertNull($this->finished($member));
        $this->assertSame(['5 project tasks in Dot.Projects'], $this->finished());
    }
}
