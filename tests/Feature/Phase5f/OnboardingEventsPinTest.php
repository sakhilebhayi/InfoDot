<?php

namespace Tests\Feature\Phase5f;

use App\Models\OnboardingEvent;
use App\Models\Team;
use App\Models\User;
use App\Services\Growth\OnboardingEvents;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Refactoring Phase 5f: pins OnboardingEvents::record as it is today: only configured steps are written, one row per person, business and
 * step (scope 0 without a business), the first meta and time are kept, empty meta is stored as null, and a database failure is reported
 * and never thrown.
 */
class OnboardingEventsPinTest extends TestCase
{
    use RefreshDatabase;

    private function recorder(): OnboardingEvents
    {
        return app(OnboardingEvents::class);
    }

    public function test_a_step_that_is_not_configured_writes_nothing(): void
    {
        $user = User::factory()->create();

        $this->recorder()->record($user, 'not_a_step', null, ['from' => 'hero']);
        $this->recorder()->record($user, 'Account created');

        $this->assertSame(0, OnboardingEvent::count());
    }

    public function test_a_step_without_a_business_has_scope_zero_no_team_and_null_meta(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create();

        $this->recorder()->record($user, 'account_created');

        $event = OnboardingEvent::sole();
        $this->assertSame($user->id, $event->user_id);
        $this->assertSame('account_created', $event->step);
        $this->assertSame(0, (int) $event->scope);
        $this->assertNull($event->team_id);
        $this->assertNull($event->meta);
        $this->assertTrue($event->occurred_at->equalTo(now()));
    }

    public function test_a_step_with_a_business_keeps_the_team_and_the_meta(): void
    {
        $user = User::factory()->withPersonalTeam()->create();
        $team = $user->ownedTeams()->first();

        $this->recorder()->record($user, 'business_created', $team, ['from' => 'hero', 'count' => 2]);

        $event = OnboardingEvent::sole();
        $this->assertSame($team->id, (int) $event->scope);
        $this->assertSame($team->id, (int) $event->team_id);
        $this->assertSame(['from' => 'hero', 'count' => 2], $event->meta);
    }

    public function test_the_same_step_is_written_once_per_business_and_the_first_record_is_kept(): void
    {
        $this->freezeSecond();
        $user = User::factory()->withPersonalTeam()->create();
        $first = $user->ownedTeams()->first();
        $second = Team::factory()->create(['user_id' => $user->id]);

        $this->recorder()->record($user, 'team_invited', $first, ['from' => 'first']);
        $this->travel(5)->minutes();
        $this->recorder()->record($user, 'team_invited', $first, ['from' => 'again']);
        $this->recorder()->record($user, 'team_invited', $second);
        $this->recorder()->record($user, 'team_invited');

        $this->assertSame(3, OnboardingEvent::where('step', 'team_invited')->count());
        $kept = OnboardingEvent::where('scope', $first->id)->sole();
        $this->assertSame(['from' => 'first'], $kept->meta);
        $this->assertTrue($kept->occurred_at->equalTo(now()->subMinutes(5)));
        $this->assertSame([0, $first->id, $second->id], OnboardingEvent::orderBy('scope')->pluck('scope')->map(fn ($s) => (int) $s)->all());
    }

    public function test_the_same_step_for_two_people_is_two_rows(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();

        $this->recorder()->record($a, 'login_completed');
        $this->recorder()->record($b, 'login_completed');

        $this->assertSame(2, OnboardingEvent::where('step', 'login_completed')->count());
    }

    public function test_a_step_added_to_the_config_is_accepted(): void
    {
        config(['onboarding.steps.pinned_step' => 'Pinned step']);
        $user = User::factory()->create();

        $this->recorder()->record($user, 'pinned_step');

        $this->assertSame('pinned_step', OnboardingEvent::sole()->step);
    }

    public function test_a_database_failure_is_reported_and_not_thrown(): void
    {
        Exceptions::fake();
        $user = User::factory()->create();
        Schema::drop('onboarding_events');

        $this->recorder()->record($user, 'account_created');

        Exceptions::assertReported(QueryException::class);
    }
}
