<?php

namespace Tests\Feature\Points;

use App\Models\Team;
use App\Models\User;
use App\Services\Points\Reward;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Refactoring Phase 3a: the points screen paths the earlier tests did not reach, pinned before the controller is split. */
class PointsScreenGapsTest extends TestCase
{
    use FakesDopemine;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->upstream['GET /api/points/{uuid}'] = Http::response($this->summaryBody(50));
        $this->fakeDopemine();
    }

    private function member(): User
    {
        $user = User::factory()->create(['email_verified_at' => Carbon::now()]);
        $team = Team::factory()->create(['user_id' => $user->id, 'personal_team' => true]);
        $user->forceFill(['current_team_id' => $team->id])->save();

        return $user;
    }

    private function ticketFor(string $html, string $rewardName): string
    {
        $section = (string) strstr($html, $rewardName);
        $this->assertSame(1, preg_match('/name="ticket" value="([A-Za-z0-9]{32})"/', $section, $m), "No Redeem form for $rewardName.");

        return $m[1];
    }

    public function test_when_the_catalogue_cannot_be_checked_before_paying_nothing_is_spent_and_the_same_form_works_later(): void
    {
        $user = $this->member();
        $token = $this->ticketFor($this->actingAs($user)->get('/points')->getContent(), 'R50 billing credit');
        $rewards = $this->upstream['GET /api/points/rewards'];
        $this->upstream['GET /api/points/rewards'] = Http::response('down', 503);

        $this->post('/points/redeem', ['ticket' => $token])->assertRedirect(route('points'));

        $this->assertCount(0, $this->sent('POST', '/api/points/redemptions'));
        $this->assertSame(['level' => 'error', 'message' => 'The points service is unavailable right now, so nothing was spent. Try again in a moment.'], session('points_notice'));

        $this->upstream['GET /api/points/rewards'] = $rewards;
        $this->upstream['POST /api/points/redemptions'] = Http::response($this->receipt(), 201);
        $this->post('/points/redeem', ['ticket' => $token])->assertRedirect(route('points'));

        $this->assertCount(1, $this->sent('POST', '/api/points/redemptions'), 'The form was not used up by the outage.');
    }

    public function test_a_summary_without_a_whole_number_balance_is_treated_as_unavailable_not_as_zero(): void
    {
        $this->upstream['GET /api/points/{uuid}'] = Http::response(['balance' => '50'] + $this->summaryBody(50));

        $response = $this->actingAs($this->member())->get('/points')->assertOk();

        $response->assertViewHas('summaryDown', true);
        $response->assertViewHas('balance', null);
        $response->assertViewHas('state', 'ok');
    }

    public function test_when_every_part_of_the_service_fails_the_page_is_in_the_unavailable_state(): void
    {
        $this->upstream['GET /api/points/{uuid}'] = Http::response('boom', 500);
        $this->upstream['GET /api/points/rewards'] = Http::response('boom', 500);
        $this->upstream['GET /api/points/redemptions'] = Http::response('boom', 500);

        $response = $this->actingAs($this->member())->get('/points')->assertOk();

        $response->assertViewHas('state', 'unavailable');
        $response->assertViewHas('catalogue', []);
        $response->assertViewHas('catalogueDown', true);
        $response->assertViewHas('historyDown', true);
    }

    public function test_the_catalogue_is_grouped_by_kind_in_the_order_of_the_kinds(): void
    {
        $response = $this->actingAs($this->member())->get('/points')->assertOk();

        $catalogue = $response->viewData('catalogue');
        $this->assertSame(array_values(array_intersect(Reward::KINDS, array_keys($catalogue))), array_keys($catalogue));
        foreach ($catalogue as $kind => $entries) {
            foreach ($entries as $entry) {
                $this->assertSame($kind, $entry['reward']->kind);
                $this->assertArrayHasKey('token', $entry);
                $this->assertArrayHasKey('unconfirmed', $entry);
            }
        }
    }
}
