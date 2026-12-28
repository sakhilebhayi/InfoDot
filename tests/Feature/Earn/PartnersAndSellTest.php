<?php

namespace Tests\Feature\Earn;

use App\Models\BusinessPack;
use App\Models\LicenceBatch;
use App\Models\PartnerCommission;
use App\Models\PartnerProfile;
use App\Models\PlatformFeature;
use App\Models\PlatformPaymentConfirmation;
use App\Models\Team;
use App\Models\TeamProfile;
use App\Models\User;
use App\Services\Earn\PartnerProgramme;
use App\Services\Earn\SellWhatYouKnow;
use App\Support\Knowledge\Signature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Jetstream\Contracts\CreatesTeams;
use Tests\TestCase;

/** R-76 P4: Become a Dot partner and Sell what you know, plus the last five packs. */
class PartnersAndSellTest extends TestCase
{
    use RefreshDatabase;

    private User $partner;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        PlatformFeature::query()->where('platform_key', 'infodot')->whereIn('key', ['partners', 'sell_what_you_know'])->update(['state' => PlatformFeature::AVAILABLE]);
        config(['gigs.payments.enabled' => true, 'gigs.payments.url' => 'https://finance.test', 'gigs.payments.secret' => 's3cret']);
        Http::fake(['finance.test/api/gig-escrow/recipients' => Http::response(['recipient_id' => 9, 'last4' => '4321', 'bank_code' => '001']),
            'finance.test/api/gig-escrow/payouts' => Http::response(['status' => 'sending']), 'finance.test/*' => Http::response([])]);
        $this->partner = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $this->owner = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
    }

    private function joined(): PartnerProfile
    {
        $this->actingAs($this->partner)->post(route('earn.partners.join'), ['adult' => '1', 'terms' => '1'])->assertRedirect();

        return PartnerProfile::where('user_id', $this->partner->id)->firstOrFail();
    }

    private function business(): Team
    {
        return Team::forceCreate(['user_id' => $this->owner->id, 'name' => 'Spaza on Main', 'personal_team' => false]);
    }

    private function paidLicence(Team $team, int $amount = 50000, string $type = PlatformPaymentConfirmation::PAID): LicenceBatch
    {
        $batch = LicenceBatch::forceCreate(['uuid' => (string) Str::uuid(), 'team_id' => $team->id, 'quantity' => 2, 'interval' => LicenceBatch::MONTH, 'unit_price_minor' => intdiv($amount, 2), 'total_minor' => $amount, 'currency' => 'ZAR', 'status' => LicenceBatch::PENDING]);
        app(PartnerProgramme::class)->onLicenceEvent($type, $team, $batch, $amount, (string) Str::uuid());

        return $batch;
    }

    public function test_joining_needs_18_plus_and_the_terms_and_gives_a_link(): void
    {
        $this->actingAs($this->partner)->post(route('earn.partners.join'), ['terms' => '1'])->assertSessionHasErrors('adult');
        $profile = $this->joined();
        $this->actingAs($this->partner)->get(route('earn.partners'))->assertOk()->assertSee(route('earn.partner.link', $profile->code));
        $this->assertMatchesRegularExpression('/^P[A-Z0-9]{7}$/', $profile->code);
    }

    public function test_the_partner_link_remembers_the_partner_and_a_new_business_is_linked(): void
    {
        $profile = $this->joined();
        $this->app['auth']->forgetGuards();
        $this->get(route('earn.partner.link', $profile->code))->assertRedirect()->assertCookie(config('earn.partners.cookie'), $profile->code);

        // The business is created by the owner's browser that followed the link (Jetstream's Livewire form calls the CreateTeam action).
        $this->app['request']->cookies->set(config('earn.partners.cookie'), $profile->code);
        app(CreatesTeams::class)->create($this->owner, ['name' => 'Mama Thandi Catering', 'visibility' => 'private']);

        $team = Team::where('name', 'Mama Thandi Catering')->firstOrFail();
        $this->assertDatabaseHas('partner_businesses', ['team_id' => $team->id, 'partner_user_id' => $this->partner->id, 'how' => 'link']);
    }

    public function test_a_partner_never_earns_from_their_own_business_and_a_business_has_one_partner(): void
    {
        $profile = $this->joined();
        $own = Team::forceCreate(['user_id' => $this->partner->id, 'name' => 'My own shop', 'personal_team' => false]);
        $this->assertNull(app(PartnerProgramme::class)->link($own, $profile, 'claimed'));

        $team = $this->business();
        $this->assertNotNull(app(PartnerProgramme::class)->link($team, $profile, 'claimed'));
        $other = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $otherProfile = app(PartnerProgramme::class)->join($other);
        $this->assertNull(app(PartnerProgramme::class)->link($team, $otherProfile, 'link'));
    }

    public function test_an_owner_can_name_a_partner_only_in_the_first_30_days(): void
    {
        $profile = $this->joined();
        $team = $this->business();
        $this->actingAs($this->owner)->post(route('earn.partners.claim', $team), ['code' => strtolower($profile->code)])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('partner_businesses', ['team_id' => $team->id, 'how' => 'claimed']);

        $late = $this->business();
        $late->forceFill(['created_at' => now()->subDays(40)])->save();
        $this->actingAs($this->owner)->post(route('earn.partners.claim', $late), ['code' => $profile->code])->assertSessionHasErrors('code');
        $this->actingAs($this->partner)->post(route('earn.partners.claim', $this->business()), ['code' => $profile->code])->assertSessionHasErrors('code');
    }

    public function test_commission_is_twenty_percent_of_paid_licences_for_twelve_months_and_nothing_on_signups(): void
    {
        $profile = $this->joined();
        $team = $this->business();
        app(PartnerProgramme::class)->link($team, $profile, 'claimed');
        $this->assertSame(0, PartnerCommission::count(), 'a sign-up earns nothing');

        $this->paidLicence($team, 50000);
        $c = PartnerCommission::firstOrFail();
        $this->assertSame(10000, $c->commission_minor);
        $this->assertSame(PartnerCommission::HELD, $c->status);
        $this->assertTrue($c->hold_until->between(now()->addDays(30)->subMinute(), now()->addDays(30)->addMinute()));

        $this->travel(13)->months();
        $this->paidLicence($team, 50000, PlatformPaymentConfirmation::RENEWED);
        $this->assertSame(1, PartnerCommission::count(), 'nothing after the 12 months');
    }

    public function test_a_refund_reverses_a_held_commission(): void
    {
        $profile = $this->joined();
        $team = $this->business();
        app(PartnerProgramme::class)->link($team, $profile, 'claimed');
        $batch = $this->paidLicence($team);
        app(PartnerProgramme::class)->onLicenceEvent(PlatformPaymentConfirmation::REFUNDED, $team, $batch, 50000, (string) Str::uuid());
        $this->assertSame(PartnerCommission::REVERSED, PartnerCommission::firstOrFail()->status);
    }

    public function test_a_payout_waits_for_the_hold_then_goes_through_finance_once(): void
    {
        $profile = $this->joined();
        $team = $this->business();
        app(PartnerProgramme::class)->link($team, $profile, 'claimed');
        $this->paidLicence($team, 100000);
        $this->actingAs($this->partner)->post(route('earn.partners.payout-account'), ['name' => 'Partner', 'bank_code' => '001', 'account_number' => '9876544321'])->assertSessionHasNoErrors();

        $this->actingAs($this->partner)->post(route('earn.partners.payout'))->assertSessionHasErrors('payout');

        $this->travel(31)->days();
        $this->actingAs($this->partner)->post(route('earn.partners.payout'))->assertSessionHasNoErrors();
        $c = PartnerCommission::firstOrFail();
        $this->assertSame(PartnerCommission::PAYING, $c->status);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/payouts') && $r['amount_cents'] === 20000 && $r['recipient_id'] === 9 && $r['reason'] === 'partner_commission');

        $body = (string) json_encode(['event_id' => (string) Str::uuid(), 'type' => 'payout.succeeded', 'gig_ref' => null, 'payout_ref' => $c->payout_ref, 'amount_cents' => 20000]);
        $h = Signature::headers('s3cret', $body);
        $this->call('POST', '/api/finance/gig-escrow-events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_INFODOT_TIMESTAMP' => $h[Signature::TIMESTAMP_HEADER], 'HTTP_X_INFODOT_SIGNATURE' => $h[Signature::SIGNATURE_HEADER]], $body)
            ->assertOk()->assertJson(['outcome' => 'paid']);
        $this->assertSame(PartnerCommission::PAID, $c->fresh()->status);
    }

    public function test_the_partner_pages_are_404_while_the_feature_is_closed(): void
    {
        PlatformFeature::query()->where('key', 'partners')->update(['state' => PlatformFeature::DEVELOPMENT]);
        $this->get(route('earn.partners'))->assertNotFound();
        $this->get('/p/PABCDEFG')->assertNotFound();
    }

    public function test_charging_for_a_seminar_needs_the_level_once_sell_what_you_know_is_open(): void
    {
        $sell = app(SellWhatYouKnow::class);
        $this->assertStringContainsString('accepted by someone else', (string) $sell->whyNotCharge($this->partner));

        PlatformFeature::query()->where('key', 'sell_what_you_know')->update(['state' => PlatformFeature::DEVELOPMENT]);
        $this->assertNull($sell->whyNotCharge($this->partner), 'nothing changes while the feature is closed');

        PlatformFeature::query()->where('key', 'sell_what_you_know')->update(['state' => PlatformFeature::AVAILABLE]);
        config(['earn.sell.min_accepted_answers' => 0]);
        $this->assertNull($sell->whyNotCharge($this->partner));
    }

    public function test_the_earn_pages_never_talk_about_infodot_being_free(): void
    {
        // Owner, 2026-12-12: no price talk about InfoDot on Earn: no "taking part is free", "free to join", "join free" or cost rows.
        foreach (['earn', 'earn.challenge', 'earn.partners', 'earn.sell', 'earn.finder'] as $name) {
            foreach ([null, $this->partner] as $user) {
                $response = $user ? $this->actingAs($user)->get(route($name)) : $this->get(route($name));
                $html = (string) $response->getContent();
                foreach (['/taking part is free/i', '/free to join/i', '/join free/i', '/\bit is free\b/i', '/nothing for now/i'] as $pattern) {
                    $this->assertDoesNotMatchRegularExpression($pattern, $html, $name.($user ? ' (signed in)' : ''));
                }
            }
            auth()->logout();
        }
    }

    public function test_the_partner_page_states_the_terms_before_joining_and_the_money_after(): void
    {
        config(['earn.partners.commission_percent' => 20, 'earn.partners.months' => 12, 'earn.partners.hold_days' => 30]);

        // Signed out: the terms as facts, the six rules, and a way in.
        $html = $this->get(route('earn.partners'))->assertOk()
            ->assertSee('Get businesses in your area online and earn 20% of their licence payments')
            ->assertSee('<b>20</b>% of each licence payment', false)->assertSee('<b>12</b> months', false)->assertSee('<b>30</b> days', false)
            ->assertDontSee('Free to join')->assertSee('Never take money from a business')->assertSee('declaring what you earn to SARS')
            ->assertSee('Sign in to join')->assertSee('Create an account')->assertDontSee('Your partner link')
            ->getContent();
        $this->assertSame(6, substr_count($html, 'class="ix-leg__no"'));

        // Signed in, not yet a partner: the two boxes to tick.
        $this->actingAs($this->partner)->get(route('earn.partners'))->assertOk()->assertSee('I am 18 or over')->assertSee('Become a partner')->assertDontSee('Sign in to join');

        // A partner: the money as facts, the link with its copy button, and the rules still on the page.
        $profile = $this->joined();
        $this->actingAs($this->partner)->get(route('earn.partners'))->assertOk()
            ->assertSee('You are a Dot partner')->assertSee('Held for 30 days')->assertSee('Ready to pay')->assertSee('Businesses set up')
            ->assertSee('data-copy-from="partner-link"', false)->assertSee($profile->code)
            ->assertSee('Nothing yet. A line appears here each time a business you set up pays for a licence.')
            ->assertSee('Only paid licences count')->assertDontSee('I am 18 or over');

        $script = (string) file_get_contents(resource_path('js/copy-link.js'));
        $this->assertStringNotContainsString('fetch(', $script, 'copying the link sends nothing');
        $this->assertStringContainsString("import('./copy-link')", (string) file_get_contents(resource_path('js/app.js')));
    }

    public function test_the_sell_page_is_about_selling_a_service_and_promises_no_income(): void
    {
        // Owner, 2026-12-11: Sell what you know became Sell what you do as a service: no seminar and no level to charge.
        $html = $this->actingAs($this->partner)->get(route('earn.sell'))->assertOk()
            ->assertSee('Sell what you do as a service')->assertSee('Nothing here promises income')
            ->assertDontSee('free for now')
            ->getContent();
        $this->assertStringNotContainsStringIgnoringCase('seminar', strip_tags($html));
        $this->assertStringNotContainsString('Reach the level to charge', $html);
        $this->get('/earn/sell-what-you-know')->assertRedirect('/earn/sell-a-service');
    }

    public function test_the_sell_page_counts_the_steps_and_points_at_the_next_one(): void
    {
        // Signed out: the path, and a way in.
        $html = $this->get(route('earn.sell'))->assertOk()
            ->assertSee('Sign in to see your progress')->assertSee('Create your account')
            ->assertDontSee('Your next step')
            ->getContent();
        $this->assertSame(5, substr_count($html, 'class="ix-leg__no"'));

        // Signed in with no business: step 1 is next, and the steps that need a business say so.
        $person = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $html = $this->actingAs($person)->get(route('earn.sell'))->assertOk()
            ->assertSee('Start at step 1')->assertSee('href="'.route('teams.create').'"', false)->assertSee('Add your business first.')
            ->getContent();
        $this->assertSame(1, substr_count($html, 'is-today'));

        // With a business that lists a service and is public: steps 1, 2 and 4 are done, and booking is next.
        $team = Team::factory()->create(['user_id' => $person->id, 'personal_team' => false, 'name' => 'Thandi Plumbing']);
        $person->forceFill(['current_team_id' => $team->id])->save();
        $team->services()->create(['name' => 'Geyser repairs', 'kind' => 'service', 'description' => 'Same-day call-outs.']);
        $team->profileOrNew()->forceFill(['visibility' => TeamProfile::PUBLIC])->save();

        $html = $this->actingAs($person->fresh())->get(route('earn.sell'))->assertOk()
            ->assertSee('Carry on at step 3')->assertSee('href="'.route('business.booking.settings', $team).'"', false)
            ->assertSee('Thandi Plumbing')->assertSee('href="'.route('business.show', $team).'"', false)
            ->getContent();
        $this->assertSame(3, substr_count($html, 'is-done'));
    }

    public function test_every_pack_is_drafted_in_review_in_tests_and_none_promises_income(): void
    {
        // Ten from the first two batches and nine from the third (the migrations load them as drafts; only the live site publishes them).
        $this->assertSame(19, BusinessPack::count());
        $this->assertSame(19, BusinessPack::where('status', 'in_review')->count());
        foreach (BusinessPack::all() as $pack) {
            $this->assertStringContainsString('SARS', $pack->legal_tax, $pack->slug);
            $this->assertStringNotContainsString('guarantee', strtolower($pack->offer.$pack->price_note.$pack->first_1000), $pack->slug);
        }
    }
}
