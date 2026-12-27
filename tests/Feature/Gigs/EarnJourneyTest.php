<?php

namespace Tests\Feature\Gigs;

use App\Models\PlatformFeature;
use App\Support\BusinessTools;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** R-76: "Earn" is the homepage's sixth journey (owner decision 2026-12-01), shown only once one of its features is open. */
class EarnJourneyTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_earn_journey_stays_off_the_homepage_while_the_gig_board_is_closed(): void
    {
        $this->assertNotContains('earn', array_column(BusinessTools::journey(), 'key'));
        $this->get('/')->assertOk()->assertDontSee('id="stage-earn"', false);
    }

    public function test_the_earn_journey_is_the_sixth_and_promises_no_income_once_gigs_open(): void
    {
        PlatformFeature::query()->where('platform_key', 'infodot')->where('key', 'gigs')->update(['state' => PlatformFeature::AVAILABLE]);

        $journey = BusinessTools::journey();
        $this->assertSame(['start', 'manage', 'connect', 'grow', 'special', 'earn'], array_column($journey, 'key'));
        $earn = $journey[5];
        $this->assertSame(route('gigs.index'), $earn['infodot'][0]['url']);

        // Owner, 2026-12-11: the homepage no longer shows the journey; the stage's own words still promise nothing.
        $this->assertSame('No business idea yet? Start by earning.', $earn['heading'] !== '' ? $earn['heading'] : $earn['title']);
    }
}
