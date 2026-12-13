<?php

namespace Tests\Feature\CommandsActions;

use App\Models\LicenceAssignment;
use App\Models\LicenceBatch;
use App\Models\Team;
use App\Models\TeamLicence;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Refactoring Phase 5d: pins licence:report as it is today: which companies are listed and in what order, every column of the table,
 * the JSON keys and values, the --team and --problems filters, the closing count line, and the one row it does write (a missing
 * team_licences row is created by the ledger it reads).
 */
class LicenceReportPinTest extends TestCase
{
    use RefreshDatabase;

    private const HEADERS = ['Company', 'Free', 'Paid', 'Cap', 'People', 'Held', 'Avail', 'Over', 'Act', 'Grace', 'Pend', 'Lapsed', 'Rel', 'Grace until', 'Free until'];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Carbon::setTestNow('2026-12-10 10:00:00');
        config(['licensing.included_seats' => 1, 'licensing.pending_invitations_reserve_a_seat' => true]);
    }

    private function company(string $name): Team
    {
        $owner = User::factory()->create();
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false, 'name' => $name]);
        $owner->forceFill(['current_team_id' => $team->id])->save();

        return $team;
    }

    private function member(Team $team): User
    {
        $user = User::factory()->create();
        $team->users()->attach($user, ['role' => 'member']);

        return $user;
    }

    private function batch(Team $team, string $status, int $quantity, array $dates = []): LicenceBatch
    {
        $batch = new LicenceBatch(['team_id' => $team->id, 'quantity' => $quantity, 'interval' => 'month', 'unit_price_minor' => 9900, 'total_minor' => 9900 * $quantity, 'currency' => 'ZAR']);
        $batch->forceFill(['status' => $status] + $dates)->save();

        return $batch;
    }

    /** @return list<array<string, mixed>> */
    private function jsonRows(array $options = []): array
    {
        Artisan::call('licence:report', $options + ['--json' => true]);

        return json_decode(Artisan::output(), true);
    }

    /** One company with something in every column. */
    private function busyCompany(): Team
    {
        $team = $this->company('Busy Co');
        $this->batch($team, LicenceBatch::ACTIVE, 2, ['period_end' => now()->addDays(20)]);
        $this->batch($team, LicenceBatch::GRACE, 1, ['grace_until' => now()->addDays(5)]);
        $this->batch($team, LicenceBatch::PENDING, 3);
        $lapsed = $this->member($team);
        $released = $this->member($team);
        $this->member($team);
        LicenceAssignment::create(['team_id' => $team->id, 'user_id' => $lapsed->id, 'state' => LicenceAssignment::LAPSED]);
        LicenceAssignment::create(['team_id' => $team->id, 'user_id' => $released->id, 'state' => LicenceAssignment::RELEASED]);
        TeamLicence::create(['team_id' => $team->id, 'payment_status' => 'past_due', 'grace_until' => now()->addDays(7)]);
        $team->teamInvitations()->create(['email' => 'held@infodot.co.za', 'role' => 'member']);

        return $team;
    }

    public function test_an_empty_platform_reports_no_companies(): void
    {
        $this->artisan('licence:report')
            ->expectsTable(self::HEADERS, [])
            ->expectsOutput('0 company(ies).')
            ->assertExitCode(0);

        $this->assertSame([], $this->jsonRows());
    }

    public function test_personal_workspaces_are_never_listed(): void
    {
        $person = User::factory()->create();
        Team::factory()->create(['user_id' => $person->id, 'personal_team' => true, 'name' => 'Just Me']);

        $this->artisan('licence:report')->doesntExpectOutputToContain('Just Me')->expectsOutput('0 company(ies).')->assertExitCode(0);
    }

    public function test_the_table_shows_every_column_for_each_company_in_id_order(): void
    {
        $this->company('Quiet Co');
        $this->busyCompany();

        $this->artisan('licence:report')
            ->expectsTable(self::HEADERS, [
                ['Quiet Co', 1, 0, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, '-', '-'],
                ['Busy Co', 1, 3, 4, 4, 1, 0, 0, 1, 1, 1, 1, 1, '2026-12-17', '-'],
            ])
            ->expectsOutput('2 company(ies).')
            ->assertExitCode(0);
    }

    public function test_the_json_output_has_these_keys_in_this_order(): void
    {
        $team = $this->busyCompany();

        $this->assertSame([[
            'company' => 'Busy Co', 'uuid' => (string) $team->uuid, 'free' => 1, 'paid' => 3, 'capacity' => 4, 'people' => 4,
            'reserved' => 1, 'available' => 0, 'over_by' => 0,
            'batches_active' => 1, 'batches_grace' => 1, 'batches_pending' => 1, 'lapsed' => 1, 'released' => 1,
            'grace_until' => '2026-12-17', 'grandfathered_until' => null, 'licensed' => 2, 'needs_attention' => true,
        ]], $this->jsonRows());
    }

    public function test_json_output_is_pretty_printed_with_unescaped_slashes_and_no_count_line(): void
    {
        $this->company('Slash/Works');

        Artisan::call('licence:report', ['--json' => true]);
        $out = Artisan::output();

        $this->assertStringContainsString('"company": "Slash/Works"', $out);
        $this->assertStringContainsString("[\n    {\n", $out);
        $this->assertStringNotContainsString('company(ies)', $out);
    }

    public function test_the_free_until_column_shows_the_grandfathering_date(): void
    {
        $team = $this->company('Old Co');
        TeamLicence::create(['team_id' => $team->id, 'included_seats' => 3, 'payment_status' => 'free', 'grandfathered_until' => now()->addMonths(2)]);

        $this->artisan('licence:report')
            ->expectsTable(self::HEADERS, [['Old Co', 3, 0, 3, 1, 0, 2, 0, 0, 0, 0, 0, 0, '-', '2027-02-10']])
            ->assertExitCode(0);

        $row = $this->jsonRows()[0];
        $this->assertSame('2027-02-10', $row['grandfathered_until']);
        $this->assertFalse($row['needs_attention'], 'Grandfathering alone does not need a person.');
    }

    public function test_each_reason_for_attention_is_counted_and_only_those_companies_are_listed_with_problems(): void
    {
        $this->company('Fine Co');
        $over = $this->company('Over Co');
        $this->member($over);
        $grace = $this->company('Grace Batch Co');
        $this->batch($grace, LicenceBatch::GRACE, 1, ['grace_until' => now()->addDays(3)]);
        $refunded = $this->company('Refunded Co');
        $this->batch($refunded, LicenceBatch::REFUNDED, 1, ['grace_until' => now()->addDays(3)]);
        $licenceGrace = $this->company('Licence Grace Co');
        TeamLicence::create(['team_id' => $licenceGrace->id, 'payment_status' => 'past_due', 'grace_until' => now()->addDays(2)]);
        $lapsed = $this->company('Lapsed Co');
        $this->batch($lapsed, LicenceBatch::ACTIVE, 1, ['period_end' => now()->addDays(10)]);
        $gone = $this->member($lapsed);
        LicenceAssignment::create(['team_id' => $lapsed->id, 'user_id' => $gone->id, 'state' => LicenceAssignment::LAPSED]);
        $pendingOnly = $this->company('Pending Co');
        $this->batch($pendingOnly, LicenceBatch::PENDING, 2);
        $released = $this->company('Released Co');
        $this->batch($released, LicenceBatch::ACTIVE, 1, ['period_end' => now()->addDays(10)]);
        $let = $this->member($released);
        LicenceAssignment::create(['team_id' => $released->id, 'user_id' => $let->id, 'state' => LicenceAssignment::RELEASED]);

        $all = collect($this->jsonRows())->pluck('needs_attention', 'company')->all();
        $this->assertSame([
            'Fine Co' => false, 'Over Co' => true, 'Grace Batch Co' => true, 'Refunded Co' => true, 'Licence Grace Co' => true,
            'Lapsed Co' => true, 'Pending Co' => false, 'Released Co' => false,
        ], $all);

        $this->assertSame(['Over Co', 'Grace Batch Co', 'Refunded Co', 'Licence Grace Co', 'Lapsed Co'], array_column($this->jsonRows(['--problems' => true]), 'company'));

        $this->artisan('licence:report', ['--problems' => true])->expectsOutput('5 company(ies).')->assertExitCode(0);
    }

    public function test_over_capacity_shows_how_far_over(): void
    {
        $team = $this->company('Crowded Co');
        $this->member($team);
        $this->member($team);

        $this->artisan('licence:report')
            ->expectsTable(self::HEADERS, [['Crowded Co', 1, 0, 1, 3, 0, 0, 2, 0, 0, 0, 0, 0, '-', '-']])
            ->assertExitCode(0);
    }

    public function test_an_expired_active_batch_is_counted_as_active_but_adds_no_paid_licences(): void
    {
        $team = $this->company('Stale Co');
        $this->batch($team, LicenceBatch::ACTIVE, 4, ['period_end' => now()->subDays(2)]);
        $this->batch($team, LicenceBatch::ENDED, 2, ['period_end' => now()->subMonth()]);

        $row = $this->jsonRows()[0];
        $this->assertSame([0, 1, 1, 0, 0], [$row['paid'], $row['capacity'], $row['batches_active'], $row['batches_grace'], $row['batches_pending']]);
    }

    public function test_one_company_can_be_chosen_by_uuid_in_any_case(): void
    {
        $this->company('First Co');
        $second = $this->company('Second Co');

        $this->assertSame(['Second Co'], array_column($this->jsonRows(['--team' => strtoupper((string) $second->uuid)]), 'company'));

        $this->artisan('licence:report', ['--team' => (string) $second->uuid])
            ->expectsTable(self::HEADERS, [['Second Co', 1, 0, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, '-', '-']])
            ->expectsOutput('1 company(ies).')
            ->assertExitCode(0);
    }

    public function test_an_unknown_uuid_lists_nothing_and_still_succeeds(): void
    {
        $this->company('First Co');

        $this->artisan('licence:report', ['--team' => '00000000-0000-0000-0000-000000000000'])
            ->expectsOutput('0 company(ies).')
            ->assertExitCode(0);
    }

    public function test_team_and_problems_combine(): void
    {
        $fine = $this->company('Fine Co');
        $over = $this->company('Over Co');
        $this->member($over);

        $this->assertSame([], $this->jsonRows(['--team' => (string) $fine->uuid, '--problems' => true]));
        $this->assertSame(['Over Co'], array_column($this->jsonRows(['--team' => (string) $over->uuid, '--problems' => true]), 'company'));
    }

    /** Defect fix: the report says it changes nothing, so it no longer creates a missing licence row either. */
    public function test_the_report_changes_nothing_even_for_a_company_with_no_licence_row(): void
    {
        $team = $this->company('No Row Co');
        $this->assertSame(0, TeamLicence::where('team_id', $team->id)->count());

        $this->assertSame(['No Row Co'], array_column($this->jsonRows(['--team' => (string) $team->uuid]), 'company'));
        $this->artisan('licence:report')->assertExitCode(0);

        $this->assertSame(0, TeamLicence::where('team_id', $team->id)->count());
        $this->assertSame([0, 0], [LicenceBatch::count(), LicenceAssignment::count()]);
    }
}
