<?php

namespace Tests\Feature;

use App\Models\BookingSetting;
use App\Models\Team;
use App\Models\TeamProfile;
use App\Models\User;
use App\Models\WorkingHour;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Booking\BuildsBookingBusinesses;
use Tests\TestCase;

/**
 * Passing a business page on: a public business page and its booking page carry a WhatsApp message that holds the link,
 * a copy button, and for a signed-out visitor one line saying the page was made on InfoDot. A page that is not open to
 * anyone has nothing to send, and says so to the people who can change that.
 */
class BusinessPageShareTest extends TestCase
{
    use BuildsBookingBusinesses;
    use RefreshDatabase;

    private Team $team;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-20 08:00:00', 'UTC'));
        [$this->team, $this->owner] = $this->business('available');
        $this->team->profileOrNew()->forceFill(['visibility' => TeamProfile::PUBLIC, 'description' => 'We move freight across Mpumalanga.'])->save();
    }

    private function page(): string
    {
        return route('business.show', $this->team);
    }

    private function whatsapp(string $say, string $url): string
    {
        return 'https://wa.me/?text='.rawurlencode($say.' '.$url);
    }

    public function test_a_visitor_to_a_public_page_can_pass_it_on_and_is_told_where_it_was_made(): void
    {
        $this->get($this->page())->assertOk()
            ->assertSee('Pass it on')
            ->assertSee($this->whatsapp('Have a look at Dlamini Freight on InfoDot:', $this->page()), false)
            ->assertSee('data-copy-from="share-link"', false)
            ->assertSee('<code class="ix-share__link" id="share-link">'.$this->page().'</code>', false)
            ->assertSee('Dlamini Freight made this page on InfoDot.')
            ->assertSee('href="'.route('register').'"', false)
            ->assertSee('<meta property="og:title" content="Dlamini Freight">', false)
            ->assertSee('<meta property="og:description" content="We move freight across Mpumalanga.">', false)
            ->assertSee('<meta property="og:url" content="'.$this->page().'">', false)
            // A business page is the business's own: never InfoDot's picture.
            ->assertDontSee('infodot-share.jpg', false);
    }

    public function test_the_owner_is_given_words_for_customers_and_no_made_on_line(): void
    {
        $this->actingAs($this->owner)->get($this->page())->assertOk()
            ->assertSee('Send your page to customers')
            ->assertSee($this->whatsapp('Find Dlamini Freight on InfoDot:', $this->page()), false)
            ->assertSee('Anyone with the link can open the page, signed in or not.')
            ->assertDontSee('made this page on InfoDot');
    }

    public function test_a_signed_in_visitor_can_pass_it_on_but_is_not_asked_to_register(): void
    {
        $this->actingAs(User::factory()->create(['email_verified_at' => now()]))->get($this->page())->assertOk()
            ->assertSee('Pass it on')
            ->assertDontSee('made this page on InfoDot');
    }

    public function test_a_page_that_is_not_open_to_anyone_has_nothing_to_send(): void
    {
        $this->team->profile->forceFill(['visibility' => TeamProfile::MEMBERS])->save();

        $this->actingAs($this->owner)->get($this->page())->assertOk()
            ->assertSee('Send your page to customers')
            ->assertSee('Only people signed in to InfoDot can open this page')
            ->assertSee('Open it to anyone')
            ->assertDontSee('wa.me', false);

        $this->actingAs(User::factory()->create(['email_verified_at' => now()]))->get($this->page())->assertOk()
            ->assertDontSee('Pass it on')
            ->assertDontSee('wa.me', false)
            ->assertDontSee('og:title', false);

        $this->team->profile->forceFill(['visibility' => TeamProfile::PRIVATE])->save();
        $this->actingAs($this->owner)->get($this->page())->assertOk()
            ->assertSee('Nobody outside Dlamini Freight can open this page yet')
            ->assertDontSee('wa.me', false);
    }

    public function test_a_share_is_counted_once_for_a_visitor_and_never_for_the_business_itself(): void
    {
        $agent = ['User-Agent' => 'Mozilla/5.0 (Linux; Android 14) Mobile Safari'];
        $count = fn () => (int) DB::table('business_stats_daily')->where('team_id', $this->team->id)->where('metric', 'share')->sum('count');

        $this->actingAs($this->owner)->withHeaders($agent)->post(route('business.track', [$this->team, 'share']))->assertNoContent();
        $this->assertSame(0, $count());

        $this->app['auth']->forgetGuards();
        $this->withHeaders($agent)->post(route('business.track', [$this->team, 'share']))->assertNoContent();
        $this->withHeaders($agent)->post(route('business.track', [$this->team, 'share']))->assertNoContent();
        $this->assertSame(1, $count());

        $this->actingAs($this->owner)->get(route('business.insights', $this->team))->assertOk()
            ->assertSee('Visitors also passed your page on 1 time with the WhatsApp button.');
    }

    public function test_the_booking_page_can_be_passed_on_while_bookings_are_open(): void
    {
        BookingSetting::forceCreate(['team_id' => $this->team->id, 'enabled' => true, 'calendar_published' => true, 'approval_mode' => 'auto', 'timezone' => 'Africa/Johannesburg', 'min_notice_minutes' => 0, 'horizon_days' => 365]);
        WorkingHour::forceCreate(['team_id' => $this->team->id, 'weekday' => 1, 'starts_at' => '09:00', 'ends_at' => '17:00']);
        $this->type($this->team, ['name' => 'Initial consultation']);
        $book = route('business.book', $this->team);

        $this->get($book)->assertOk()
            ->assertSee('Pass this booking page on')
            ->assertSee($this->whatsapp('You can book an appointment with Dlamini Freight here:', $book), false)
            ->assertSee('Dlamini Freight takes bookings on InfoDot.');

        $this->actingAs($this->owner)->get($book)->assertOk()
            ->assertSee('Send your booking page to customers')
            ->assertSee($this->whatsapp('Book an appointment with Dlamini Freight:', $book), false)
            ->assertDontSee('takes bookings on InfoDot');

        $this->team->profile->forceFill(['visibility' => TeamProfile::MEMBERS])->save();
        $this->actingAs($this->owner)->get($book)->assertOk()->assertDontSee('wa.me', false);
    }
}
