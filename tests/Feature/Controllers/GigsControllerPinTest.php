<?php

namespace Tests\Feature\Controllers;

use App\Models\BusinessVerification;
use App\Models\EarnerProfile;
use App\Models\Gig;
use App\Models\GigApplication;
use App\Models\GigBlock;
use App\Models\GigRating;
use App\Models\GigReport;
use App\Models\PlatformFeature;
use App\Models\Team;
use App\Models\User;
use App\Services\Gigs\GigBoard;
use App\Services\Gigs\GigDisputes;
use App\Services\Gigs\GigMoney;
use App\Services\Gigs\GigNotifier;
use App\Services\Gigs\GigPayments;
use App\Services\Gigs\GigRefused;
use App\Services\Gigs\GigRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\SellsInLiveMode;
use Tests\TestCase;

/**
 * Refactoring Phase 5b: pins Gigs\GigsController on the paths the gig board suites do not reach: the closed-board 404s,
 * the earner and payout screens, every custom validation message, each step's flash line, the refusals that come back
 * as a `gig` error on the gig page, and the two outcomes of blocking.
 */
class GigsControllerPinTest extends TestCase
{
    use RefreshDatabase;
    use SellsInLiveMode;

    private Team $acme;

    private User $owner;

    private User $earner;

    private User $stranger;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
        $this->goLive();
        $this->board(PlatformFeature::AVAILABLE);

        $this->owner = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $this->acme = Team::forceCreate(['user_id' => $this->owner->id, 'name' => 'Acme Salon', 'personal_team' => false]);
        $this->owner->switchTeam($this->acme);
        BusinessVerification::forceCreate([
            'team_id' => $this->acme->id, 'status' => BusinessVerification::VERIFIED, 'category' => 'registered_company', 'registered_name' => 'Acme Salon',
            'registration_country' => 'South Africa', 'applicant_role' => 'Owner', 'declared_at' => now(), 'verified_at' => now(), 'expires_at' => now()->addYear(),
        ]);

