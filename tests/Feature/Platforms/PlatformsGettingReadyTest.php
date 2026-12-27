<?php

namespace Tests\Feature\Platforms;

use App\Models\PlatformCatalogue;
use App\Models\Team;
use App\Models\User;
use App\Services\Platforms\PlatformAccess;
use App\Support\BusinessTools;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Owner, 2026-12-11: Dot.Mines, Dot.Emall, Dot.Ehail and Dot.Auction need Paystack accounts of their own. Until those are set up each is
 * shown as "Getting ready" and is opened by nobody from InfoDot. An administrator opens one again from the platform catalogue.
 */
class PlatformsGettingReadyTest extends TestCase
{
    use RefreshDatabase;

    private const HELD = ['mines', 'emall', 'ehail', 'auction'];

    private function member(): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $team = Team::factory()->create(['user_id' => $user->id, 'personal_team' => false]);
        $user->forceFill(['current_team_id' => $team->id])->save();

        return $user->fresh();
    }

    public function test_the_four_payment_platforms_are_held_and_nothing_else(): void
    {
        $this->assertSame(['auction', 'ehail', 'emall', 'mines'], PlatformCatalogue::where('operational_status', PlatformCatalogue::DEVELOPMENT)->orderBy('key')->pluck('key')->all());
    }

    public function test_none_of_them_opens_from_infodot_whichever_way_it_signs_people_in(): void
    {
        $user = $this->member();

        foreach (self::HELD as $key) {
            $this->assertTrue(app(PlatformAccess::class)->gettingReady($key), $key);

            $name = (string) config('ecosystem.platforms.'.$key.'.name');
            $response = $this->actingAs($user)->get(route('platform.launch', $key));
            $this->assertNotSame(302, $response->getStatusCode(), $key.' is not sent to its own front door');
            $response->assertSee('We are getting '.$name.' ready', false);
        }
    }

    public function test_the_business_tools_page_shows_them_as_getting_ready_with_nothing_to_open(): void
    {
        $html = html_entity_decode((string) $this->get(route('business-tools'))->assertOk()->getContent(), ENT_QUOTES | ENT_HTML5);

        foreach (self::HELD as $key) {
            if (! BusinessTools::shown($key)) {
                continue;
            }
            $name = (string) config('ecosystem.platforms.'.$key.'.name');
            $this->assertStringContainsString('We are getting '.$name.' ready.', $html, $key);
            $this->assertStringNotContainsString('>Explore '.$name.'</a>', $html, $key);
        }
        // A platform that is working keeps its way in.
        $this->assertStringContainsString('>Get started with Dot.Finance</a>', $html);
    }

    public function test_their_own_sign_in_through_infodot_keeps_working_so_nobody_is_locked_out(): void
    {
        $this->assertTrue(app(PlatformAccess::class)->decide($this->member(), 'mines')->allowed, 'Dot.Mines still signs its people in through InfoDot');
    }

    public function test_the_platforms_page_labels_them_getting_ready(): void
    {
        $html = (string) $this->actingAs($this->member())->get(route('ecosystem.widget'))->assertOk()->getContent();

        foreach (self::HELD as $key) {
            $this->assertMatchesRegularExpression('#data-platform="'.$key.'" data-state="not_launched".*?Getting ready#s', $html, $key);
        }
    }

    public function test_an_administrator_opens_one_again_by_setting_it_operational(): void
    {
        $user = $this->member();
        PlatformCatalogue::where('key', 'emall')->update(['operational_status' => PlatformCatalogue::OPERATIONAL]);

        $this->assertFalse(app(PlatformAccess::class)->gettingReady('emall'));
        $this->assertTrue(app(PlatformAccess::class)->gettingReady('mines'));
        $this->actingAs($user)->get(route('platform.launch', 'emall'))->assertDontSee('We are getting Dot.Emall ready', false);
    }
}
