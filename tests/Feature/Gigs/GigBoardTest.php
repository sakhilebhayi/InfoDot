<?php

namespace Tests\Feature\Gigs;

use App\Actions\Jetstream\DeleteUser;
use App\Models\BusinessVerification;
use App\Models\EarnerProfile;
use App\Models\Gig;
use App\Models\GigApplication;
use App\Models\PlatformFeature;
use App\Models\Team;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Knowledge\InAppNotices;
use App\Services\Privacy\GigDataExporter;
use App\Support\Knowledge\Signature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\SellsInLiveMode;
use Tests\TestCase;

/** R-76 P1: the gig board, from posting to payout, with the money held by Dot.Finance throughout. */
class GigBoardTest extends TestCase
{
    use RefreshDatabase;
    use SellsInLiveMode;

    private const SECRET = 'gig-escrow-test-secret';

    private Team $acme;

    private User $owner;

    private User $earner;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->goLive();
        Mail::fake();
        config(['gigs.payments.enabled' => true, 'gigs.payments.url' => 'https://finance.test', 'gigs.payments.secret' => self::SECRET]);
        $this->fakeFinance();
        $this->open();

        $this->owner = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $this->acme = Team::forceCreate(['user_id' => $this->owner->id, 'name' => 'Acme Salon', 'personal_team' => false]);
        $this->owner->switchTeam($this->acme);
        $this->verify($this->acme);

