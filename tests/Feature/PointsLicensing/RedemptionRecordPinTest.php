<?php

namespace Tests\Feature\PointsLicensing;

use App\Models\User;
use App\Services\Points\PointsClient;
use App\Services\Points\RedemptionRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Points\FakesDopemine;
use Tests\TestCase;

/**
 * Refactoring Phase 5c: pins RedemptionRecord, the read-only row of a person's redemption history: its statuses, the label shown for each
 * status, the values it carries, and how the points client turns the service's rows into records (and which rows it drops).
 */
class RedemptionRecordPinTest extends TestCase
{
    use FakesDopemine;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->fakeDopemine();
    }

    /** @param  list<array<string, mixed>>  $rows @return list<RedemptionRecord> */
    private function historyOf(array $rows): array
    {
        $this->upstream['GET /api/points/redemptions'] = Http::response($rows);

        return app(PointsClient::class)->redemptions(User::factory()->create());
    }

    /** @return array<string, mixed> */
    private function row(array $over = []): array
    {
        return $over + [
            'redemption_id' => 'r-1', 'reward' => ['name' => 'R50 billing credit', 'kind' => 'billing_credit'], 'points_spent' => 20, 'status' => 'fulfilled',
            'requested_at' => '2026-10-21T10:00:00+00:00', 'resolved_at' => '2026-10-22T08:30:00+00:00', 'points_returned' => false, 'message' => 'Applied to your invoice.',
        ];
    }

    public function test_the_four_statuses_are_fixed_and_in_this_order(): void
    {
        $this->assertSame(['pending', 'fulfilled', 'failed', 'cancelled'], RedemptionRecord::STATUSES);
    }

    public function test_every_known_status_has_its_own_label(): void
    {
        $this->assertSame('Pending', RedemptionRecord::statusLabel('pending'));
        $this->assertSame('Fulfilled', RedemptionRecord::statusLabel('fulfilled'));
        $this->assertSame('Did not go through', RedemptionRecord::statusLabel('failed'));
        $this->assertSame('Cancelled', RedemptionRecord::statusLabel('cancelled'));
    }

    public function test_an_unknown_status_is_shown_with_only_its_first_letter_raised(): void
    {
        $this->assertSame('Mystery', RedemptionRecord::statusLabel('mystery'));
        $this->assertSame('On_hold', RedemptionRecord::statusLabel('on_hold'));
        $this->assertSame('', RedemptionRecord::statusLabel(''));
        $this->assertSame('PENDING', RedemptionRecord::statusLabel('PENDING'), 'The match is case sensitive: an upper-case status is not the known one.');
    }

    public function test_the_constructor_keeps_every_value_as_given(): void
    {
        $requested = Carbon::parse('2026-10-21T10:00:00Z');
        $record = new RedemptionRecord('r-9', 'Extra storage', 'capacity', 40, 'cancelled', $requested, null, true, null);

        $this->assertSame('r-9', $record->redemptionId);
        $this->assertSame('Extra storage', $record->rewardName);
        $this->assertSame('capacity', $record->rewardKind);
        $this->assertSame(40, $record->pointsSpent);
        $this->assertSame('cancelled', $record->status);
        $this->assertSame($requested, $record->requestedAt);
        $this->assertNull($record->resolvedAt);
        $this->assertTrue($record->pointsReturned);
        $this->assertNull($record->message);
    }

    public function test_a_full_row_from_the_service_becomes_a_record_with_parsed_dates(): void
    {
        [$record] = $this->historyOf([$this->row()]);

        $this->assertInstanceOf(RedemptionRecord::class, $record);
        $this->assertSame(['r-1', 'R50 billing credit', 'billing_credit', 20, 'fulfilled'], [$record->redemptionId, $record->rewardName, $record->rewardKind, $record->pointsSpent, $record->status]);
        $this->assertSame('2026-10-21T10:00:00+00:00', $record->requestedAt->toIso8601String());
        $this->assertSame('2026-10-22T08:30:00+00:00', $record->resolvedAt?->toIso8601String());
        $this->assertFalse($record->pointsReturned);
        $this->assertSame('Applied to your invoice.', $record->message);
    }

    public function test_optional_fields_fall_back_rather_than_drop_the_row(): void
    {
        [$record] = $this->historyOf([$this->row(['reward' => ['name' => 'Sticker pack'], 'resolved_at' => 123, 'points_returned' => 'true', 'message' => ''])]);

        $this->assertSame('', $record->rewardKind, 'A missing reward kind becomes an empty string.');
        $this->assertNull($record->resolvedAt, 'A resolved date that is not a string is read as none.');
        $this->assertFalse($record->pointsReturned, 'Only a real boolean true counts as points returned.');
        $this->assertNull($record->message, 'An empty message is read as none.');
    }

    public function test_rows_not_in_the_documented_shape_are_skipped_and_the_rest_kept_in_order(): void
    {
        $rows = $this->historyOf([
            $this->row(['redemption_id' => 'keep-1']),
            $this->row(['redemption_id' => 7]),
            $this->row(['reward' => 'R50']),
            $this->row(['reward' => ['kind' => 'capacity']]),
            $this->row(['points_spent' => '20']),
            $this->row(['status' => 'refunded']),
            $this->row(['requested_at' => null]),
            $this->row(['requested_at' => 'not a date at all']),
            'not an array',
            $this->row(['redemption_id' => 'keep-2', 'status' => 'pending']),
        ]);

        $this->assertSame(['keep-1', 'keep-2'], array_map(fn (RedemptionRecord $r) => $r->redemptionId, $rows));
    }

    public function test_every_documented_status_is_accepted_from_the_service(): void
    {
        $rows = $this->historyOf(array_map(fn (string $s) => $this->row(['redemption_id' => $s, 'status' => $s]), RedemptionRecord::STATUSES));

        $this->assertSame(RedemptionRecord::STATUSES, array_map(fn (RedemptionRecord $r) => $r->status, $rows));
        $this->assertSame(['Pending', 'Fulfilled', 'Did not go through', 'Cancelled'], array_map(fn (RedemptionRecord $r) => RedemptionRecord::statusLabel($r->status), $rows));
    }
}
