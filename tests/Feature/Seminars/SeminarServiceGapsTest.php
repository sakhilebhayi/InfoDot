<?php

namespace Tests\Feature\Seminars;

use App\Models\ModerationAction;
use App\Models\Seminar;
use App\Models\SeminarHostAgreement;
use App\Models\SeminarPayoutAccount;
use App\Models\SeminarRegistration;
use App\Models\SeminarRemovalAppeal;
use App\Models\SeminarTicketEvent;
use App\Models\SeminarTicketSale;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Demo\DemoRegistry;
use App\Services\Earn\SellWhatYouKnow;
use App\Services\Seminars\SeminarService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\Concerns\SellsInLiveMode;
use Tests\TestCase;

/**
 * Refactoring Phase 2h: the paths of SeminarService no test reached, pinned before the class is split. Money paths first: what happens
 * when Finance cannot be reached while a refund, a cancellation or a release is sent, and what a late or repeated callback does.
 */
class SeminarServiceGapsTest extends TestCase
{
    use RefreshDatabase;
    use SellsInLiveMode;

    /** @var list<string> Finance paths (by their last part: refund, cancel) that fail while listed */
    private array $financeDown = [];

    /** @var list<string> */
    private array $financeCalls = [];

    private SeminarService $seminars;

    protected function setUp(): void
    {
        parent::setUp();
        $this->goLive();
        Cache::flush();
        config(['seminars.paid.agreement_approved' => true, 'seminars.paid.enabled' => true, 'seminars.paid.callback_secret' => Str::random(32),
            'licensing.finance.url' => 'https://finance.test', 'licensing.finance.secret' => Str::random(32)]);
        Http::fake(function (Request $request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            $this->financeCalls[] = $path;

            foreach ($this->financeDown as $down) {
                if (str_ends_with($path, '/'.$down)) {
                    return Http::response(['message' => 'down'], 503);
                }
            }

            return $path === '/api/seminar-tickets'
                ? Http::response(['reference' => 'ref_1', 'authorization_url' => 'https://checkout.paystack.com/abc', 'status' => 'pending'], 201)
                : Http::response(['status' => 'ok']);
        });
        $this->seminars = app(SeminarService::class);
    }