        $this->earner = User::factory()->withPersonalTeam()->create(['email_verified_at' => now(), 'name' => 'Thandi Earner']);
        $this->stranger = User::factory()->withPersonalTeam()->create(['email_verified_at' => now(), 'name' => 'Sipho Stranger']);
    }

    private function board(string $state): void
    {
        PlatformFeature::query()->updateOrInsert(['platform_key' => 'infodot', 'key' => 'gigs'], ['name' => 'Gig board', 'kind' => 'free', 'state' => $state]);
    }

    private function earnerReady(User $user, bool $payout = true): void
    {
        EarnerProfile::forceCreate(['user_id' => $user->id, 'adult_confirmed_at' => now(), 'terms_version' => config('gigs.terms_version'), 'terms_accepted_at' => now()]
            + ($payout ? ['payout_recipient_id' => 77, 'payout_last4' => '6789', 'payout_bank_code' => '001', 'payout_saved_at' => now()] : []));
    }

    /** @return array<string, mixed> */
    private function gigFields(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Design a price list', 'brief' => 'One A4 price list for the salon, in our colours, as a PDF and a PNG for WhatsApp.',
            'category' => 'design', 'price' => 500, 'due_on' => now()->addDays(5)->toDateString(),
        ], $overrides);
    }

    private function postGig(): Gig
    {
        $this->actingAs($this->owner)->post(route('gigs.store', $this->acme), $this->gigFields())->assertSessionHasNoErrors();

        return Gig::latest('id')->firstOrFail();
    }

    private function applied(Gig $gig, User $who): GigApplication
    {
        $this->earnerReady($who);
        $this->actingAs($who)->post(route('gigs.apply', $gig), ['pitch' => 'I design menus and price lists for local shops every week.'])->assertSessionHasNoErrors();

        return GigApplication::where('gig_id', $gig->id)->where('user_id', $who->id)->firstOrFail();
    }

    /** Dot.Finance answers every escrow call; the payment is treated as connected. */
    private function financeAnswers(): void
    {
        config(['gigs.payments.enabled' => true, 'gigs.payments.url' => 'https://finance.test', 'gigs.payments.secret' => 'gig-escrow-test-secret']);
        Http::fake([
            'finance.test/api/gig-escrow/recipients' => Http::response(['recipient_id' => 77, 'last4' => '6789', 'bank_code' => '001']),
            'finance.test/api/gig-escrow/charges/*' => Http::response(['status' => 'ok']),
        ]);
    }

    /** A gig with the earner on it and the money held, set straight into that state. */
    private function gigAt(string $status): Gig
    {
        $gig = $this->postGig();
        $this->earnerReady($this->earner);
        $gig->forceFill(['status' => $status, 'earner_user_id' => $this->earner->id, 'chosen_at' => now()->subDay()])->save();

        return $gig->fresh();
    }

    private function completedGig(): Gig
    {
        $gig = $this->postGig();
        $this->earnerReady($this->earner);
        $gig->forceFill(['status' => Gig::COMPLETED, 'earner_user_id' => $this->earner->id])->save();

        return $gig->fresh();
    }

    // ------------------------------------------------------------------------------------------------------------------- closed board

    public function test_signed_in_screens_are_not_found_while_the_board_is_closed(): void
    {
        $this->board(PlatformFeature::DEVELOPMENT);

        $this->actingAs($this->earner)->get(route('gigs.mine'))->assertNotFound();
        $this->actingAs($this->earner)->get(route('gigs.earner'))->assertNotFound();
        $this->actingAs($this->earner)->post(route('gigs.earner.store'), ['adult' => '1', 'terms' => '1'])->assertNotFound();
        $this->actingAs($this->earner)->get(route('gigs.payout'))->assertNotFound();
        $this->assertSame(0, EarnerProfile::count());
    }

    public function test_the_data_export_works_while_the_board_is_closed(): void
    {
        $this->board(PlatformFeature::DEVELOPMENT);

        $response = $this->actingAs($this->earner)->get(route('gigs.export'))->assertOk()
            ->assertHeader('Content-Type', 'application/json')->assertHeader('X-Content-Type-Options', 'nosniff')->assertDownload('my-gig-data.json');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertIsArray(json_decode($response->streamedContent(), true));
    }

    // ------------------------------------------------------------------------------------------------------------------ browsing

    public function test_index_ignores_an_unknown_category_and_keeps_a_known_one(): void
    {
        $this->actingAs($this->earner)->get(route('gigs.index', ['category' => 'not-a-kind']))->assertOk()->assertViewHas('category', null);
        $this->actingAs($this->earner)->get(route('gigs.index', ['category' => 'design']))->assertOk()->assertViewHas('category', 'design');
    }

    public function test_index_tells_a_signed_in_person_why_they_cannot_take_gigs_yet(): void
    {
        $this->actingAs($this->earner)->get(route('gigs.index'))->assertOk()
            ->assertViewHas('whyNotEarner', 'Confirm you are 18 or over and accept the gig terms first.');

        $unconfirmed = User::factory()->withPersonalTeam()->create(['email_verified_at' => null]);
        $this->actingAs($unconfirmed)->get(route('gigs.index'))->assertViewHas('whyNotEarner', 'Confirm your email address first.');
    }

    public function test_mine_lists_the_owners_postable_businesses(): void
    {
        $this->actingAs($this->owner)->get(route('gigs.mine'))->assertOk()
            ->assertViewHas('postable', fn ($teams) => $teams->pluck('id')->all() === [$this->acme->id])
            ->assertViewHas('profile', null);
    }

    // ------------------------------------------------------------------------------------------------------------------ earners

    public function test_the_earner_page_opens_for_a_newcomer(): void
    {
        $this->actingAs($this->earner)->get(route('gigs.earner'))->assertOk()->assertViewHas('profile', null);
    }

    public function test_becoming_an_earner_has_its_own_words_for_each_missing_tick(): void
    {
        $this->actingAs($this->earner)->post(route('gigs.earner.store'), [])
            ->assertSessionHasErrors([
                'adult' => 'The gig board is for people aged 18 or over. Tick the box to confirm you are.',
                'terms' => 'Please read and accept the gig terms.',
            ]);
        $this->assertSame(0, EarnerProfile::count());
    }

    public function test_becoming_an_earner_goes_to_the_board_and_flashes(): void
    {
        $this->actingAs($this->earner)->post(route('gigs.earner.store'), ['adult' => '1', 'terms' => '1'])
            ->assertRedirect(route('gigs.index'))
            ->assertSessionHas('status', 'You can now apply for gigs.');
        $this->assertNotNull(EarnerProfile::where('user_id', $this->earner->id)->value('adult_confirmed_at'));
    }

    public function test_the_payout_page_is_not_found_without_an_earner_profile_and_shows_not_ready_without_payments(): void
    {
        config(['gigs.payments.enabled' => false]);
        $this->actingAs($this->earner)->get(route('gigs.payout'))->assertNotFound();

        $this->earnerReady($this->earner, payout: false);
        $this->actingAs($this->earner)->get(route('gigs.payout'))->assertOk()->assertViewHas('ready', false)->assertViewHas('banks', []);
    }

    public function test_saving_a_payout_account_checks_the_number_shape_with_its_own_words(): void
    {
        $this->earnerReady($this->earner, payout: false);

        $this->actingAs($this->earner)->post(route('gigs.payout.store'), ['name' => 'Thandi', 'bank_code' => '001', 'account_number' => '1234 5678'])
            ->assertSessionHasErrors(['account_number' => 'An account number is 6 to 20 digits, with no spaces.']);
        $this->actingAs($this->earner)->post(route('gigs.payout.store'), [])->assertSessionHasErrors(['name', 'bank_code', 'account_number']);
    }

    public function test_saving_a_payout_account_before_becoming_an_earner_goes_back_with_the_refusal(): void
    {
        $this->actingAs($this->earner)->from(route('gigs.payout'))
            ->post(route('gigs.payout.store'), ['name' => 'Thandi', 'bank_code' => '001', 'account_number' => '1234566789'])
            ->assertRedirect(route('gigs.payout'))
            ->assertSessionHasErrors(['account_number' => 'Confirm you are 18 or over and accept the gig terms first.']);
    }

    // ------------------------------------------------------------------------------------------------------------------ posting

    public function test_create_and_store_are_not_found_for_someone_outside_the_business(): void
    {
        $this->actingAs($this->stranger)->get(route('gigs.create', $this->acme))->assertNotFound();
        $this->actingAs($this->stranger)->post(route('gigs.store', $this->acme), $this->gigFields())->assertNotFound();
        $this->assertSame(0, Gig::count());
    }

    public function test_create_shows_no_refusal_for_the_owner_of_a_verified_business(): void
    {
        $this->actingAs($this->owner)->get(route('gigs.create', $this->acme))->assertOk()->assertViewHas('why', null);
    }

    public function test_store_has_its_own_words_for_a_short_brief_a_price_out_of_range_and_a_due_date_today(): void
    {
        $this->actingAs($this->owner)->post(route('gigs.store', $this->acme), $this->gigFields(['brief' => 'Too short.', 'price' => 10, 'due_on' => now()->toDateString()]))
            ->assertSessionHasErrors([
                'brief' => 'Say what you need in a little more detail, at least 30 characters, so people know exactly what to deliver.',
                'price' => 'The smallest gig is R50.',
                'due_on' => 'Give at least a day to do the work.',
            ]);
        $this->actingAs($this->owner)->post(route('gigs.store', $this->acme), $this->gigFields(['price' => 20001]))
            ->assertSessionHasErrors(['price' => 'The largest gig is R20 000.']);
        $this->actingAs($this->owner)->post(route('gigs.store', $this->acme), $this->gigFields(['category' => 'nonsense', 'due_on' => now()->addMonths(4)->toDateString()]))
            ->assertSessionHasErrors(['category', 'due_on']);
        $this->assertSame(0, Gig::count());
    }

    public function test_store_puts_the_gig_on_the_board_and_opens_its_page(): void
    {
        $response = $this->actingAs($this->owner)->post(route('gigs.store', $this->acme), $this->gigFields(['price' => '123.45']));

        $gig = Gig::sole();
        $response->assertRedirect(route('gigs.show', $gig))->assertSessionHas('status', 'Your gig is on the board.');
        $this->assertSame(12345, $gig->price_cents);
        $this->assertSame(Gig::OPEN, $gig->status);
    }

    public function test_store_refused_by_the_board_goes_back_with_the_input(): void
    {
        $this->acme->users()->attach($this->stranger, ['role' => 'editor']);

        $this->actingAs($this->stranger)->from(route('gigs.create', $this->acme))->post(route('gigs.store', $this->acme), $this->gigFields())
            ->assertRedirect(route('gigs.create', $this->acme))
            ->assertSessionHasErrors(['gig' => 'Only the owner, administrators and managers of a business can post gigs for it.'])
            ->assertSessionHasInput('title', 'Design a price list');
    }

    // ------------------------------------------------------------------------------------------------------------------ each step

    public function test_apply_has_its_own_words_for_a_short_pitch_and_flashes_when_sent(): void
    {
        $gig = $this->postGig();
        $this->earnerReady($this->earner);

        $this->actingAs($this->earner)->post(route('gigs.apply', $gig), ['pitch' => 'Too short.'])
            ->assertSessionHasErrors(['pitch' => 'Tell the business in a sentence or two why you can do this, at least 20 characters.']);
        $this->actingAs($this->earner)->post(route('gigs.apply', $gig), ['pitch' => 'I design menus and price lists for local shops every week.'])
            ->assertRedirect(route('gigs.show', $gig))->assertSessionHas('status', 'Your application was sent.');
    }

    public function test_withdraw_flashes_then_refuses_a_second_time(): void
    {
        $gig = $this->postGig();
        $application = $this->applied($gig, $this->earner);

        $this->actingAs($this->earner)->post(route('gigs.withdraw', $gig))
            ->assertRedirect(route('gigs.show', $gig))->assertSessionHas('status', 'Your application was withdrawn.');
        $this->assertSame(GigApplication::WITHDRAWN, $application->fresh()->status);

        $this->actingAs($this->earner)->post(route('gigs.withdraw', $gig))
            ->assertRedirect(route('gigs.show', $gig))->assertSessionHasErrors(['gig' => 'There is no open application of yours to withdraw.']);
    }

    public function test_a_step_on_a_gig_the_person_cannot_see_is_not_found_unless_they_applied(): void
    {
        $gig = $this->postGig();
        $this->applied($gig, $this->earner);
        $gig->forceFill(['status' => Gig::CANCELLED])->save();

        $this->actingAs($this->stranger)->post(route('gigs.withdraw', $gig))->assertNotFound();
        $this->actingAs($this->earner)->post(route('gigs.withdraw', $gig))
            ->assertRedirect(route('gigs.show', $gig))->assertSessionHas('status', 'Your application was withdrawn.');
    }

    public function test_cancel_flashes_for_the_business_and_refuses_anyone_else_and_a_second_time(): void
    {
        $gig = $this->postGig();

        $this->actingAs($this->stranger)->post(route('gigs.cancel', $gig))
            ->assertRedirect(route('gigs.show', $gig))->assertSessionHasErrors(['gig' => 'Only the business that posted this gig can do that.']);
        $this->actingAs($this->owner)->post(route('gigs.cancel', $gig))
            ->assertRedirect(route('gigs.show', $gig))->assertSessionHas('status', 'The gig was cancelled.');
        $this->assertSame(Gig::CANCELLED, $gig->fresh()->status);

        $this->actingAs($this->owner)->post(route('gigs.cancel', $gig))->assertSessionHasErrors(['gig' => 'This gig cannot be cancelled now.']);
    }

    public function test_step_away_by_someone_not_doing_the_gig_is_refused(): void
    {
        $gig = $this->postGig();

        $this->actingAs($this->stranger)->post(route('gigs.step-away', $gig))
            ->assertRedirect(route('gigs.show', $gig))->assertSessionHasErrors(['gig' => 'Only the person doing this gig can step away from it.']);
    }

    public function test_deliver_has_its_own_words_for_a_link_that_is_not_https_and_refuses_on_an_open_gig(): void
    {
        $gig = $this->postGig();

        $this->actingAs($this->earner)->post(route('gigs.deliver', $gig), ['note' => 'Here is the finished price list.', 'link' => 'http://example.com/file'])
            ->assertSessionHasErrors(['link' => 'The link must start with https://.']);
        $this->actingAs($this->earner)->post(route('gigs.deliver', $gig), ['note' => 'Here is the finished price list.'])
            ->assertSessionHasErrors(['gig' => 'You can hand in work only on a gig you are doing, once the payment is held.']);
    }

    public function test_accept_and_changes_on_an_open_gig_are_refused_and_changes_and_dispute_validate(): void
    {
        $gig = $this->postGig();

        $this->actingAs($this->owner)->post(route('gigs.accept', $gig))
            ->assertSessionHasErrors(['gig' => 'There is no delivered work to accept on this gig.']);
        $this->actingAs($this->owner)->post(route('gigs.changes', $gig), ['note' => 'short'])->assertSessionHasErrors(['note']);
        $this->actingAs($this->owner)->post(route('gigs.changes', $gig), ['note' => 'Please change the colours to ours.'])
            ->assertSessionHasErrors(['gig' => 'You can ask for changes only on delivered work.']);
        $this->actingAs($this->owner)->post(route('gigs.dispute', $gig), ['reason' => 'Too short.'])->assertSessionHasErrors(['reason']);
        $this->actingAs($this->earner)->post(route('gigs.dispute.reply', $gig), ['reply' => 'short'])->assertSessionHasErrors(['reply']);
        $this->assertSame(Gig::OPEN, $gig->fresh()->status);
    }

    public function test_pay_on_a_gig_not_waiting_for_payment_is_refused_and_unseen_gigs_are_not_found(): void
    {
        $gig = $this->postGig();

        $this->actingAs($this->owner)->post(route('gigs.pay', $gig))
            ->assertRedirect(route('gigs.show', $gig))->assertSessionHasErrors(['gig' => 'This gig is not waiting for a payment.']);

        $gig->forceFill(['status' => Gig::CANCELLED])->save();
        $this->actingAs($this->stranger)->post(route('gigs.pay', $gig))->assertNotFound();
    }

    public function test_choose_on_a_gig_the_person_cannot_see_is_not_found(): void
    {
        $gig = $this->postGig();
        $application = $this->applied($gig, $this->earner);
        $gig->forceFill(['status' => Gig::CANCELLED])->save();

        $this->actingAs($this->stranger)->post(route('gigs.choose', [$gig, $application->id]))->assertNotFound();
    }

    public function test_rate_flashes_once_then_refuses_and_validates_the_score(): void
    {
        $gig = $this->completedGig();

        $this->actingAs($this->owner)->post(route('gigs.rate', $gig), ['score' => 6])->assertSessionHasErrors(['score']);
        $this->actingAs($this->owner)->post(route('gigs.rate', $gig), ['score' => 4, 'comment' => 'Quick and tidy.'])
            ->assertRedirect(route('gigs.show', $gig))->assertSessionHas('status', 'Thank you for rating.');
        $this->assertSame(4, GigRating::sole()->score);

        $this->actingAs($this->owner)->post(route('gigs.rate', $gig), ['score' => 5])
            ->assertSessionHasErrors(['gig' => 'This gig has already been rated from your side.']);
    }

    public function test_rate_before_completion_is_refused(): void
    {
        $gig = $this->postGig();

        $this->actingAs($this->owner)->post(route('gigs.rate', $gig), ['score' => 5])
            ->assertSessionHasErrors(['gig' => 'You can rate once the gig is completed.']);
    }

    public function test_report_flashes_then_refuses_a_second_open_report_and_validates_what_it_is_about(): void
    {
        $gig = $this->postGig();

        $this->actingAs($this->stranger)->post(route('gigs.report', $gig), ['about' => 'weather', 'reason' => 'Something is wrong here.'])->assertSessionHasErrors(['about']);
        $this->actingAs($this->stranger)->post(route('gigs.report', $gig), ['about' => 'gig', 'reason' => 'They asked me to pay R200 to start.'])
            ->assertRedirect(route('gigs.show', $gig))->assertSessionHas('status', 'Thank you. A moderator will look at it.');
        $this->actingAs($this->stranger)->post(route('gigs.report', $gig), ['about' => 'business', 'reason' => 'And again for the business.'])
            ->assertSessionHasErrors(['gig' => 'You have already reported this gig. A moderator will look at it.']);
        $this->assertSame(1, GigReport::count());
    }

    public function test_the_business_blocks_only_someone_who_applied(): void
    {
        $gig = $this->postGig();

        $this->actingAs($this->owner)->post(route('gigs.block', $gig), ['user' => $this->stranger->id])
            ->assertRedirect(route('gigs.show', $gig))
            ->assertSessionHasErrors(['gig' => 'You can block only someone who applied for or did one of your gigs.']);
        $this->actingAs($this->owner)->post(route('gigs.block', $gig), [])
            ->assertSessionHasErrors(['gig' => 'You can block only someone who applied for or did one of your gigs.']);
        $this->assertSame(0, GigBlock::count());

        $this->applied($gig, $this->earner);
        $this->actingAs($this->owner)->post(route('gigs.block', $gig), ['user' => $this->earner->id])
            ->assertRedirect(route('gigs.show', $gig))->assertSessionHas('status', 'Blocked. You will not be matched again.');
        $this->assertDatabaseHas('gig_blocks', ['team_id' => $this->acme->id, 'user_id' => $this->earner->id, 'blocked_by' => 'business']);
    }

    public function test_an_earner_who_blocks_the_business_is_sent_back_to_the_board(): void
    {
        $gig = $this->postGig();

        $this->actingAs($this->earner)->post(route('gigs.block', $gig), ['user' => $this->owner->id])
            ->assertRedirect(route('gigs.index'))
            ->assertSessionHas('status', 'Blocked. You will not see this business\'s gigs again.');
        $this->assertDatabaseHas('gig_blocks', ['team_id' => $this->acme->id, 'user_id' => $this->earner->id, 'blocked_by' => 'earner']);
    }

    public function test_an_earner_whose_block_is_refused_sees_the_refusal_not_blocked(): void
    {
        $gig = $this->postGig();
        // Nothing refuses an earner's block today; this keeps a future refusal from being swallowed by "Blocked".
        $deps = array_map(fn (string $class) => app($class), [GigPayments::class, GigNotifier::class, GigRules::class, GigMoney::class, GigDisputes::class]);
        $board = \Mockery::mock(GigBoard::class.'[blockBusiness]', $deps);
        $board->shouldReceive('blockBusiness')->andThrow(new GigRefused('This business cannot be blocked just now.'));
        $this->app->instance(GigBoard::class, $board);

        $this->actingAs($this->earner)->post(route('gigs.block', $gig), ['user' => $this->owner->id])
            ->assertRedirect(route('gigs.show', $gig))
            ->assertSessionHasErrors(['gig' => 'This business cannot be blocked just now.'])
            ->assertSessionMissing('status');
    }

    // ------------------------------------------------------------------------------------------------------------- money-holding steps

    public function test_saving_a_payout_account_goes_to_my_gigs_and_flashes(): void
    {
        $this->financeAnswers();
        $this->earnerReady($this->earner, payout: false);

        $this->actingAs($this->earner)->post(route('gigs.payout.store'), ['name' => 'Thandi', 'bank_code' => '001', 'account_number' => '1234566789'])
            ->assertRedirect(route('gigs.mine'))
            ->assertSessionHas('status', 'Your payout account is saved.');
    }

    public function test_deliver_then_changes_then_deliver_then_accept_each_flash(): void
    {
        $this->financeAnswers();
        $gig = $this->gigAt(Gig::IN_PROGRESS);

        $this->actingAs($this->earner)->post(route('gigs.deliver', $gig), ['note' => 'Here is the finished price list.', 'link' => 'https://example.com/list.pdf'])
            ->assertRedirect(route('gigs.show', $gig))->assertSessionHas('status', 'Your work was handed in.');
        $this->assertSame(Gig::DELIVERED, $gig->fresh()->status);

        $this->actingAs($this->owner)->post(route('gigs.changes', $gig), ['note' => 'Please change the colours to ours.'])
            ->assertRedirect(route('gigs.show', $gig))->assertSessionHas('status', 'The earner was asked for changes.');
        $this->assertSame(Gig::IN_PROGRESS, $gig->fresh()->status);

        $this->actingAs($this->earner)->post(route('gigs.deliver', $gig), ['note' => 'Colours changed as asked.'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('gigs.accept', $gig))
            ->assertRedirect(route('gigs.show', $gig))->assertSessionHas('status', 'Accepted. The earner is being paid.');
        $this->assertSame(Gig::COMPLETED, $gig->fresh()->status);
    }

    public function test_dispute_and_reply_each_flash(): void
    {
        $this->financeAnswers();
        $gig = $this->gigAt(Gig::DELIVERED);

        $this->actingAs($this->owner)->post(route('gigs.dispute', $gig), ['reason' => 'Half the prices are wrong and the logo is missing entirely.'])
            ->assertRedirect(route('gigs.show', $gig))->assertSessionHas('status', 'A moderator will review this gig. The payment stays held until then.');
        $this->assertSame(Gig::DISPUTED, $gig->fresh()->status);

        $this->actingAs($this->earner)->post(route('gigs.dispute.reply', $gig), ['reply' => 'The prices are the ones I was sent.'])
            ->assertRedirect(route('gigs.show', $gig))->assertSessionHas('status', 'Your side was added to the review.');
    }

    public function test_step_away_from_a_gig_in_progress_flashes_the_refund(): void
    {
        $this->financeAnswers();
        $gig = $this->gigAt(Gig::IN_PROGRESS);

        $this->actingAs($this->earner)->post(route('gigs.step-away', $gig))
            ->assertRedirect(route('gigs.show', $gig))
            ->assertSessionHas('status', 'You stepped away. Any held payment goes back to the business.');
        $gig->refresh();
        $this->assertSame(Gig::CANCELLED, $gig->status);
        $this->assertSame($gig->totalCents(), $gig->refund_cents);
    }

    // ------------------------------------------------------------------------------------------- the board check comes before validation

    /** Defect fix: with the board closed, any input gets "not found", so validation errors no longer reveal that the gig exists. */
    public function test_on_a_closed_board_invalid_and_valid_input_both_get_not_found(): void
    {
        $gig = $this->postGig();
        $this->earnerReady($this->earner);
        $this->board(PlatformFeature::DEVELOPMENT);

        $this->actingAs($this->earner)->post(route('gigs.apply', $gig), ['pitch' => 'short'])->assertNotFound();
        $this->actingAs($this->earner)->post(route('gigs.apply', $gig), ['pitch' => 'I design menus and price lists for local shops every week.'])->assertNotFound();

        foreach (['gigs.deliver', 'gigs.changes', 'gigs.dispute', 'gigs.dispute.reply', 'gigs.rate', 'gigs.report', 'gigs.block'] as $name) {
            $this->actingAs($this->earner)->post(route($name, $gig), ['user' => 'not a number'])->assertNotFound();
        }
    }

    /** Defect fix: on a gig the person cannot see, any input gets "not found". */
    public function test_on_a_gig_the_person_cannot_see_invalid_and_valid_input_both_get_not_found(): void
    {
        $gig = $this->postGig();
        $gig->forceFill(['status' => Gig::CANCELLED])->save();

        $this->actingAs($this->stranger)->post(route('gigs.report', $gig), ['about' => 'gig', 'reason' => 'short'])->assertNotFound();
        $this->actingAs($this->stranger)->post(route('gigs.report', $gig), ['about' => 'gig', 'reason' => 'They asked me to pay R200 to start.'])->assertNotFound();

        foreach (['gigs.apply', 'gigs.deliver', 'gigs.changes', 'gigs.dispute', 'gigs.dispute.reply', 'gigs.rate', 'gigs.block'] as $name) {
            $this->actingAs($this->stranger)->post(route($name, $gig), ['user' => 'not a number'])->assertNotFound();
        }
    }

    public function test_on_a_gig_the_person_can_see_invalid_input_still_gets_validation_errors(): void
    {
        $gig = $this->postGig();
        $this->earnerReady($this->earner);

        $this->actingAs($this->earner)->post(route('gigs.apply', $gig), ['pitch' => 'short'])->assertSessionHasErrors(['pitch']);
    }
}
