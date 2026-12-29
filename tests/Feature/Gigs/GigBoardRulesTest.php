<?php

namespace Tests\Feature\Gigs;

use App\Models\BusinessVerification;
use App\Models\EarnerProfile;
use App\Models\Gig;
use App\Models\GigApplication;
use App\Models\GigDispute;
use App\Models\GigEvent;
use App\Models\GigRating;
use App\Models\GigReport;
use App\Models\PlatformFeature;
use App\Models\Team;
use App\Models\User;
use App\Services\Gigs\GigBoard;
use App\Services\Gigs\GigRefused;
use App\Support\Processes\Rhythm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Concerns\SellsInLiveMode;
use Tests\TestCase;

/**
 * Refactoring Phase 2e: the paths of GigBoard that no test reached before it was split. Most are refusals, Finance's less common events
 * (refunds, stale payout keys, unknown types), a dispute that gives the earner nothing, and payouts or refunds Finance could not take.
 * They pin today's behaviour, money first.
 */
class GigBoardRulesTest extends TestCase
{
    use RefreshDatabase;
    use SellsInLiveMode;

    private GigBoard $board;

    private Team $acme;

    private User $owner;

    private User $earner;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->goLive();
        Mail::fake();
        config(['gigs.payments.enabled' => true, 'gigs.payments.url' => 'https://finance.test', 'gigs.payments.secret' => 'gig-escrow-test-secret']);
        $this->fakeFinance();
        PlatformFeature::query()->updateOrInsert(['platform_key' => 'infodot', 'key' => 'gigs'], ['name' => 'Gig board', 'kind' => 'free', 'state' => PlatformFeature::AVAILABLE]);

        $this->owner = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $this->acme = Team::forceCreate(['user_id' => $this->owner->id, 'name' => 'Acme Salon', 'personal_team' => false]);
        $this->owner->switchTeam($this->acme);
        BusinessVerification::forceCreate([
            'team_id' => $this->acme->id, 'status' => BusinessVerification::VERIFIED, 'category' => 'registered_company', 'registered_name' => $this->acme->name,
            'registration_country' => 'South Africa', 'applicant_role' => 'Owner', 'declared_at' => now(), 'verified_at' => now(), 'expires_at' => now()->addYear(),
        ]);

