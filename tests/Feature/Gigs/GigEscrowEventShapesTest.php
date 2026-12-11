<?php

namespace Tests\Feature\Gigs;

use App\Services\Earn\PartnerProgramme;
use App\Services\Gigs\GigBoard;
use App\Support\Knowledge\Signature;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Refactoring Phase 3a: what the gig escrow endpoint accepts, refuses and passes on, pinned before the controller is
 * broken into steps. The board and the partner programme are stand-ins here: this is about the controller's checks.
 */
class GigEscrowEventShapesTest extends TestCase
{
    private const SECRET = 'gig-escrow-shapes-secret';

    protected function setUp(): void
    {
        parent::setUp();
        config(['gigs.payments.secret' => self::SECRET]);
        Cache::flush();
    }

    private function postSigned(string $body, string $secret = self::SECRET): TestResponse
    {
        $headers = Signature::headers($secret, $body);

        return $this->call('POST', '/api/finance/gig-escrow-events', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_INFODOT_TIMESTAMP' => $headers[Signature::TIMESTAMP_HEADER],
            'HTTP_X_INFODOT_SIGNATURE' => $headers[Signature::SIGNATURE_HEADER],
        ], $body);
    }

    /** @param array<string, mixed> $event */
    private function send(array $event): TestResponse
    {
        return $this->postSigned((string) json_encode($event));
    }

    private function nothingIsPassedOn(): void
    {
        $this->mock(GigBoard::class, fn (MockInterface $m) => $m->shouldNotReceive('paymentEvent'));
        $this->mock(PartnerProgramme::class, fn (MockInterface $m) => $m->shouldNotReceive('payoutEvent'));
    }

    public function test_a_wrong_signature_is_refused_and_nothing_is_passed_on(): void
    {
        $this->nothingIsPassedOn();
        $body = (string) json_encode(['event_id' => (string) Str::uuid(), 'type' => 'charge.paid', 'gig_ref' => (string) Str::uuid(), 'amount_cents' => 100]);

        $this->postSigned($body, 'someone-else')->assertStatus(401)->assertExactJson(['error' => 'invalid_request']);
    }

    public function test_with_no_secret_set_every_event_is_refused(): void
    {
        $this->nothingIsPassedOn();
        $body = (string) json_encode(['event_id' => (string) Str::uuid(), 'type' => 'charge.paid', 'gig_ref' => (string) Str::uuid(), 'amount_cents' => 100]);
        $headers = Signature::headers(self::SECRET, $body);
        config(['gigs.payments.secret' => '']);

        $this->call('POST', '/api/finance/gig-escrow-events', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_INFODOT_TIMESTAMP' => $headers[Signature::TIMESTAMP_HEADER],
            'HTTP_X_INFODOT_SIGNATURE' => $headers[Signature::SIGNATURE_HEADER],
        ], $body)->assertStatus(401);
    }

    /** @return array<string, array{0: array<string, mixed>|null}> */
    public static function badGigEvents(): array
    {
        $ok = ['event_id' => '0b6f1f86-8c6e-4f5e-9f36-2d4f0b1d6a11', 'type' => 'charge.paid', 'gig_ref' => '5d1b7a3c-2e4f-4a6b-8c9d-0e1f2a3b4c5d', 'amount_cents' => 100];

        return [
            'not an object' => [null],
            'no event id' => [array_diff_key($ok, ['event_id' => 1])],
            'event id not a uuid' => [['event_id' => 'evt_1'] + $ok],
            'event id a number' => [['event_id' => 12] + $ok],
            'unknown type' => [['type' => 'charge.refunded'] + $ok],
            'no type' => [array_diff_key($ok, ['type' => 1])],
            'no gig ref' => [array_diff_key($ok, ['gig_ref' => 1])],
            'gig ref not a uuid' => [['gig_ref' => 'gig-1'] + $ok],
            'amount not a whole number' => [['amount_cents' => '100'] + $ok],
            'amount a fraction' => [['amount_cents' => 1.5] + $ok],
            'key not a string' => [['key' => 7] + $ok],
        ];
    }

    /** @param array<string, mixed>|null $event */
    #[DataProvider('badGigEvents')]
    public function test_a_gig_event_of_the_wrong_shape_is_refused_and_nothing_is_passed_on(?array $event): void
    {
        $this->nothingIsPassedOn();

        $this->postSigned($event === null ? 'not json' : (string) json_encode($event))->assertStatus(422)->assertExactJson(['error' => 'invalid_event']);
    }

    public function test_a_gig_event_reaches_the_board_with_its_references_in_lower_case_and_its_amount_and_key(): void
    {
        $event = (string) Str::uuid();
        $gig = (string) Str::uuid();
        $this->mock(GigBoard::class, fn (MockInterface $m) => $m->shouldReceive('paymentEvent')->once()
            ->with(['event_id' => $event, 'type' => 'release.succeeded', 'gig_ref' => $gig, 'amount_cents' => 4200, 'key' => 'k-1'])->andReturn('released'));

        $this->send(['event_id' => strtoupper($event), 'type' => 'release.succeeded', 'gig_ref' => strtoupper($gig), 'amount_cents' => 4200, 'key' => 'k-1'])
            ->assertOk()->assertExactJson(['ok' => true, 'outcome' => 'released']);
    }

    public function test_a_gig_event_without_an_amount_or_key_is_passed_on_as_zero_and_null(): void
    {
        $event = (string) Str::uuid();
        $gig = (string) Str::uuid();
        $this->mock(GigBoard::class, fn (MockInterface $m) => $m->shouldReceive('paymentEvent')->once()
            ->with(['event_id' => $event, 'type' => 'charge.failed', 'gig_ref' => $gig, 'amount_cents' => 0, 'key' => null])->andReturn('noted'));

        $this->send(['event_id' => $event, 'type' => 'charge.failed', 'gig_ref' => $gig])->assertOk()->assertExactJson(['ok' => true, 'outcome' => 'noted']);
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function badPayoutEvents(): array
    {
        $ok = ['event_id' => '0b6f1f86-8c6e-4f5e-9f36-2d4f0b1d6a11', 'type' => 'payout.succeeded', 'payout_ref' => '5d1b7a3c-2e4f-4a6b-8c9d-0e1f2a3b4c5d'];

        return [
            'no event id' => [array_diff_key($ok, ['event_id' => 1])],
            'event id not a uuid' => [['event_id' => 'evt_1'] + $ok],
            'no payout ref' => [array_diff_key($ok, ['payout_ref' => 1])],
            'payout ref not a uuid' => [['payout_ref' => 'pay-1'] + $ok],
            'payout ref a number' => [['payout_ref' => 5] + $ok],
        ];
    }

    /** @param array<string, mixed> $event */
    #[DataProvider('badPayoutEvents')]
    public function test_a_payout_event_of_the_wrong_shape_is_refused_and_nothing_is_passed_on(array $event): void
    {
        $this->nothingIsPassedOn();

        $this->send($event)->assertStatus(422)->assertExactJson(['error' => 'invalid_event']);
    }

    public function test_a_payout_event_goes_to_the_partner_programme_once_and_a_resend_is_a_duplicate(): void
    {
        $event = (string) Str::uuid();
        $payout = (string) Str::uuid();
        $this->mock(GigBoard::class, fn (MockInterface $m) => $m->shouldNotReceive('paymentEvent'));
        $this->mock(PartnerProgramme::class, fn (MockInterface $m) => $m->shouldReceive('payoutEvent')->once()->with('payout.failed', $payout)->andReturn('failed'));
        $body = ['event_id' => strtoupper($event), 'type' => 'payout.failed', 'payout_ref' => strtoupper($payout)];

        $this->send($body)->assertOk()->assertExactJson(['ok' => true, 'outcome' => 'failed']);
        $this->send(['event_id' => $event] + $body)->assertOk()->assertExactJson(['ok' => true, 'outcome' => 'duplicate']);
    }

    public function test_a_payout_event_needs_no_gig_ref_and_ignores_one_that_is_sent(): void
    {
        $payout = (string) Str::uuid();
        $this->mock(GigBoard::class, fn (MockInterface $m) => $m->shouldNotReceive('paymentEvent'));
        $this->mock(PartnerProgramme::class, fn (MockInterface $m) => $m->shouldReceive('payoutEvent')->once()->with('payout.succeeded', $payout)->andReturn('paid'));

        $this->send(['event_id' => (string) Str::uuid(), 'type' => 'payout.succeeded', 'payout_ref' => $payout, 'gig_ref' => 'not-a-uuid', 'amount_cents' => 'x'])
            ->assertOk()->assertExactJson(['ok' => true, 'outcome' => 'paid']);
    }
}