    private function person(string $name = 'Person'): User
    {
        return User::factory()->create(['name' => $name, 'email_verified_at' => Carbon::now()]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function seminar(?User $host = null, ?string $price = '200.00', bool $publish = true, array $overrides = []): Seminar
    {
        $host ??= $this->person('Host');
        SeminarPayoutAccount::firstOrCreate(['user_id' => $host->id], ['finance_account_id' => 77, 'bank_code' => '058', 'account_last4' => '4321', 'status' => 'active']);
        SeminarHostAgreement::firstOrCreate(['user_id' => $host->id, 'version' => 'v1'], ['accepted_at' => now()]);

        return $this->seminars->save($host, null, $overrides + ['title' => 'Pricing your first product', 'summary' => 'A practical hour.', 'starts_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
            'duration_minutes' => 60, 'join_url' => 'https://meet.example.test/room', 'price' => $price], $publish);
    }

    private function paid(Seminar $seminar, User $buyer): SeminarRegistration
    {
        $this->seminars->startCheckout($seminar, $buyer);
        $reg = SeminarRegistration::where('seminar_id', $seminar->id)->where('user_id', $buyer->id)->firstOrFail();
        $this->assertSame('applied', $this->seminars->applyTicketEvent('ticket.paid', $reg->ticket_ref, 20000, 'ZAR'));

        return $reg->fresh();
    }

    /** @param  callable(): mixed  $call */
    private function refusal(callable $call): string
    {
        try {
            $call();
        } catch (ValidationException $e) {
            return (string) collect($e->errors())->flatten()->first();
        }

        $this->fail('Expected the call to be refused.');
    }

    // ------------------------------------------------------------------------------------------------- setting up

    public function test_a_cancelled_seminar_cannot_be_edited(): void
    {
        $host = $this->person('Host');
        $seminar = $this->seminar($host, null);
        $this->seminars->cancel($seminar);

        $this->assertSame('A cancelled seminar cannot be edited.', $this->refusal(fn () => $this->seminars->save($host, $seminar->fresh(), [
            'title' => 'Again', 'summary' => 'x', 'starts_at' => now()->addDays(4)->format('Y-m-d\TH:i'), 'duration_minutes' => 60, 'join_url' => 'https://meet.example.test/room',
        ], true)));
    }

    public function test_moving_a_published_seminar_tells_the_people_registered_and_waiting(): void
    {
        $host = $this->person('Host');
        $seminar = $this->seminar($host, null, true, ['capacity' => 1]);
        $first = $this->person('First');
        $second = $this->person('Second');
        $this->assertSame('registered', $this->seminars->register($seminar, $first));
        $this->assertSame('waitlist', $this->seminars->register($seminar, $second));

        $moved = now()->addDays(5)->startOfMinute();
        $this->seminars->save($host, $seminar->fresh(), ['title' => $seminar->title, 'summary' => $seminar->summary, 'starts_at' => $moved->format('Y-m-d\TH:i'),
            'duration_minutes' => 60, 'join_url' => 'https://meet.example.test/room'], true);

        $told = UserNotice::where('kind', UserNotice::SEMINAR_CHANGED)->orderBy('user_id')->get();
        $this->assertSame([$first->id, $second->id], $told->pluck('user_id')->all());
        $this->assertSame('seminar:'.$seminar->id.':changed:'.$moved->copy()->utc()->timestamp, $told[0]->ref);
    }

    public function test_charging_is_refused_with_the_reason_sell_what_you_know_gives(): void
    {
        $this->mock(SellWhatYouKnow::class, fn ($m) => $m->shouldReceive('whyNotCharge')->andReturn('Answer a few questions others found useful first.'));

        $this->assertSame('Answer a few questions others found useful first.', $this->refusal(fn () => $this->seminar()));
    }

    // ------------------------------------------------------------------------------------------------- registering and joining

    public function test_a_free_place_is_refused_on_a_paid_seminar_and_on_one_not_published(): void
    {
        $person = $this->person();

        $this->assertSame('This seminar sells tickets.', $this->refusal(fn () => $this->seminars->register($this->seminar(), $person)));
        $this->assertSame('This seminar is not open for registration.', $this->refusal(fn () => $this->seminars->register($this->seminar(null, null, false), $person)));
        $this->assertSame(0, SeminarRegistration::count());
    }

    public function test_giving_up_a_place_you_do_not_hold_changes_nothing(): void
    {
        $seminar = $this->seminar(null, null);
        $this->seminars->unregister($seminar, $this->person());

        $this->assertSame(0, SeminarRegistration::count());
    }

    public function test_the_host_gets_the_link_only_once_the_seminar_is_published(): void
    {
        $host = $this->person('Host');

        $this->assertNull($this->seminars->joinUrl($this->seminar($host, null, false), $host));
        $this->assertSame('https://meet.example.test/room', $this->seminars->joinUrl($this->seminar($host, null), $host));
    }

    // ------------------------------------------------------------------------------------------------- buying

    public function test_tickets_are_refused_before_live_mode_to_the_host_to_a_demo_account_and_on_a_free_seminar(): void
    {
        $host = $this->person('Host');
        $seminar = $this->seminar($host);
        $buyer = $this->person('Buyer');

        $this->assertSame('You are hosting this seminar.', $this->refusal(fn () => $this->seminars->startCheckout($seminar, $host)));
        $this->assertSame('This seminar is not open for tickets.', $this->refusal(fn () => $this->seminars->startCheckout($this->seminar(null, null), $buyer)));

        $this->mock(DemoRegistry::class, fn ($m) => $m->shouldReceive('isDemoUser')->andReturn(true));
        $this->assertSame('Demonstration accounts cannot buy tickets.', $this->refusal(fn () => app(SeminarService::class)->startCheckout($seminar, $buyer)));

        DB::table('platform_catalogue_events')->delete();
        $this->assertSame('Paid tickets are not on sale yet. Nothing has been charged.', $this->refusal(fn () => app(SeminarService::class)->startCheckout($seminar, $buyer)));
        $this->assertSame([], $this->financeCalls);
    }

    public function test_a_second_checkout_while_the_place_is_held_reuses_the_payment_page_and_a_paid_place_is_not_sold_twice(): void
    {
        $seminar = $this->seminar();
        $buyer = $this->person('Buyer');

        $url = $this->seminars->startCheckout($seminar, $buyer);
        $this->assertSame($url, $this->seminars->startCheckout($seminar, $buyer));
        $this->assertSame(1, collect($this->financeCalls)->filter(fn ($p) => $p === '/api/seminar-tickets')->count(), 'one payment page asked for');

        $reg = SeminarRegistration::sole();
        $this->seminars->applyTicketEvent('ticket.paid', $reg->ticket_ref, 20000, 'ZAR');
        $this->assertSame('You already have a ticket.', $this->refusal(fn () => $this->seminars->startCheckout($seminar, $buyer)));
    }

    public function test_starting_again_after_the_hold_lapsed_goes_ahead_even_when_finance_cannot_close_the_old_page(): void
    {
        $seminar = $this->seminar();
        $buyer = $this->person('Buyer');
        $this->seminars->startCheckout($seminar, $buyer);
        $old = SeminarRegistration::sole();
        $old->forceFill(['hold_expires_at' => now()->subMinute(), 'updated_at' => now()->subMinutes(5)])->saveQuietly();

        $this->financeDown = ['cancel'];
        $this->assertSame('https://checkout.paystack.com/abc', $this->seminars->startCheckout($seminar, $buyer));

        $this->assertContains('/api/seminar-tickets/'.$old->ticket_ref.'/cancel', $this->financeCalls);
        $this->assertNotSame($old->ticket_ref, SeminarRegistration::sole()->ticket_ref);
    }

    // ------------------------------------------------------------------------------------------------- Finance's callbacks

    public function test_a_repeated_paid_callback_once_its_record_is_gone_changes_nothing(): void
    {
        $seminar = $this->seminar();
        $reg = $this->paid($seminar, $this->person('Buyer'));
        SeminarTicketEvent::query()->delete();

        $this->assertSame('applied', $this->seminars->applyTicketEvent('ticket.paid', $reg->ticket_ref, 20000, 'ZAR'));
        $this->assertSame(1, SeminarTicketSale::count());
        $this->assertSame(['registered', 'paid'], [$reg->fresh()->status, $reg->fresh()->payment_status]);
    }

    public function test_money_for_a_replaced_reference_is_sent_back_and_a_failure_to_do_so_is_logged(): void
    {
        Log::spy();
        $this->financeDown = ['refund'];
        $ref = 'sem1-u2-abcdefghij';

        $this->assertSame('unknown', $this->seminars->applyTicketEvent('ticket.paid', $ref, 20000, 'ZAR'));

        $this->assertContains('/api/seminar-tickets/'.$ref.'/refund', $this->financeCalls);
        Log::shouldHaveReceived('error')->with('Seminar payment for a replaced ticket reference could not be sent back; refund it by hand.', Mockery::on(fn ($c) => $c['ticket_ref'] === $ref))->once();
    }

    public function test_callbacks_about_an_earlier_sale_touch_only_that_sale(): void
    {
        $seminar = $this->seminar();
        $buyer = $this->person('Buyer');

        // The first ticket is lost to a chargeback, so the person may buy again.
        $first = $this->paid($seminar, $buyer)->ticket_ref;
        $this->seminars->applyTicketEvent('ticket.disputed', $first, 20000, 'ZAR');
        $this->seminars->applyTicketEvent('ticket.dispute_resolved', $first, 20000, 'ZAR', ['outcome' => 'lost']);
        $second = $this->paid($seminar, $buyer)->ticket_ref;
        $this->assertNotSame($first, $second);

        $this->assertSame('mismatch', $this->seminars->applyTicketEvent('ticket.refunded', $first, 19999, 'ZAR', ['refunded_total_cents' => 5000]));
        $this->assertSame('ignored', $this->seminars->applyTicketEvent('ticket.dispute_resolved', $first, 20000, 'ZAR', ['outcome' => 'won']));
        $this->assertSame('applied', $this->seminars->applyTicketEvent('ticket.refunded', $first, 20000, 'ZAR', ['refunded_total_cents' => 5000, 'refund_key' => 'k1']));

        $sale = SeminarTicketSale::where('ticket_ref', $first)->sole();
        $this->assertSame([5000, SeminarTicketSale::PARTIALLY_REFUNDED], [(int) $sale->refunded_cents, $sale->state]);
        $this->assertSame(1, DB::table('seminar_refund_lines')->where('sale_id', $sale->id)->where('reason', 'refund')->where('amount_cents', 5000)->count());
        $this->assertSame(['registered', 'paid', $second], [SeminarRegistration::sole()->status, SeminarRegistration::sole()->payment_status, SeminarRegistration::sole()->ticket_ref]);
    }

    public function test_a_lost_dispute_on_an_earlier_sale_marks_only_that_sale(): void
    {
        $seminar = $this->seminar();
        $buyer = $this->person('Buyer');
        $first = $this->paid($seminar, $buyer)->ticket_ref;
        $this->seminars->unregister($seminar, $buyer);
        $this->seminars->applyTicketEvent('ticket.refunded', $first, 20000, 'ZAR', ['refunded_total_cents' => 20000, 'refund_key' => 'full']);
        $this->paid($seminar, $buyer);

        $this->assertSame('applied', $this->seminars->applyTicketEvent('ticket.dispute_resolved', $first, 20000, 'ZAR', ['outcome' => 'lost']));
        $this->assertSame(SeminarTicketSale::CHARGEBACK, SeminarTicketSale::where('ticket_ref', $first)->value('state'));
        $this->assertSame(0, DB::table('seminar_refund_lines')->where('reason', 'chargeback')->count(), 'nothing was left to take back');
        $this->assertSame('paid', SeminarRegistration::sole()->payment_status);
    }

    // ------------------------------------------------------------------------------------------------- when Finance is down

    public function test_a_host_refund_that_finance_cannot_take_is_not_left_pending(): void
    {
        $seminar = $this->seminar();
        $reg = $this->paid($seminar, $this->person('Buyer'));
        $this->financeDown = ['refund'];

        $this->assertSame('Payments are unavailable right now. Nothing was charged.', $this->refusal(fn () => $this->seminars->hostRefund($seminar, $reg, 5000)));
        $this->assertNull($reg->fresh()->refund_pending_cents);
        $this->assertSame(1, (int) $reg->fresh()->refund_seq);
    }

    public function test_cancelling_releases_a_place_being_paid_for_even_when_finance_cannot_be_told(): void
    {
        $seminar = $this->seminar();
        $this->seminars->startCheckout($seminar, $this->person('Buyer'));
        $this->financeDown = ['cancel'];

        $this->seminars->cancel($seminar);

        $reg = SeminarRegistration::sole();
        $this->assertSame([SeminarRegistration::CANCELLED, 'free', null, null], [$reg->status, $reg->payment_status, $reg->hold_expires_at, $reg->checkout_url]);
    }

    public function test_an_expired_hold_is_released_even_when_finance_cannot_be_told(): void
    {
        $seminar = $this->seminar();
        $this->seminars->startCheckout($seminar, $this->person('Buyer'));
        SeminarRegistration::query()->update(['hold_expires_at' => now()->subMinute()]);
        $this->financeDown = ['cancel'];

        $this->assertSame(1, $this->seminars->expireHolds());
        $this->assertSame([SeminarRegistration::CANCELLED, 'free'], [SeminarRegistration::sole()->status, SeminarRegistration::sole()->payment_status]);
    }

    // ------------------------------------------------------------------------------------------------- moderation

    public function test_removing_twice_does_nothing_the_second_time_and_an_appeal_is_decided_once(): void
    {
        $host = $this->person('Host');
        $seminar = $this->seminar($host, null);
        $first = $this->person('First moderator');
        $second = $this->person('Second moderator');
        foreach ([$first, $second] as $m) {
            $m->forceFill(['is_moderator' => true, 'two_factor_secret' => encrypt('s'), 'two_factor_confirmed_at' => now()])->save();
        }

        $this->seminars->removeByModerator($seminar, $first, 'Misleading.');
        $this->seminars->removeByModerator($seminar->fresh(), $first, 'Again.');
        $this->assertSame(1, ModerationAction::where('action', ModerationAction::SEMINAR_REMOVED)->count());
        $this->assertSame('Misleading.', $seminar->fresh()->removed_reason);

        $appeal = $this->seminars->appealRemoval($seminar->fresh(), $host, 'It was accurate.');
        $this->seminars->decideRemovalAppeal($appeal, $second, false, 'Upheld.');
        $this->assertSame('This appeal has already been decided.', $this->refusal(fn () => $this->seminars->decideRemovalAppeal($appeal, $second, true, 'Changed my mind.')));
        $this->assertSame(SeminarRemovalAppeal::DENIED, $appeal->fresh()->status);
    }
}