        $this->earner = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $this->other = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $this->board = app(GigBoard::class);
    }

    /** @var list<string> the Finance actions (release, refund) that answer with an error */
    private array $financeDown = [];

    private function fakeFinance(): void
    {
        Http::fake(function (HttpRequest $request) {
            foreach ($this->financeDown as $action) {
                if (str_ends_with($request->url(), '/'.$action)) {
                    return Http::response(['error' => 'down'], 500);
                }
            }

            return str_ends_with($request->url(), '/charges')
                ? Http::response(['reference' => 'ref-1', 'authorization_url' => 'https://checkout.paystack.com/abc', 'status' => 'pending'])
                : Http::response(['status' => 'ok']);
        });
    }

    private function earnerReady(User $user, bool $payout = true): void
    {
        EarnerProfile::forceCreate(['user_id' => $user->id, 'adult_confirmed_at' => now(), 'terms_version' => config('gigs.terms_version'), 'terms_accepted_at' => now()]
            + ($payout ? ['payout_recipient_id' => 77, 'payout_last4' => '6789', 'payout_bank_code' => '001', 'payout_saved_at' => now()] : []));
    }

    private function postGig(?string $dueOn = null): Gig
    {
        return $this->board->post($this->owner, $this->acme, ['title' => 'Design a price list', 'brief' => 'One A4 price list for the salon.',
            'category' => 'design', 'price_cents' => 50_000, 'due_on' => $dueOn ?? now()->addDays(5)->toDateString()]);
    }

    private function chosenGig(): Gig
    {
        $gig = $this->postGig();
        $this->earnerReady($this->earner);
        $application = $this->board->apply($this->earner, $gig, 'I design price lists every week.');
        $this->board->choose($this->owner, $gig, $application);

        return $gig->fresh();
    }

    private function heldGig(): Gig
    {
        $gig = $this->chosenGig();
        $this->assertSame('held', $this->event('charge.paid', $gig, $gig->totalCents()));

        return $gig->fresh();
    }

    private function deliveredGig(): Gig
    {
        $gig = $this->heldGig();
        $this->board->deliver($this->earner, $gig, 'Here it is.', null);

        return $gig->fresh();
    }

    private function event(string $type, Gig $gig, int $amount, ?string $key = null): string
    {
        return $this->board->paymentEvent(['event_id' => (string) Str::uuid(), 'type' => $type, 'gig_ref' => $gig->uuid, 'amount_cents' => $amount, 'key' => $key]);
    }

    private function refused(callable $call, string $words): void
    {
        try {
            $call();
            $this->fail("Expected a refusal: {$words}");
        } catch (GigRefused $e) {
            $this->assertStringContainsString($words, $e->getMessage());
        }
    }

    private function moderator(): User
    {
        $m = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $m->forceFill(['is_moderator' => true, 'two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();

        return $m;
    }

    private function logged(Gig $gig, string $type): bool
    {
        return GigEvent::where('gig_id', $gig->id)->where('type', $type)->exists();
    }

    public function test_who_may_post_and_take_gigs(): void
    {
        $unconfirmed = User::factory()->create(['email_verified_at' => null]);
        $this->assertSame('Confirm your email address first.', $this->board->whyNotEarner($unconfirmed));

        config(['gigs.max_open_per_business' => 1]);
        $this->postGig();
        $this->assertStringContainsString('the most active gigs allowed', (string) $this->board->whyNotPost($this->owner, $this->acme));

        $this->acme->profileOrNew()->forceFill(['restricted_at' => now()])->save();
        $this->assertStringContainsString('restricted while a review is open', (string) $this->board->whyNotPost($this->owner, $this->acme->fresh()));
    }

    public function test_applications_are_refused_when_the_gig_has_passed_the_earner_is_blocked_or_the_daily_limit_is_reached(): void
    {
        $this->earnerReady($this->earner);
        $this->travelTo(now()->subDays(3));
        $old = $this->postGig(now()->addDay()->toDateString());
        $this->travelBack();
        $this->refused(fn () => $this->board->apply($this->earner, $old, 'Late.'), 'no longer taking applications');

        $gig = $this->postGig();
        $this->board->blockEarner($this->owner, $gig, $this->earner);
        $this->refused(fn () => $this->board->apply($this->earner, $gig, 'Please.'), 'not available to you');

        config(['gigs.max_applications_per_day' => 1]);
        $this->earnerReady($this->other);
        $this->board->apply($this->other, $gig, 'First.');
        $this->refused(fn () => $this->board->apply($this->other, $this->postGig(), 'Second.'), 'the most applications allowed in a day');
    }

    public function test_an_application_is_withdrawn_once_and_can_then_be_sent_again(): void
    {
        $gig = $this->postGig();
        $this->earnerReady($this->earner);
        $this->board->apply($this->earner, $gig, 'Me.');

        $this->board->withdrawApplication($this->earner, $gig);
        $this->assertSame(GigApplication::WITHDRAWN, GigApplication::value('status'));
        $this->refused(fn () => $this->board->withdrawApplication($this->earner, $gig), 'no open application of yours');

        $this->board->apply($this->earner, $gig, 'Me again.');
        $this->assertSame(GigApplication::PENDING, GigApplication::value('status'));
    }

    public function test_an_application_is_chosen_only_while_open_and_only_for_someone_who_can_take_gigs(): void
    {
        $gig = $this->postGig();
        $this->earnerReady($this->earner);
        $application = $this->board->apply($this->earner, $gig, 'Me.');
        $this->board->withdrawApplication($this->earner, $gig);
        $this->refused(fn () => $this->board->choose($this->owner, $gig, $application->fresh()), 'cannot be chosen now');

        $application = $this->board->apply($this->earner, $gig, 'Me again.');
        $this->earner->forceFill(['email_verified_at' => null])->save();
        $this->refused(fn () => $this->board->choose($this->owner, $gig, $application->fresh()), 'cannot take gigs just now');
        $this->assertSame(Gig::OPEN, $gig->fresh()->status, 'nothing changed');
        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/charges'));
    }

    public function test_the_checkout_address_is_given_again_only_while_the_gig_waits_for_payment(): void
    {
        $gig = $this->chosenGig();

        $this->assertSame('https://checkout.paystack.com/abc', $this->board->resumePayment($this->owner, $gig));
        $this->refused(fn () => $this->board->resumePayment($this->owner, $this->postGig()), 'not waiting for a payment');
    }

    public function test_the_earner_steps_away_from_an_unpaid_gig_only_after_the_payment_window(): void
    {
        $gig = $this->chosenGig();

        $this->refused(fn () => $this->board->stepAway($this->other, $gig), 'Only the person doing this gig');
        $this->refused(fn () => $this->board->stepAway($this->earner, $gig), 'hours to pay after choosing you');

        $this->travel((int) config('gigs.payment_window_hours') + 1)->hours();
        $this->board->stepAway($this->earner, $gig->fresh());

        $this->assertSame(Gig::CANCELLED, $gig->fresh()->status);
        $this->assertTrue($this->logged($gig, 'earner_stepped_away'));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/cancel'));
        $this->refused(fn () => $this->board->stepAway($this->earner, $gig->fresh()), 'cannot step away from this gig now');
    }

    public function test_work_is_handed_in_accepted_or_sent_back_only_at_the_right_time_and_by_the_right_side(): void
    {
        $gig = $this->heldGig();

        $this->refused(fn () => $this->board->accept($this->owner, $gig), 'no delivered work to accept');
        $this->refused(fn () => $this->board->requestChanges($this->owner, $gig, 'More.'), 'only on delivered work');
        $this->refused(fn () => $this->board->accept($this->other, $gig), 'Only the business that posted this gig');
        $this->refused(fn () => $this->board->deliver($this->other, $gig, 'Mine.', null), 'only on a gig you are doing');
    }

    public function test_the_earner_opens_a_review_only_after_changes_were_asked_for_and_only_the_other_side_answers(): void
    {
        $gig = $this->heldGig();
        $this->refused(fn () => $this->board->openDispute($this->earner, $gig, 'Too many changes.'), 'A review can be opened');
        $this->refused(fn () => $this->board->replyToDispute($this->owner, $gig, 'What review?'), 'no open review waiting');

        $this->board->deliver($this->earner, $gig, 'Here.', null);
        $this->board->requestChanges($this->owner, $gig->fresh(), 'Bigger logo.');
        $dispute = $this->board->openDispute($this->earner, $gig->fresh(), 'The brief did not ask for a logo.');

        $this->assertSame('earner', $dispute->opened_by_side);
        $this->assertSame(Gig::DISPUTED, $gig->fresh()->status);
        $this->refused(fn () => $this->board->replyToDispute($this->earner, $gig->fresh(), 'Me again.'), 'Only the other side');
        $this->board->replyToDispute($this->owner, $gig->fresh(), 'It did.');
        $this->refused(fn () => $this->board->replyToDispute($this->owner, $gig->fresh(), 'Twice.'), 'no open review waiting');
    }

    public function test_a_review_that_gives_the_earner_nothing_returns_the_price_and_the_fee_and_ends_the_gig(): void
    {
        $gig = $this->deliveredGig();
        $moderator = $this->moderator();
        $this->refused(fn () => $this->board->decideDispute($moderator, $gig, 0, 'Not yet.'), 'This review is not open');

        $this->board->openDispute($this->owner, $gig, 'Nothing was delivered that we can use.');
        $this->refused(fn () => $this->board->decideDispute($moderator, $gig->fresh(), $gig->price_cents + 1, 'Too much.'), 'between R0 and the gig price');
        $this->refused(fn () => $this->board->decideDispute($moderator, $gig->fresh(), -1, 'Too little.'), 'between R0 and the gig price');

        $this->board->decideDispute($moderator, $gig->fresh(), 0, 'Nothing usable.');

        $gig->refresh();
        $this->assertSame(Gig::CANCELLED, $gig->status);
        $this->assertSame($gig->price_cents + $gig->fee_cents, $gig->refund_cents);
        $this->assertNull($gig->release_key, 'nothing is paid out');
        $this->assertSame(GigDispute::DECIDED, $gig->dispute->status);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/refund') && $r['amount_cents'] === $gig->price_cents + $gig->fee_cents);
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), '/release'));
    }

    public function test_finances_less_common_events_are_answered_and_change_only_what_they_name(): void
    {
        $gig = $this->heldGig();

        $this->assertSame('ignored', $this->event('charge.paid', $gig, $gig->totalCents()), 'already held');
        $this->assertSame('noted', $this->event('charge.failed', $gig, 0));
        $this->assertTrue($this->logged($gig, 'payment_failed'));
        $this->assertSame('unknown_type', $this->event('charge.refunded_twice', $gig, 0));

        $this->board->deliver($this->earner, $gig, 'Here.', null);
        $this->board->accept($this->owner, $gig->fresh());
        $gig->refresh();
        $this->assertSame('stale_key', $this->event('release.succeeded', $gig, $gig->release_cents, 'an-old-key'));
        $this->assertSame('stale_key', $this->event('release.failed', $gig, $gig->release_cents, 'an-old-key'));
        $this->assertNull($gig->fresh()->released_at);
        $this->assertNull($gig->fresh()->release_failed_at);

        $this->assertSame('refunded', $this->event('refund.succeeded', $gig, 100));
        $this->assertNotNull($gig->fresh()->refunded_at);
        $this->assertSame('refund_failed', $this->event('refund.failed', $gig, 100));
        $this->assertTrue($this->logged($gig, 'refund_failed'));
    }

    public function test_a_payout_or_refund_finance_cannot_take_is_left_to_try_again(): void
    {
        $gig = $this->deliveredGig();
        $this->financeDown = ['release'];

        $this->board->accept($this->owner, $gig);
        $this->assertSame(Gig::COMPLETED, $gig->fresh()->status);
        $this->assertNull($gig->fresh()->release_sent_at, 'not sent, so the next view tries again');

        $this->financeDown = [];
        $this->assertFalse($this->board->releaseIfDue($gig->fresh()));
        $this->assertNotNull($gig->fresh()->release_sent_at, 'sent on the next look');

        $refunded = $this->heldGigFor($this->other);
        $this->financeDown = ['refund'];
        $this->board->stepAway($this->other, $refunded);
        $this->assertSame(Gig::CANCELLED, $refunded->fresh()->status);
        $this->assertNull($refunded->fresh()->refund_sent_at);
    }

    public function test_nothing_is_sent_to_finance_for_an_earner_without_a_payout_account(): void
    {
        $gig = $this->deliveredGig();
        EarnerProfile::where('user_id', $this->earner->id)->update(['payout_recipient_id' => null]);

        $this->board->accept($this->owner, $gig);

        $this->assertNotNull($gig->fresh()->release_key);
        $this->assertNull($gig->fresh()->release_sent_at);
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), '/release'));
    }

    public function test_each_side_rates_a_completed_gig_once(): void
    {
        $gig = $this->deliveredGig();
        $this->refused(fn () => $this->board->rate($this->owner, $gig, 5, null), 'once the gig is completed');

        $this->board->accept($this->owner, $gig);
        $gig->refresh();
        $this->refused(fn () => $this->board->rate($this->other, $gig, 5, null), 'Only the two sides');

        $this->assertSame(5, $this->board->rate($this->owner, $gig, 9, 'Lovely.')->score, 'kept between 1 and 5');
        $this->assertSame(1, $this->board->rate($this->earner, $gig, 0, null)->score);
        $this->assertSame(GigRating::EARNER_RATES_BUSINESS, GigRating::where('rater_user_id', $this->earner->id)->value('direction'));
        $this->refused(fn () => $this->board->rate($this->owner, $gig, 4, null), 'already been rated from your side');
        $this->assertSame(['completed' => 1, 'ratings' => 1, 'average' => 5.0], $this->board->earnerRecord($this->earner));
    }

    public function test_a_report_is_made_once_and_resolved_by_a_moderator_who_did_not_make_it(): void
    {
        $gig = $this->postGig();
        $moderator = $this->moderator();
        $report = $this->board->report($moderator, $gig, 'gig', 'Asks for money up front.');
        $this->refused(fn () => $this->board->report($moderator, $gig, 'gig', 'Again.'), 'already reported this gig');

        $this->refused(fn () => $this->board->resolveReport($moderator, $report, true, 'Mine.'), 'a moderator who did not make it');
        $this->refused(fn () => $this->board->resolveReport($this->other, $report, true, 'Not a moderator.'), 'a moderator who did not make it');

        $this->board->resolveReport($this->moderator(), $report, true, 'Taken down.');
        $this->assertSame('actioned', $report->fresh()->status);
        $this->assertSame(Gig::CANCELLED, $gig->fresh()->status);
        $this->assertTrue($this->logged($gig, 'removed_by_moderator'));

        $kept = $this->board->report($this->other, $this->postGig(), 'gig', 'Looks odd.');
        $this->board->resolveReport($moderator, $kept, false, 'Fine.');
        $this->assertSame('dismissed', $kept->fresh()->status);
        $this->assertSame(Gig::OPEN, GigReport::find($kept->id)->gig->status);
    }

    public function test_an_earner_who_blocks_a_business_no_longer_sees_its_gigs(): void
    {
        $gig = $this->postGig();
        $this->assertTrue($this->board->visibleTo($gig, $this->earner));

        $this->board->blockBusiness($this->earner, $gig);

        $this->assertTrue($this->board->blocked($this->acme, $this->earner));
        $this->assertFalse($this->board->visibleTo($gig->fresh(), $this->earner));
    }

    private function heldGigFor(User $earner): Gig
    {
        $gig = $this->postGig();
        $this->earnerReady($earner);
        $this->board->choose($this->owner, $gig, $this->board->apply($earner, $gig, 'Me.'));
        $this->event('charge.paid', $gig->fresh(), $gig->fresh()->totalCents());

        return $gig->fresh();
    }

    public function test_a_gig_takes_applications_until_its_day_ends_in_south_africa(): void
    {
        $this->travelTo('2026-12-28 12:00:00');
        $gig = $this->postGig(Rhythm::today()->toDateString());
        $this->earnerReady($this->earner);
        $this->assertTrue(Gig::query()->openForApplications()->whereKey($gig->id)->exists());

        $this->travelTo('2026-12-28 22:49:00');
        $this->assertFalse(Gig::query()->openForApplications()->whereKey($gig->id)->exists());
        $this->expectException(GigRefused::class);
        $this->board->apply($this->earner, $gig->fresh(), 'I design price lists every week.');
    }
}