        $this->earner = User::factory()->withPersonalTeam()->create(['email_verified_at' => now(), 'name' => 'Thandi Earner']);
        $this->other = User::factory()->withPersonalTeam()->create(['email_verified_at' => now(), 'name' => 'Sipho Other']);
    }

    // ---------------------------------------------------------------------------------------------------------------------------------- setup

    private function open(string $state = PlatformFeature::AVAILABLE): void
    {
        PlatformFeature::query()->updateOrInsert(['platform_key' => 'infodot', 'key' => 'gigs'], ['name' => 'Gig board', 'kind' => 'free', 'state' => $state]);
    }

    private function verify(Team $team): void
    {
        BusinessVerification::forceCreate([
            'team_id' => $team->id, 'status' => BusinessVerification::VERIFIED, 'category' => 'registered_company', 'registered_name' => $team->name,
            'registration_country' => 'South Africa', 'applicant_role' => 'Owner', 'declared_at' => now(), 'verified_at' => now(), 'expires_at' => now()->addYear(),
        ]);
    }

    private function fakeFinance(): void
    {
        Http::fake([
            'finance.test/api/gig-escrow/banks' => Http::response(['banks' => [['name' => 'Test Bank', 'code' => '001']]]),
            'finance.test/api/gig-escrow/recipients' => Http::response(['recipient_id' => 77, 'last4' => '6789', 'bank_code' => '001']),
            'finance.test/api/gig-escrow/charges' => Http::response(['reference' => 'ref-1', 'authorization_url' => 'https://checkout.paystack.com/abc', 'status' => 'pending']),
            'finance.test/api/gig-escrow/charges/*' => Http::response(['status' => 'ok']),
        ]);
    }

    private function earnerReady(User $user, bool $payout = true): void
    {
        EarnerProfile::forceCreate(['user_id' => $user->id, 'adult_confirmed_at' => now(), 'terms_version' => config('gigs.terms_version'), 'terms_accepted_at' => now()]
            + ($payout ? ['payout_recipient_id' => 77, 'payout_last4' => '6789', 'payout_bank_code' => '001', 'payout_saved_at' => now()] : []));
    }

    private function postGig(int $price = 500): Gig
    {
        $this->actingAs($this->owner)->post(route('gigs.store', $this->acme), [
            'title' => 'Design a price list', 'brief' => 'One A4 price list for the salon, in our colours, as a PDF and a PNG for WhatsApp.',
            'category' => 'design', 'price' => $price, 'due_on' => now()->addDays(5)->toDateString(),
        ])->assertRedirect();

        return Gig::latest('id')->firstOrFail();
    }

    /** A gig with the earner chosen and the payment held. */
    private function heldGig(): Gig
    {
        $gig = $this->postGig();
        $this->earnerReady($this->earner);
        $this->actingAs($this->earner)->post(route('gigs.apply', $gig), ['pitch' => 'I design menus and price lists for local shops every week.'])->assertRedirect();
        $application = GigApplication::where('gig_id', $gig->id)->firstOrFail();
        $this->actingAs($this->owner)->post(route('gigs.choose', [$gig, $application->id]))->assertRedirect('https://checkout.paystack.com/abc');
        $this->event('charge.paid', $gig->fresh(), $gig->fresh()->totalCents())->assertOk();

        return $gig->fresh();
    }

    private function event(string $type, Gig $gig, int $amount, ?string $key = null, ?string $eventId = null): TestResponse
    {
        $body = (string) json_encode(['event_id' => $eventId ?? (string) Str::uuid(), 'type' => $type, 'gig_ref' => $gig->uuid, 'amount_cents' => $amount, 'key' => $key, 'occurred_at' => now()->toIso8601String()]);

        return $this->call('POST', '/api/finance/gig-escrow-events', [], [], [], $this->signedServer($body), $body);
    }

    /** @return array<string, string> */
    private function signedServer(string $body, string $secret = self::SECRET): array
    {
        $headers = Signature::headers($secret, $body);

        return ['CONTENT_TYPE' => 'application/json', 'HTTP_X_INFODOT_TIMESTAMP' => $headers[Signature::TIMESTAMP_HEADER], 'HTTP_X_INFODOT_SIGNATURE' => $headers[Signature::SIGNATURE_HEADER]];
    }

    private function moderator(): User
    {
        $m = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $m->forceFill(['is_moderator' => true, 'two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();

        return $m;
    }

    // ---------------------------------------------------------------------------------------------------------------------------- the board

    public function test_the_board_does_not_exist_until_the_feature_is_open(): void
    {
        $this->open(PlatformFeature::DEVELOPMENT);
        $this->get(route('gigs.index'))->assertNotFound();
        $this->actingAs($this->owner)->get(route('gigs.create', $this->acme))->assertNotFound();
    }

    public function test_the_board_counts_the_open_gigs_and_has_a_door_for_each_kind_of_work(): void
    {
        $this->app['auth']->forgetGuards();
        $this->get(route('gigs.index'))->assertOk()->assertSee('Small paid tasks from verified businesses')->assertSee('No open gigs right now.')->assertSee('<b>0</b> gigs', false);

        $gig = $this->postGig(750);
        $this->app['auth']->forgetGuards();

        $html = $this->get(route('gigs.index'))->assertOk()
            ->assertSee('1 paid gig open right now')->assertSee('What kind of work?')
            ->assertSee('href="'.route('gigs.index', ['category' => 'design']).'"', false)
            ->assertSee('class="ix-platecard ix-platecard--gig"', false)->assertSee('Pays <b>R750</b>', false)
            ->assertSee('See the gig')->assertSee('Sign in to apply')->assertSee(route('gigs.show', $gig), false)
            ->getContent();
        $this->assertSame(1 + count(config('gigs.categories')), substr_count($html, 'class="ix-have__door"'));
        $this->assertSame(2, substr_count($html, '<b>1</b> gig<'), 'one in all kinds and one in design');

        // A kind with nothing in it says so and offers the whole list; the headline still counts every open gig.
        $this->get(route('gigs.index', ['category' => 'research']))->assertOk()->assertSee('1 paid gig open right now')
            ->assertSee('No open gigs of this kind right now.')->assertSee('Show all 1')->assertDontSee('Design a price list');
    }

    public function test_a_gig_page_opens_with_its_facts_a_way_to_apply_and_where_the_money_is(): void
    {
        $gig = $this->postGig(750);
        $this->app['auth']->forgetGuards();

        // Signed out: the facts, one button to sign in and the six steps the money takes, one of them done.
        $this->get(route('gigs.show', $gig))->assertOk()
            ->assertSee('All open gigs')->assertSee('Posted by <b>Acme Salon</b>, a verified business.', false)
            ->assertSee('class="ix-packfacts"', false)->assertSee('<b>R750</b> in full', false)->assertSee('Held until the work is accepted')
            ->assertSee($gig->due_on->format('j M Y'))
            ->assertSee('id="apply"', false)->assertSee('id="track"', false)->assertSee('href="#track"', false)
            ->assertSee('Where the money is')->assertSee('<b>1</b> of 6 steps done', false)
            ->assertSee('Sign in to apply')->assertDontSee('href="#apply"', false);

        // An earner who is set up is sent down to the form; one who is not is told what is missing.
        $this->actingAs($this->other)->get(route('gigs.show', $gig))->assertOk()->assertSee('href="#apply"', false)->assertSee('See what you need to apply')->assertSee('Get set up to earn');
        $this->earnerReady($this->earner);
        $this->actingAs($this->earner)->get(route('gigs.show', $gig))->assertOk()->assertSee('Apply for this gig')->assertSee('Send application');

        // The business that posted it has nothing to apply for.
        $this->actingAs($this->owner)->get(route('gigs.show', $gig))->assertOk()->assertDontSee('href="#apply"', false)->assertDontSee('id="apply"', false)->assertSee('href="#track"', false);
    }

    public function test_the_track_ticks_each_step_the_money_has_taken(): void
    {
        $gig = $this->heldGig();

        $html = $this->actingAs($this->earner)->get(route('gigs.show', $gig))->assertOk()->assertSee('<b>3</b> of 6 steps done', false)->getContent();
        $this->assertSame(3, substr_count($html, 'class="ix-leg is-done"'));
        $this->assertSame(3, substr_count($html, '(done)'));
    }

    public function test_anyone_can_browse_open_gigs_signed_out_and_no_income_is_promised(): void
    {
        $gig = $this->postGig(750);
        $this->app['auth']->forgetGuards();

        $this->get(route('gigs.index'))->assertOk()->assertSee('Design a price list')->assertSee('R750')->assertSee('Nothing here promises income');
        $this->get(route('gigs.show', $gig))->assertOk()->assertSee('Sign in to apply');
    }

    public function test_only_a_verified_business_may_post_and_the_fee_is_ten_percent_on_top(): void
    {
        $unverified = Team::forceCreate(['user_id' => $this->owner->id, 'name' => 'New Shop', 'personal_team' => false]);
        $this->actingAs($this->owner)->get(route('gigs.create', $unverified))->assertOk()->assertSee('Only verified businesses');
        $this->actingAs($this->owner)->post(route('gigs.store', $unverified), ['title' => 'Something here', 'brief' => str_repeat('x', 40), 'category' => 'design', 'price' => 100, 'due_on' => now()->addDays(2)->toDateString()])
            ->assertSessionHasErrors('gig');

        $gig = $this->postGig(500);
        $this->assertSame(50000, $gig->price_cents);
        $this->assertSame(5000, $gig->fee_cents);
        $this->assertSame(Gig::OPEN, $gig->status);
    }

    public function test_a_member_without_rights_cannot_post_for_the_business(): void
    {
        $this->acme->users()->attach($this->other, ['role' => 'editor']);
        $this->actingAs($this->other)->post(route('gigs.store', $this->acme), ['title' => 'Something here', 'brief' => str_repeat('x', 40), 'category' => 'design', 'price' => 100, 'due_on' => now()->addDays(2)->toDateString()])
            ->assertSessionHasErrors('gig');
        $this->assertSame(0, Gig::count());
    }

    // ------------------------------------------------------------------------------------------------------------------------------ earners

    public function test_an_earner_must_confirm_they_are_18_or_over_and_accept_the_terms(): void
    {
        $gig = $this->postGig();
        $this->actingAs($this->earner)->post(route('gigs.apply', $gig), ['pitch' => 'I can do this well and quickly for you.'])->assertSessionHasErrors('gig');

        $this->actingAs($this->earner)->post(route('gigs.earner.store'), ['terms' => '1'])->assertSessionHasErrors('adult');
        $this->actingAs($this->earner)->post(route('gigs.earner.store'), ['adult' => '1', 'terms' => '1'])->assertRedirect();
        $this->assertNotNull(EarnerProfile::where('user_id', $this->earner->id)->value('adult_confirmed_at'));

        $this->actingAs($this->earner)->post(route('gigs.apply', $gig), ['pitch' => 'I can do this well and quickly for you.'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('gig_applications', ['gig_id' => $gig->id, 'user_id' => $this->earner->id, 'status' => 'pending']);
        $this->assertDatabaseHas('user_notices', ['user_id' => $this->owner->id, 'kind' => UserNotice::GIG_APPLICATION]);
        $this->actingAs($this->owner)->get(route('gigs.show', $gig))->assertOk()->assertSee('Choose and pay')->assertSee($this->earner->name);
    }

    public function test_nobody_applies_twice_or_to_their_own_business(): void
    {
        $gig = $this->postGig();
        $this->earnerReady($this->earner);
        $this->earnerReady($this->owner);
        $this->actingAs($this->earner)->post(route('gigs.apply', $gig), ['pitch' => 'I can do this well and quickly for you.'])->assertSessionHasNoErrors();
        $this->actingAs($this->earner)->post(route('gigs.apply', $gig), ['pitch' => 'Applying again with the same pitch here.'])->assertSessionHasErrors('gig');
        $this->actingAs($this->owner)->post(route('gigs.apply', $gig), ['pitch' => 'Applying to my own gig for myself here.'])->assertSessionHasErrors('gig');
    }

    public function test_saving_a_payout_account_keeps_only_the_last_four_digits(): void
    {
        $this->earnerReady($this->earner, payout: false);
        $this->actingAs($this->earner)->post(route('gigs.payout.store'), ['name' => 'Thandi', 'bank_code' => '001', 'account_number' => '1234566789'])->assertRedirect(route('gigs.mine'));

        $profile = EarnerProfile::where('user_id', $this->earner->id)->firstOrFail();
        $this->assertSame('6789', $profile->payout_last4);
        $this->assertSame(77, (int) $profile->payout_recipient_id);
        $this->assertStringNotContainsString('1234566789', (string) json_encode($profile->toArray()));
    }

    // ------------------------------------------------------------------------------------------------------------------------ choose and pay

    public function test_choosing_without_payments_connected_changes_nothing(): void
    {
        config(['gigs.payments.enabled' => false]);
        $gig = $this->postGig();
        $this->earnerReady($this->earner);
        $this->actingAs($this->earner)->post(route('gigs.apply', $gig), ['pitch' => 'I design menus and price lists for local shops.']);
        $application = GigApplication::firstOrFail();

        $this->actingAs($this->owner)->post(route('gigs.choose', [$gig, $application->id]))->assertRedirect(route('gigs.show', $gig))->assertSessionHasErrors('gig');
        $this->assertSame(Gig::OPEN, $gig->fresh()->status);
    }

    public function test_choosing_starts_a_held_payment_of_price_plus_fee(): void
    {
        $gig = $this->postGig(500);
        $this->earnerReady($this->earner);
        $this->actingAs($this->earner)->post(route('gigs.apply', $gig), ['pitch' => 'I design menus and price lists for local shops.']);
        $application = GigApplication::firstOrFail();

        $this->actingAs($this->owner)->post(route('gigs.choose', [$gig, $application->id]))->assertRedirect('https://checkout.paystack.com/abc');

        $this->assertSame(Gig::AWAITING_PAYMENT, $gig->fresh()->status);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/api/gig-escrow/charges') && $r['total_cents'] === 55000 && $r['price_cents'] === 50000
            && $r['fee_cents'] === 5000 && $r['gig_ref'] === $gig->uuid && $r->hasHeader(Signature::SIGNATURE_HEADER));
    }

    public function test_only_the_owner_can_choose_someone_or_pay_for_a_gig(): void
    {
        $gig = $this->postGig(500);
        $this->earnerReady($this->earner);
        $this->actingAs($this->earner)->post(route('gigs.apply', $gig), ['pitch' => 'I design menus and price lists for local shops.']);
        $application = GigApplication::firstOrFail();

        foreach (['admin', 'manager'] as $role) {
            $boss = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
            $this->acme->users()->attach($boss, ['role' => $role]);
            $this->actingAs($boss)->post(route('gigs.choose', [$gig, $application->id]))->assertSessionHasErrors('gig');
            $this->assertSame(Gig::OPEN, $gig->fresh()->status);
        }

        $this->actingAs($this->owner)->post(route('gigs.choose', [$gig, $application->id]))->assertRedirect('https://checkout.paystack.com/abc');

        $admin = $this->acme->users()->wherePivot('role', 'admin')->first();
        $this->actingAs($admin)->post(route('gigs.pay', $gig))->assertSessionHasErrors('gig');
    }

    public function test_a_payment_event_must_be_signed_and_the_amount_must_match(): void
    {
        $gig = $this->postGig();
        $this->earnerReady($this->earner);
        $this->actingAs($this->earner)->post(route('gigs.apply', $gig), ['pitch' => 'I design menus and price lists for local shops.']);
        $this->actingAs($this->owner)->post(route('gigs.choose', [$gig, GigApplication::firstOrFail()->id]));

        $body = (string) json_encode(['event_id' => (string) Str::uuid(), 'type' => 'charge.paid', 'gig_ref' => $gig->uuid, 'amount_cents' => 55000]);
        $this->call('POST', '/api/finance/gig-escrow-events', [], [], [], $this->signedServer($body, 'wrong'), $body)->assertUnauthorized();

        $this->event('charge.paid', $gig, 100)->assertOk()->assertJson(['outcome' => 'amount_mismatch']);
        $this->assertSame(Gig::AWAITING_PAYMENT, $gig->fresh()->status);

        $id = (string) Str::uuid();
        $this->event('charge.paid', $gig, 55000, null, $id)->assertOk()->assertJson(['outcome' => 'held']);
        $this->event('charge.paid', $gig, 55000, null, $id)->assertOk()->assertJson(['outcome' => 'duplicate']);
        $this->assertSame(Gig::IN_PROGRESS, $gig->fresh()->status);
        $this->assertDatabaseHas('user_notices', ['user_id' => $this->earner->id, 'kind' => UserNotice::GIG_PAID]);
    }

    public function test_other_applicants_are_declined_once_the_payment_is_held(): void
    {
        $gig = $this->postGig();
        $this->earnerReady($this->other);
        $this->actingAs($this->other)->post(route('gigs.apply', $gig), ['pitch' => 'I also design price lists for local shops.']);
        $gig = $this->heldGigFrom($gig);

        $this->assertSame(GigApplication::DECLINED, GigApplication::where('user_id', $this->other->id)->value('status'));
        $this->assertSame(Gig::IN_PROGRESS, $gig->status);
    }

    private function heldGigFrom(Gig $gig): Gig
    {
        $this->earnerReady($this->earner);
        $this->actingAs($this->earner)->post(route('gigs.apply', $gig), ['pitch' => 'I design menus and price lists for local shops every week.']);
        $application = GigApplication::where('gig_id', $gig->id)->where('user_id', $this->earner->id)->firstOrFail();
        $this->actingAs($this->owner)->post(route('gigs.choose', [$gig, $application->id]));
        $this->event('charge.paid', $gig->fresh(), $gig->fresh()->totalCents());

        return $gig->fresh();
    }

    // ------------------------------------------------------------------------------------------------------------------------- deliver, pay

    public function test_accepting_the_work_pays_the_earner_the_whole_price(): void
    {
        $gig = $this->heldGig();
        $this->actingAs($this->earner)->post(route('gigs.deliver', $gig), ['note' => 'The price list is in the folder, PDF and PNG.', 'link' => 'https://drive.example.com/x'])->assertSessionHasNoErrors();
        $gig->refresh();
        $this->assertSame(Gig::DELIVERED, $gig->status);
        $this->assertTrue($gig->auto_release_at->between(now()->addDays(7)->subMinute(), now()->addDays(7)->addMinute()));

        $this->actingAs($this->owner)->post(route('gigs.accept', $gig))->assertSessionHasNoErrors();
        $gig->refresh();
        $this->assertSame(Gig::COMPLETED, $gig->status);
        $this->assertSame('accepted', $gig->completed_how);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/release') && $r['amount_cents'] === 50000 && $r['recipient_id'] === 77 && $r['release_key'] === $gig->release_key);
        $this->assertNotNull($gig->release_sent_at);

        $this->event('release.succeeded', $gig, 50000, $gig->release_key)->assertJson(['outcome' => 'released']);
        $this->assertNotNull($gig->fresh()->released_at);
        $this->assertDatabaseHas('user_notices', ['user_id' => $this->earner->id, 'kind' => UserNotice::GIG_PAID_OUT]);
    }

    public function test_work_cannot_be_handed_in_without_a_payout_account(): void
    {
        $gig = $this->heldGig();
        EarnerProfile::where('user_id', $this->earner->id)->update(['payout_recipient_id' => null]);
        $this->actingAs($this->earner)->post(route('gigs.deliver', $gig), ['note' => 'Here is the finished price list.'])->assertSessionHasErrors('gig');
        $this->assertSame(Gig::IN_PROGRESS, $gig->fresh()->status);
    }

    public function test_an_unanswered_delivery_pays_out_after_seven_days_without_cron(): void
    {
        $gig = $this->heldGig();
        $this->actingAs($this->earner)->post(route('gigs.deliver', $gig), ['note' => 'Here is the finished price list.']);

        $this->travel(6)->days();
        $this->actingAs($this->earner)->get(route('gigs.show', $gig))->assertOk();
        $this->assertSame(Gig::DELIVERED, $gig->fresh()->status);

        $this->travel(2)->days();
        $this->actingAs($this->earner)->get(route('gigs.show', $gig))->assertOk();
        $this->assertSame('automatic', $gig->fresh()->completed_how);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/release') && $r['amount_cents'] === 50000);
    }

    public function test_the_release_command_pays_out_due_gigs(): void
    {
        $gig = $this->heldGig();
        $this->actingAs($this->earner)->post(route('gigs.deliver', $gig), ['note' => 'Here is the finished price list.']);
        $this->travel(8)->days();

        $this->artisan('gigs:release-due')->assertSuccessful();
        $this->assertSame(Gig::COMPLETED, $gig->fresh()->status);
    }

    public function test_changes_can_be_asked_for_twice_then_no_more(): void
    {
        $gig = $this->heldGig();

        foreach ([1, 2] as $round) {
            $this->actingAs($this->earner)->post(route('gigs.deliver', $gig), ['note' => "Version $round of the price list."]);
            $this->actingAs($this->owner)->post(route('gigs.changes', $gig), ['note' => 'Please use our green, not blue.'])->assertSessionHasNoErrors();
            $this->assertSame(Gig::IN_PROGRESS, $gig->fresh()->status);
            $this->assertNull($gig->fresh()->auto_release_at);
        }

        $this->actingAs($this->earner)->post(route('gigs.deliver', $gig), ['note' => 'Version 3 of the price list.']);
        $this->actingAs($this->owner)->post(route('gigs.changes', $gig), ['note' => 'One more change, please.'])->assertSessionHasErrors('gig');
    }

    public function test_a_payout_that_failed_is_retried_when_the_earner_saves_a_new_account(): void
    {
        $gig = $this->heldGig();
        $this->actingAs($this->earner)->post(route('gigs.deliver', $gig), ['note' => 'Here is the finished price list.']);
        $this->actingAs($this->owner)->post(route('gigs.accept', $gig));
        $old = $gig->fresh()->release_key;

        $this->event('release.failed', $gig->fresh(), 50000, $old)->assertJson(['outcome' => 'release_failed']);
        $this->assertDatabaseHas('user_notices', ['user_id' => $this->earner->id, 'kind' => UserNotice::GIG_PAYOUT_FAILED]);

        $this->actingAs($this->earner)->post(route('gigs.payout.store'), ['name' => 'Thandi', 'bank_code' => '001', 'account_number' => '9999996789']);
        $fresh = $gig->fresh();
        $this->assertNotSame($old, $fresh->release_key);
        $this->assertNull($fresh->release_failed_at);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/release') && $r['release_key'] === $fresh->release_key);
    }

    // -------------------------------------------------------------------------------------------------------------- cancelling and disputes

    public function test_the_earner_stepping_away_refunds_the_business_in_full(): void
    {
        $gig = $this->heldGig();
        $this->actingAs($this->earner)->post(route('gigs.step-away', $gig))->assertSessionHasNoErrors();

        $gig->refresh();
        $this->assertSame(Gig::CANCELLED, $gig->status);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/refund') && $r['amount_cents'] === 55000);
    }

    public function test_a_business_cannot_cancel_once_the_money_is_held(): void
    {
        $gig = $this->heldGig();
        $this->actingAs($this->owner)->post(route('gigs.cancel', $gig))->assertSessionHasErrors('gig');
        $this->assertSame(Gig::IN_PROGRESS, $gig->fresh()->status);
    }

    public function test_a_payment_after_cancelling_goes_straight_back(): void
    {
        $gig = $this->postGig();
        $this->earnerReady($this->earner);
        $this->actingAs($this->earner)->post(route('gigs.apply', $gig), ['pitch' => 'I design menus and price lists for local shops.']);
        $this->actingAs($this->owner)->post(route('gigs.choose', [$gig, GigApplication::firstOrFail()->id]));
        $this->actingAs($this->owner)->post(route('gigs.cancel', $gig))->assertSessionHasNoErrors();
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/cancel'));

        $this->event('charge.paid', $gig->fresh(), 55000)->assertJson(['outcome' => 'refunded_late_payment']);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/refund') && $r['amount_cents'] === 55000);
    }

    public function test_a_moderator_on_neither_side_splits_a_disputed_payment(): void
    {
        $gig = $this->heldGig();
        $this->actingAs($this->earner)->post(route('gigs.deliver', $gig), ['note' => 'Here is the finished price list.']);
        $this->actingAs($this->owner)->post(route('gigs.dispute', $gig), ['reason' => 'Half the prices are wrong and the logo is missing entirely.'])->assertSessionHasNoErrors();
        $this->assertSame(Gig::DISPUTED, $gig->fresh()->status);
        $this->actingAs($this->earner)->post(route('gigs.dispute.reply', $gig), ['reply' => 'The prices are the ones I was sent.'])->assertSessionHasNoErrors();

        $insider = $this->moderator();
        $this->acme->users()->attach($insider, ['role' => 'editor']);
        $this->actingAs($insider)->post(route('moderation.gigs.decide', $gig), ['earner_share' => 250, 'note' => 'Half of the work was usable.'])->assertSessionHasErrors('gig');

        $moderator = $this->moderator();
        $this->actingAs($moderator)->get(route('moderation.gigs'))->assertOk()->assertSee('Design a price list');
        // More than the gig price is refused on the form, before the board is asked.
        $this->actingAs($moderator)->post(route('moderation.gigs.decide', $gig), ['earner_share' => $gig->price_cents / 100 + 1, 'note' => 'Half of the work was usable.'])->assertSessionHasErrors('earner_share');
        $this->assertStringContainsString('at most the gig price', session('errors')->first('earner_share'));
        $this->actingAs($moderator)->post(route('moderation.gigs.decide', $gig), ['earner_share' => 250, 'note' => 'Half of the work was usable.'])->assertSessionHasNoErrors();

        $gig->refresh();
        $this->assertSame(Gig::COMPLETED, $gig->status);
        $this->assertSame(25000, $gig->release_cents);
        $this->assertSame(25000, $gig->refund_cents);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/release') && $r['amount_cents'] === 25000);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/refund') && $r['amount_cents'] === 25000);
    }

    public function test_the_moderation_queue_is_only_for_moderators(): void
    {
        $this->actingAs($this->owner)->get(route('moderation.gigs'))->assertNotFound();
    }

    // ---------------------------------------------------------------------------------------------------------------------- trust and privacy

    public function test_a_blocked_earner_no_longer_sees_or_applies_to_the_business_gigs(): void
    {
        $gig = $this->postGig();
        $this->earnerReady($this->earner);
        $this->actingAs($this->earner)->get(route('gigs.index'))->assertSee('Design a price list');
        $this->actingAs($this->earner)->post(route('gigs.apply', $gig), ['pitch' => 'I design menus and price lists for local shops.']);
        $this->actingAs($this->owner)->post(route('gigs.block', $gig), ['user' => $this->earner->id])->assertSessionHasNoErrors();

        $this->assertSame(GigApplication::DECLINED, GigApplication::value('status'));
        $this->actingAs($this->earner)->get(route('gigs.index'))->assertDontSee('Design a price list');
        $this->actingAs($this->earner)->get(route('gigs.show', $gig))->assertNotFound();
    }

    public function test_a_report_reaches_the_moderators(): void
    {
        $gig = $this->postGig();
        $moderator = $this->moderator();
        $this->actingAs($this->other)->post(route('gigs.report', $gig), ['about' => 'gig', 'reason' => 'They asked me to pay R200 to start.'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('gig_reports', ['gig_id' => $gig->id, 'about' => 'gig']);
        $this->assertDatabaseHas('user_notices', ['user_id' => $moderator->id, 'kind' => UserNotice::GIG_QUEUE]);
    }

    public function test_a_gig_in_progress_is_hidden_from_everyone_but_its_two_sides(): void
    {
        $gig = $this->heldGig();
        $this->actingAs($this->other)->get(route('gigs.show', $gig))->assertNotFound();
        $this->actingAs($this->earner)->get(route('gigs.show', $gig))->assertOk()->assertSee('Where the money is');
        $this->actingAs($this->owner)->get(route('gigs.show', $gig))->assertOk()->assertSee('is working on it')->assertDontSee('Get set up to earn');
    }

    public function test_an_account_with_held_gig_money_cannot_be_deleted_and_the_export_holds_no_bank_number(): void
    {
        $gig = $this->heldGig();

        try {
            app(DeleteUser::class)->delete($this->earner->fresh());
            $this->fail('Deletion should be refused while money is held.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('still hold a payment', (string) collect($e->errors())->flatten()->first());
        }

        $export = app(GigDataExporter::class)->export($this->earner);
        $this->assertSame('6789', $export['earner']['payout_account_ends_in']);
        $this->assertCount(1, $export['gigs_done']);
        $this->actingAs($this->earner)->get(route('gigs.export'))->assertOk();

        $this->actingAs($this->earner)->post(route('gigs.step-away', $gig));
        app(DeleteUser::class)->delete($this->earner->fresh());
        $this->assertDatabaseMissing('earner_profiles', ['user_id' => $this->earner->id]);
        $this->assertNull($gig->fresh()->earner_user_id);
    }

    public function test_gig_notices_have_their_own_category_and_words(): void
    {
        $gig = $this->postGig();
        $this->earnerReady($this->earner);
        $this->actingAs($this->earner)->post(route('gigs.apply', $gig), ['pitch' => 'I design menus and price lists for local shops.']);

        $notice = UserNotice::where('user_id', $this->owner->id)->where('kind', UserNotice::GIG_APPLICATION)->firstOrFail();
        $this->assertSame('gigs', UserNotice::categoryOf($notice->kind));
        $described = app(InAppNotices::class)->describe($notice);
        $this->assertStringContainsString('Design a price list', $described['text']);
        $this->assertSame(route('gigs.show', $gig), $described['url']);
    }
}
