<?php

namespace Tests\Feature\Licensing;

use App\Actions\Jetstream\InviteTeamMember;
use App\Models\Team;
use App\Models\TeamLicence;
use App\Models\User;
use App\Services\Licensing\FinanceEntitlements;
use App\Services\Licensing\SeatLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Purchased seats come only from Dot.Finance's signed answer; any failure leaves the licence untouched. */
class FinanceEntitlementsTest extends TestCase
{
    use RefreshDatabase;

    private function company(): Team
    {
        $owner = User::factory()->create();

        return Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['licensing.included_seats' => 3, 'licensing.finance_connected' => true, 'licensing.finance.url' => 'https://finance.test',
            'licensing.finance.secret' => 'shh-secret', 'licensing.finance.platform' => 'infodot']);
    }

    private function answer(array $over = []): array
    {
        return array_merge(['company_uuid' => 'x', 'status' => 'active', 'plan' => ['slug' => 'team', 'name' => 'Team'], 'seat_limit' => 8, 'storage_gb' => 10, 'features' => [], 'period_end' => null, 'trial_ends_at' => null, 'cancel_at_period_end' => false], $over);
    }

    public function test_a_signed_answer_sets_the_purchased_seats_and_is_audited(): void
    {
        $team = $this->company();
        Http::fake(['finance.test/*' => Http::response($this->answer())]);

        $this->assertTrue(app(FinanceEntitlements::class)->sync($team));

        $licence = TeamLicence::where('team_id', $team->id)->first();
        $this->assertSame([5, 'active', 'team'], [$licence->purchased_seats, $licence->payment_status, $licence->payment_ref]);
        $this->assertSame(8, app(SeatLedger::class)->summary($team)['capacity']);
        $this->assertDatabaseHas('team_licence_events', ['team_id' => $team->id, 'type' => 'capacity_changed']);
    }

    public function test_the_request_is_signed_over_the_method_and_path_as_finance_checks_it(): void
    {
        $team = $this->company();
        Http::fake(['finance.test/*' => Http::response($this->answer())]);

        app(FinanceEntitlements::class)->sync($team);

        Http::assertSent(function (Request $r) use ($team) {
            $ts = $r->header('X-InfoDot-Timestamp')[0] ?? null;
            $sig = $r->header('X-InfoDot-Signature')[0] ?? null;

            return $r->url() === 'https://finance.test/api/entitlements/'.$team->uuid
                && ($r->header('X-InfoDot-Platform')[0] ?? null) === 'infodot'
                && is_string($ts) && abs(time() - (int) $ts) <= 300
                && hash_equals('sha256='.hash_hmac('sha256', $ts.'.GET./api/entitlements/'.$team->uuid.'.', 'shh-secret'), (string) $sig);
        });
    }

    public function test_the_free_seats_are_a_floor_and_past_due_keeps_the_seats(): void
    {
        $team = $this->company();
        Http::fake(['finance.test/*' => Http::response($this->answer(['seat_limit' => 2, 'status' => 'past_due']))]);

        app(FinanceEntitlements::class)->sync($team);

        $s = app(SeatLedger::class)->summary($team);
        $this->assertSame(3, $s['capacity'], 'never below the free licences');
        $this->assertSame('past_due', $s['status']);
    }

    public function test_with_one_free_licence_a_plan_limit_of_three_means_two_paid(): void
    {
        config(['licensing.included_seats' => 1]);
        $team = $this->company();
        Http::fake(['finance.test/*' => Http::response($this->answer(['seat_limit' => 3]))]);

        app(FinanceEntitlements::class)->sync($team);

        $s = app(SeatLedger::class)->summary($team);
        $this->assertSame([2, 3], [$s['purchased'], $s['capacity']]);
    }

    public function test_a_frozen_company_is_not_re_priced_by_the_finance_read(): void
    {
        config(['licensing.included_seats' => 1]);
        $team = $this->company();
        TeamLicence::create(['team_id' => $team->id, 'included_seats' => 4, 'grandfathered_until' => now()->addDays(30)]);
        Http::fake(['finance.test/*' => Http::response($this->answer(['seat_limit' => 5]))]);

        app(FinanceEntitlements::class)->sync($team);

        $s = app(SeatLedger::class)->summary($team);
        $this->assertSame([4, 1, 5], [$s['included'], $s['purchased'], $s['capacity']], 'the frozen headcount is the free part; the plan adds on top only what exceeds it');
    }

    public function test_an_unlimited_plan_is_stored_as_a_large_capacity(): void
    {
        $team = $this->company();
        Http::fake(['finance.test/*' => Http::response($this->answer(['seat_limit' => null]))]);

        app(FinanceEntitlements::class)->sync($team);

        $this->assertGreaterThan(1000, app(SeatLedger::class)->summary($team)['capacity']);
    }

    public function test_a_failure_leaves_the_stored_licence_untouched(): void
    {
        $team = $this->company();
        TeamLicence::create(['team_id' => $team->id, 'purchased_seats' => 4, 'payment_status' => 'active']);

        foreach ([Http::response([], 500), Http::response(['error' => 'invalid_request'], 401), Http::response(['seat_limit' => 'lots', 'status' => 'active']), Http::response('not json', 200)] as $reply) {
            Cache::flush();
            Http::fake(['finance.test/*' => $reply]);
            app(FinanceEntitlements::class)->sync($team);
            $this->assertSame(4, TeamLicence::where('team_id', $team->id)->value('purchased_seats'));
        }

        Cache::flush();
        Http::fake(['finance.test/*' => fn () => throw new ConnectionException('down')]);
        $this->assertFalse(app(FinanceEntitlements::class)->sync($team));
        $this->assertSame(4, TeamLicence::where('team_id', $team->id)->value('purchased_seats'));
    }

    public function test_nothing_is_called_unless_finance_is_connected_and_configured(): void
    {
        Http::fake();
        $team = $this->company();

        config(['licensing.finance_connected' => false]);
        $this->assertFalse(app(FinanceEntitlements::class)->sync($team));
        config(['licensing.finance_connected' => true, 'licensing.finance.secret' => null]);
        $this->assertFalse(app(FinanceEntitlements::class)->sync($team));

        $personal = User::factory()->withPersonalTeam()->create()->currentTeam;
        config(['licensing.finance.secret' => 'shh-secret']);
        $this->assertFalse(app(FinanceEntitlements::class)->sync($personal), 'personal workspaces are never sent to finance');

        Http::assertNothingSent();
    }

    public function test_answers_are_cached_so_pages_do_not_call_finance_every_time(): void
    {
        $team = $this->company();
        Http::fake(['finance.test/*' => Http::response($this->answer())]);

        $this->assertTrue(app(FinanceEntitlements::class)->sync($team));
        $this->assertFalse(app(FinanceEntitlements::class)->sync($team));

        Http::assertSentCount(1);
    }

    public function test_the_invitation_check_uses_the_fresh_seat_count(): void
    {
        $team = $this->company();
        $owner = $team->owner;
        Http::fake(['finance.test/*' => Http::response($this->answer(['seat_limit' => 5]))]);
        Mail::fake();

        foreach (['a', 'b', 'c', 'd'] as $n) {
            app(InviteTeamMember::class)->invite($owner, $team, "$n@example.test", 'member');
        }

        $this->assertSame(4, $team->teamInvitations()->count(), 'five paid seats allow the owner plus four invitations');
    }

    public function test_a_company_finance_has_not_met_yet_is_free_not_a_fault_and_is_not_asked_about_again_at_once(): void
    {
        $team = $this->company();
        Http::fake(['finance.test/*' => Http::response(['error' => 'not_found'], 404)]);
        Log::spy();

        $this->assertFalse(app(FinanceEntitlements::class)->sync($team));
        $this->assertFalse(app(FinanceEntitlements::class)->sync($team));

        Http::assertSentCount(1);
        Log::shouldNotHaveReceived('warning');
        $this->assertSame(3, app(SeatLedger::class)->summary($team)['capacity']);
    }

    public function test_the_licences_panel_links_the_owner_to_buy_and_others_to_how_it_works(): void
    {
        config(['licensing.finance_connected' => true]);
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false]);
        $member = User::factory()->create(['email_verified_at' => now()]);
        $team->users()->attach($member, ['role' => 'admin']);

        $this->actingAs($owner)->get('/teams/'.$team->id)->assertOk()->assertSee('Buy licences')->assertSee('/licences/buy', false);
        $this->actingAs($member)->get('/teams/'.$team->id)->assertOk()->assertDontSee('Buy licences')->assertSee('How licences work')->assertSee('Only the owner can buy or change licences');
    }
}
