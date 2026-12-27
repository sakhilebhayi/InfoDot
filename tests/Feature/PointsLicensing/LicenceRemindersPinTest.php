<?php

namespace Tests\Feature\PointsLicensing;

use App\Mail\LicenceNotice;
use App\Models\LicenceAssignment;
use App\Models\LicenceBatch;
use App\Models\LicenceNoticeSent;
use App\Models\PlatformCatalogueEvent;
use App\Models\Team;
use App\Models\TeamLicence;
use App\Models\TeamLicenceEvent;
use App\Models\User;
use App\Services\Commercial\BillingTestRecipients;
use App\Services\Commercial\CommercialMode;
use App\Services\Licensing\LicenceReminders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Mockery;
use RuntimeException;
use Tests\Concerns\SellsInLiveMode;
use Tests\TestCase;

/**
 * Refactoring Phase 5c: pins LicenceReminders: which companies get which reminder on which day (renewal, failed or refunded payment,
 * shortfall, end of the transition period), the exact heading and lines, who receives each, the reference recorded so a reminder is never sent
 * twice, and the cases that send nothing (outside the window, already sent, held before live, nobody reachable).
 */
class LicenceRemindersPinTest extends TestCase
{
    use RefreshDatabase;
    use SellsInLiveMode;

    private const NOW = '2026-12-12 10:00:00';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(Carbon::parse(self::NOW));
        $this->goLive();
        config([
            'licensing.included_seats' => 1, 'licensing.grace_days' => 14, 'licensing.grandfather_days' => 90,
            'licensing.price.amount_minor_units' => 9900, 'licensing.price.annual_amount_minor_units' => 99000, 'licensing.price.currency' => 'ZAR',
            'licensing.price.bands' => [['up_to' => null, 'percent' => 100]],
            'licensing.reminders.renewal_days' => ['month' => [3], 'year' => [30, 7]],
            'licensing.reminders.grace_days_left' => [14, 7, 1],
            'licensing.reminders.grandfather_offsets' => [0, 30, 60, 80, 89],
        ]);
    }

    /** @return array{renewal: int, payment: int, shortfall: int, grandfather: int} */
    private function remind(): array
    {
        return app(LicenceReminders::class)->run();
    }

    private function only(string $kind, int $count = 1): array
    {
        return ['renewal' => 0, 'payment' => 0, 'shortfall' => 0, 'grandfather' => 0, $kind => $count];
    }

    private function person(array $attributes = []): User
    {
        return User::factory()->create($attributes + ['email_verified_at' => now()]);
    }

    private function company(string $name = 'Northwind Freight', array $owner = []): Team
    {
        $user = $this->person($owner);

        return Team::factory()->create(['user_id' => $user->id, 'personal_team' => false, 'name' => $name]);
    }

    private function memberOf(Team $team, string $role = 'member', array $attributes = []): User
    {
        $user = $this->person($attributes);
        $team->users()->attach($user, ['role' => $role]);
        $team->unsetRelation('users');

        return $user;
    }

    private function batch(Team $team, string $status, int $quantity, array $values = []): LicenceBatch
    {
        $batch = LicenceBatch::create(['team_id' => $team->id, 'quantity' => $quantity, 'interval' => $values['interval'] ?? 'month', 'unit_price_minor' => 9900, 'total_minor' => $values['total_minor'] ?? 9900 * $quantity, 'currency' => 'ZAR']);
        $batch->forceFill(['status' => $status] + array_diff_key($values, ['interval' => 1, 'total_minor' => 1]))->save();

        return $batch->fresh();
    }

    private function at(string $when): Carbon
    {
        return Carbon::parse($when);
    }

    /** Back to preparation mode, the way an administrator's change is recorded: a newer audit row. */
    private function backToPreparation(): void
    {
        PlatformCatalogueEvent::create([
            'actor_id' => null, 'subject_type' => CommercialMode::SUBJECT, 'subject_key' => 'mode', 'type' => 'mode_changed',
            'before' => ['mode' => CommercialMode::LIVE], 'after' => ['mode' => CommercialMode::PREPARATION], 'reason' => 'Pin test: before live.', 'created_at' => now(),
        ]);
    }

    /** @return list<LicenceNotice> */
    private function notices(): array
    {
        return Mail::sent(LicenceNotice::class)->all();
    }

    // ---------------------------------------------------------------- renewals

    public function test_a_monthly_renewal_three_days_out_goes_to_the_owner_with_the_price_and_is_recorded(): void
    {
        $team = $this->company();
        $admin = $this->memberOf($team, 'admin');
        $batch = $this->batch($team, LicenceBatch::ACTIVE, 1, ['period_end' => $this->at('2026-12-15 10:00:00')]);

        $this->assertSame($this->only('renewal'), $this->remind());

        Mail::assertSent(LicenceNotice::class, 1);
        Mail::assertSent(LicenceNotice::class, fn (LicenceNotice $m) => $m->hasTo($team->owner->email) && $m->heading === 'Your licences renew soon'
            && $m->lines === ['1 licence renews on 15 December 2026 (99.00 ZAR excluding VAT).', 'Nothing needs to be done to keep them.']);
        Mail::assertNotSent(LicenceNotice::class, fn (LicenceNotice $m) => $m->hasTo($admin->email));

        $row = LicenceNoticeSent::sole();
        $this->assertSame([$team->id, 'renewal', "batch{$batch->id}:20261215:3"], [(int) $row->team_id, $row->kind, $row->ref]);
        $event = TeamLicenceEvent::where('type', 'reminder_sent')->sole();
        $this->assertSame(['renewal', ['ref' => "batch{$batch->id}:20261215:3"], null], [$event->subject, $event->details, $event->actor_id]);

        $this->assertSame($this->only('renewal', 0), $this->remind(), 'A second run sends nothing.');
        Mail::assertSent(LicenceNotice::class, 1);
    }

    public function test_a_renewal_with_a_scheduled_reduction_drops_the_price_and_says_the_new_quantity(): void
    {
        $team = $this->company();
        $this->batch($team, LicenceBatch::ACTIVE, 3, ['period_end' => $this->at('2026-12-14 10:00:00'), 'quantity_next' => 1, 'total_minor' => 1234500]);

        $this->remind();

        Mail::assertSent(LicenceNotice::class, fn (LicenceNotice $m) => $m->lines === ['3 licences renew on 14 December 2026.', 'You asked for this purchase to renew with 1 licence instead.']);
    }

    public function test_a_large_renewal_price_is_written_with_a_space_between_thousands(): void
    {
        $team = $this->company();
        $this->batch($team, LicenceBatch::ACTIVE, 2, ['period_end' => $this->at('2026-12-13 10:00:00'), 'total_minor' => 1234500]);

        $this->remind();

        Mail::assertSent(LicenceNotice::class, fn (LicenceNotice $m) => $m->lines[0] === '2 licences renew on 13 December 2026 (12 345.00 ZAR excluding VAT).');
    }

    public function test_the_monthly_window_opens_at_exactly_three_days_left_counted_up_to_whole_days(): void
    {
        $team = $this->company();
        $this->batch($team, LicenceBatch::ACTIVE, 1, ['period_end' => $this->at(self::NOW)->addDays(3)->addSecond()]);

        $this->assertSame(0, $this->remind()['renewal'], 'Three days and one second rounds up to four: outside the window.');
        $this->travel(1)->seconds();
        $this->assertSame(1, $this->remind()['renewal']);
    }

    public function test_annual_renewals_use_the_30_and_7_day_buckets_and_a_late_run_sends_only_the_current_one(): void
    {
        $team = $this->company();
        $batch = $this->batch($team, LicenceBatch::ACTIVE, 1, ['interval' => 'year', 'period_end' => $this->at('2027-01-01 10:00:00')]);

        $this->assertSame(1, $this->remind()['renewal'], '20 days left is inside the 30 day bucket.');
        $this->travel(14)->days();
        $this->assertSame(1, $this->remind()['renewal'], '6 days left is the 7 day bucket.');
        $this->travel(1)->days();
        $this->assertSame(0, $this->remind()['renewal']);
        $this->assertSame(["batch{$batch->id}:20270101:30", "batch{$batch->id}:20270101:7"], LicenceNoticeSent::orderBy('id')->pluck('ref')->all());
    }

    public function test_renewals_that_are_cancelled_not_active_ended_or_have_no_window_are_not_reminded(): void
    {
        $soon = ['period_end' => $this->at('2026-12-14 10:00:00')];
        $this->batch($this->company('Cancelled'), LicenceBatch::ACTIVE, 1, $soon + ['cancelled_at' => now()]);
        $this->batch($this->company('Grace'), LicenceBatch::GRACE, 1, $soon);
        $this->batch($this->company('Pending'), LicenceBatch::PENDING, 1, $soon);
        $this->batch($this->company('Past'), LicenceBatch::ACTIVE, 1, ['period_end' => $this->at('2026-12-12 09:00:00')]);
        $this->batch($this->company('No end'), LicenceBatch::ACTIVE, 1);
        $this->batch($this->company('Weekly'), LicenceBatch::ACTIVE, 1, $soon + ['interval' => 'week']);

        $this->assertSame($this->only('renewal', 0), $this->remind());
        Mail::assertNothingSent();
        $this->assertSame(0, LicenceNoticeSent::count());
    }

    // ---------------------------------------------------------------- failed and refunded payments

    public function test_a_failed_payment_goes_to_the_owner_and_administrators_with_the_exact_lines(): void
    {
        $team = $this->company();
        $admin = $this->memberOf($team, 'admin');
        $member = $this->memberOf($team);
        $manager = $this->memberOf($team, 'manager');
        $batch = $this->batch($team, LicenceBatch::GRACE, 2, ['grace_until' => $this->at('2026-12-26 10:00:00')]);

        $this->assertSame($this->only('payment'), $this->remind());

        $lines = [
            'The payment for 2 licences did not go through.',
            "The licences keep working until 26 December 2026. After that, the people beyond your licences lose access to Northwind Freight's platforms. The owner and administrators never do, and nothing is deleted.",
            'Update the payment with the payment service, or buy the licences again, to keep everyone covered.',
        ];
        foreach ([$team->owner, $admin] as $to) {
            Mail::assertSent(LicenceNotice::class, fn (LicenceNotice $m) => $m->hasTo($to->email) && $m->heading === 'A licence payment failed' && $m->lines === $lines);
        }
        Mail::assertSent(LicenceNotice::class, 2);
        Mail::assertNotSent(LicenceNotice::class, fn (LicenceNotice $m) => $m->hasTo($member->email) || $m->hasTo($manager->email));
        $this->assertSame("batch{$batch->id}:20261226:14", LicenceNoticeSent::sole()->ref);
    }

    public function test_a_refunded_single_licence_has_its_own_heading_and_lines(): void
    {
        $team = $this->company();
        $this->batch($team, LicenceBatch::REFUNDED, 1, ['grace_until' => $this->at('2026-12-18 10:00:00')]);

        $this->assertSame(1, $this->remind()['payment']);

        Mail::assertSent(LicenceNotice::class, fn (LicenceNotice $m) => $m->heading === 'A licence purchase was refunded' && $m->lines === [
            'A payment for 1 licence was refunded.',
            "The licences keep working until 18 December 2026. After that, the people beyond your licences lose access to Northwind Freight's platforms. The owner and administrators never do, and nothing is deleted.",
            'Buy the licences again to keep everyone covered.',
        ]);
        $this->assertStringEndsWith(':20261218:7', LicenceNoticeSent::sole()->ref, 'Six days left is the 7 day reminder.');
    }

    public function test_more_than_14_days_left_or_a_grace_already_over_sends_nothing(): void
    {
        $this->batch($this->company('Far'), LicenceBatch::GRACE, 1, ['grace_until' => $this->at(self::NOW)->addDays(14)->addSecond()]);
        $this->batch($this->company('Over'), LicenceBatch::GRACE, 1, ['grace_until' => $this->at(self::NOW)]);
        $this->batch($this->company('Active'), LicenceBatch::ACTIVE, 1, ['grace_until' => $this->at('2026-12-15 10:00:00')]);

        $this->assertSame(0, $this->remind()['payment']);
        Mail::assertNothingSent();
    }

    public function test_the_last_day_sends_the_1_day_reminder_with_its_own_reference(): void
    {
        $team = $this->company();
        $batch = $this->batch($team, LicenceBatch::GRACE, 1, ['grace_until' => $this->at('2026-12-12 22:00:00')]);

        $this->assertSame(1, $this->remind()['payment']);
        $this->assertSame("batch{$batch->id}:20261212:1", LicenceNoticeSent::sole()->ref);
    }

    // ---------------------------------------------------------------- shortfalls

    public function test_a_shortfall_names_the_newest_ordinary_members_who_would_lose_access(): void
    {
        $team = $this->company();
        $this->memberOf($team, 'member', ['name' => 'Ada Oldest']);
        $this->memberOf($team, 'admin', ['name' => 'Ana Admin']);
        $this->memberOf($team, 'member', ['name' => 'Ben Middle']);
        $this->memberOf($team, 'member', ['name' => 'Cara Newest']);
        TeamLicence::create(['team_id' => $team->id, 'included_seats' => 3, 'grace_until' => $this->at('2026-12-19 10:00:00')]);

        $this->assertSame($this->only('shortfall'), $this->remind());

        Mail::assertSent(LicenceNotice::class, fn (LicenceNotice $m) => $m->hasTo($team->owner->email) && $m->heading === 'You have more people than licences' && $m->lines === [
            'Northwind Freight has 2 more people than licences.',
            'On 19 December 2026, Cara Newest, Ben Middle will lose access to the company on InfoDot and its platforms unless you buy licences or take one back from someone yourself. Their accounts and content stay.',
        ]);
        Mail::assertSent(LicenceNotice::class, 2, 'Owner and administrator.');
        $this->assertSame(['shortfall', 'grace20261219:7'], [LicenceNoticeSent::sole()->kind, LicenceNoticeSent::sole()->ref]);
    }

    public function test_a_shortfall_of_one_uses_the_singular(): void
    {
        $team = $this->company();
        $this->memberOf($team, 'member', ['name' => 'Solo Member']);
        TeamLicence::create(['team_id' => $team->id, 'grace_until' => $this->at('2026-12-13 10:00:00')]);

        $this->remind();

        Mail::assertSent(LicenceNotice::class, fn (LicenceNotice $m) => $m->lines[0] === 'Northwind Freight has 1 more person than licences.' && str_starts_with($m->lines[1], 'On 13 December 2026, Solo Member will lose access'));
    }

    public function test_a_shortfall_sends_nothing_when_nobody_is_over_only_administrators_are_over_or_the_company_is_gone(): void
    {
        $even = $this->company('Even');
        $this->memberOf($even);
        TeamLicence::create(['team_id' => $even->id, 'included_seats' => 2, 'grace_until' => $this->at('2026-12-19 10:00:00')]);

        $admins = $this->company('Admins only');
        $this->memberOf($admins, 'admin');
        $this->memberOf($admins, 'admin');
        TeamLicence::create(['team_id' => $admins->id, 'grace_until' => $this->at('2026-12-19 10:00:00')]);

        TeamLicence::create(['team_id' => 999999, 'grace_until' => $this->at('2026-12-19 10:00:00')]);

        $far = $this->company('Far');
        $this->memberOf($far);
        TeamLicence::create(['team_id' => $far->id, 'grace_until' => $this->at(self::NOW)->addDays(15)]);

        $this->assertSame(0, $this->remind()['shortfall']);
        Mail::assertNothingSent();
        $this->assertSame(0, LicenceNoticeSent::count());
    }

    public function test_a_shortfall_names_only_as_many_people_as_are_over_and_skips_those_already_without_a_licence(): void
    {
        $team = $this->company();
        $this->memberOf($team, 'member', ['name' => 'Kept Person']);
        $lapsed = $this->memberOf($team, 'member', ['name' => 'Lapsed Person']);
        LicenceAssignment::create(['team_id' => $team->id, 'user_id' => $lapsed->id, 'state' => 'lapsed']);
        $this->memberOf($team, 'member', ['name' => 'Newest Person']);
        TeamLicence::create(['team_id' => $team->id, 'included_seats' => 2, 'grace_until' => $this->at('2026-12-19 10:00:00')]);

        $this->remind();

        Mail::assertSent(LicenceNotice::class, fn (LicenceNotice $m) => $m->lines[0] === 'Northwind Freight has 1 more person than licences.' && str_starts_with($m->lines[1], 'On 19 December 2026, Newest Person will lose access'));
    }

    // ---------------------------------------------------------------- end of the transition period

    public function test_the_free_period_reminder_on_day_0_names_the_cost_for_several_extra_people(): void
    {
        $team = $this->company();
        $this->memberOf($team, 'admin');
        $this->memberOf($team);
        TeamLicence::create(['team_id' => $team->id, 'included_seats' => 3, 'grandfathered_until' => $this->at('2027-03-12 10:00:00'), 'grandfather_snapshot' => ['applied_at' => self::NOW]]);

        $this->assertSame($this->only('grandfather'), $this->remind());

        Mail::assertSent(LicenceNotice::class, 2);
        Mail::assertSent(LicenceNotice::class, fn (LicenceNotice $m) => $m->hasTo($team->owner->email) && $m->heading === 'The transition period for your company ends on 12 March 2027' && $m->lines === [
            'Every person already in Northwind Freight keeps their place without a licence until 12 March 2027. After that each person other than the owner needs a licence. For your 2 extra people, that is 198.00 ZAR a month or 1 980.00 ZAR a year, excluding VAT.',
            'Nobody is removed on that day: anyone left without a licence gets a further 14 days, then loses access to the platforms. The owner and administrators never do, and nothing is deleted.',
        ]);
        $this->assertSame('gf20270312:0', LicenceNoticeSent::sole()->ref);
    }

    public function test_the_cost_sentence_for_one_extra_without_an_annual_price_and_without_any_price(): void
    {
        $one = $this->company('One Extra');
        $this->memberOf($one);
        TeamLicence::create(['team_id' => $one->id, 'grandfathered_until' => $this->at('2027-03-12 10:00:00')]);
        config(['licensing.price.annual_amount_minor_units' => null]);

        $this->remind();
        Mail::assertSent(LicenceNotice::class, fn (LicenceNotice $m) => str_ends_with($m->lines[0], 'needs a licence. For your one extra person, that is 99.00 ZAR a month, excluding VAT.'));
    }

    public function test_no_cost_sentence_without_a_price_or_without_extra_people(): void
    {
        config(['licensing.price.amount_minor_units' => null]);
        $priced = $this->company('No Price');
        $this->memberOf($priced);
        TeamLicence::create(['team_id' => $priced->id, 'grandfathered_until' => $this->at('2027-03-12 10:00:00')]);
        $alone = $this->company('Owner Alone');
        TeamLicence::create(['team_id' => $alone->id, 'grandfathered_until' => $this->at('2027-03-12 10:00:00')]);

        $this->assertSame(2, $this->remind()['grandfather']);
        $sent = $this->notices();
        $this->assertCount(2, $sent);
        foreach ($sent as $m) {
            $this->assertStringEndsWith('keeps their place without a licence until 12 March 2027. After that each person other than the owner needs a licence.', $m->lines[0]);
        }
    }

    public function test_without_an_applied_date_the_start_is_counted_back_90_days_from_the_end(): void
    {
        $team = $this->company();
        TeamLicence::create(['team_id' => $team->id, 'grandfathered_until' => $this->at(self::NOW)->addDays(29)]);

        $this->assertSame(1, $this->remind()['grandfather']);
        $this->assertSame('gf20270110:60', LicenceNoticeSent::sole()->ref, 'Day 61 of 90: the 60 day reminder, not the earlier ones.');
    }

    public function test_the_reminder_is_chosen_from_the_largest_offset_reached_and_each_is_sent_once(): void
    {
        $team = $this->company();
        TeamLicence::create(['team_id' => $team->id, 'grandfathered_until' => $this->at('2027-03-12 10:00:00'), 'grandfather_snapshot' => ['applied_at' => '2026-11-12 10:00:00']]);

        $this->assertSame(1, $this->remind()['grandfather']);
        $this->assertSame(0, $this->remind()['grandfather']);
        $this->travel(29)->days();
        $this->assertSame(0, $this->remind()['grandfather'], 'Day 59: still the 30 day reminder, already sent.');
        $this->travel(1)->days();
        $this->assertSame(1, $this->remind()['grandfather']);
        $this->assertSame(['gf20270312:30', 'gf20270312:60'], LicenceNoticeSent::orderBy('id')->pluck('ref')->all());
    }

    public function test_the_free_period_sends_nothing_for_a_personal_workspace_an_ended_period_a_missing_company_or_before_the_first_offset(): void
    {
        $owner = $this->person();
        $personal = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => true]);
        TeamLicence::create(['team_id' => $personal->id, 'grandfathered_until' => $this->at('2027-03-12 10:00:00')]);
        TeamLicence::create(['team_id' => $this->company('Ended')->id, 'grandfathered_until' => $this->at(self::NOW)]);
        TeamLicence::create(['team_id' => 999999, 'grandfathered_until' => $this->at('2027-03-12 10:00:00')]);
        TeamLicence::create(['team_id' => $this->company('Early')->id, 'grandfathered_until' => $this->at('2027-03-12 10:00:00'), 'grandfather_snapshot' => ['applied_at' => '2026-12-02 10:00:00']]);
        config(['licensing.reminders.grandfather_offsets' => [30, 60]]);

        $this->assertSame(0, $this->remind()['grandfather']);
        Mail::assertNothingSent();
    }

    public function test_an_applied_date_in_the_future_counts_as_day_0(): void
    {
        $team = $this->company();
        TeamLicence::create(['team_id' => $team->id, 'grandfathered_until' => $this->at('2027-03-12 10:00:00'), 'grandfather_snapshot' => ['applied_at' => '2027-01-01 00:00:00']]);

        $this->assertSame(1, $this->remind()['grandfather']);
        $this->assertSame('gf20270312:0', LicenceNoticeSent::sole()->ref);
    }

    // ---------------------------------------------------------------- recording, holding back and failures

    public function test_a_reminder_already_recorded_is_not_sent_again(): void
    {
        $team = $this->company();
        $batch = $this->batch($team, LicenceBatch::ACTIVE, 1, ['period_end' => $this->at('2026-12-15 10:00:00')]);
        LicenceNoticeSent::create(['team_id' => $team->id, 'kind' => 'renewal', 'ref' => "batch{$batch->id}:20261215:3", 'sent_at' => now()->subDay()]);

        $this->assertSame(0, $this->remind()['renewal']);
        Mail::assertNothingSent();
        $this->assertSame(0, TeamLicenceEvent::where('type', 'reminder_sent')->count());
    }

    public function test_before_live_everyone_is_held_back_nothing_is_recorded_and_the_next_run_tries_again(): void
    {
        $this->backToPreparation();
        $team = $this->company();
        $this->batch($team, LicenceBatch::GRACE, 1, ['grace_until' => $this->at('2026-12-20 10:00:00')]);
        Log::spy();

        $this->assertSame($this->only('payment', 0), $this->remind());
        Mail::assertNothingSent();
        $this->assertSame(0, LicenceNoticeSent::count(), 'The record is removed again when nobody was reached.');
        $this->assertSame(0, TeamLicenceEvent::where('type', 'reminder_sent')->count());
        Log::shouldHaveReceived('info')->with('billing.message_held', ['category' => 'mail', 'kind' => 'reminder_payment', 'user_id' => $team->owner->id, 'reason' => 'not_live_and_not_a_test_recipient'])->once();

        $this->goLive();
        app()->forgetScopedInstances();
        $this->assertSame(1, $this->remind()['payment']);
        $this->assertSame(1, LicenceNoticeSent::count());
    }

    public function test_before_live_only_a_listed_test_address_receives_the_reminder_and_it_counts_as_sent(): void
    {
        $this->backToPreparation();
        $team = $this->company('Northwind Freight', ['email' => 'owner@northwind.test']);
        $admin = $this->memberOf($team, 'admin', ['email' => 'Admin@Northwind.test']);
        $this->batch($team, LicenceBatch::GRACE, 1, ['grace_until' => $this->at('2026-12-20 10:00:00')]);
        PlatformCatalogueEvent::create([
            'actor_id' => null, 'subject_type' => CommercialMode::SUBJECT, 'subject_key' => BillingTestRecipients::KEY, 'type' => 'test_recipients_changed',
            'before' => ['emails' => []], 'after' => ['emails' => ['admin@northwind.test']], 'reason' => 'Pin test.', 'created_at' => now(),
        ]);

        $this->assertSame(1, $this->remind()['payment']);
        Mail::assertSent(LicenceNotice::class, 1);
        Mail::assertSent(LicenceNotice::class, fn (LicenceNotice $m) => $m->hasTo($admin->email));
        $this->assertSame(1, LicenceNoticeSent::count());
        $this->assertSame(1, TeamLicenceEvent::where('type', 'reminder_sent')->count());
    }

    /** Defect fix: a reminder that reached nobody is not recorded as sent, so it is tried again once the owner has an address. */
    public function test_an_owner_without_an_email_is_not_recorded_as_sent_and_is_tried_again_on_the_next_run(): void
    {
        $team = $this->company('Northwind Freight', ['email' => '']);
        $this->batch($team, LicenceBatch::ACTIVE, 1, ['period_end' => $this->at('2026-12-15 10:00:00')]);

        $this->assertSame(0, $this->remind()['renewal']);
        Mail::assertNothingSent();
        $this->assertSame(0, LicenceNoticeSent::count());
        $this->assertSame(0, TeamLicenceEvent::where('type', 'reminder_sent')->count());

        $team->owner->forceFill(['email' => 'owner-later@infodot.co.za'])->save();

        $this->assertSame(1, $this->remind()['renewal']);
        Mail::assertSent(LicenceNotice::class, fn (LicenceNotice $m) => $m->hasTo('owner-later@infodot.co.za'));
        $this->assertSame(1, LicenceNoticeSent::count());
    }

    public function test_when_every_send_fails_the_record_is_removed_an_error_is_logged_and_the_next_run_tries_again(): void
    {
        $team = $this->company();
        $this->batch($team, LicenceBatch::ACTIVE, 1, ['period_end' => $this->at('2026-12-15 10:00:00')]);
        Log::spy();
        $down = true;
        $sends = 0;
        $pending = Mockery::mock();
        $pending->shouldReceive('send')->andReturnUsing(function () use (&$down, &$sends) {
            $sends++;
            if ($down) {
                throw new RuntimeException('smtp down');
            }
        });
        Mail::shouldReceive('to')->with($team->owner->email)->andReturn($pending);

        $this->assertSame(0, $this->remind()['renewal']);
        $this->assertSame(0, LicenceNoticeSent::count());
        $this->assertSame(0, TeamLicenceEvent::where('type', 'reminder_sent')->count());
        Log::shouldHaveReceived('error')->with('licence.reminder_failed', ['category' => 'mail', 'team' => $team->id, 'kind' => 'renewal', 'user_id' => $team->owner->id, 'reason' => 'RuntimeException'])->once();

        $down = false;
        $this->assertSame(1, $this->remind()['renewal']);
        $this->assertSame(2, $sends, 'One failed attempt, then one that went through.');
        $this->assertSame(1, LicenceNoticeSent::count());
    }

    public function test_when_one_address_fails_and_another_succeeds_the_reminder_counts_as_sent(): void
    {
        $team = $this->company();
        $admin = $this->memberOf($team, 'admin');
        $this->batch($team, LicenceBatch::GRACE, 1, ['grace_until' => $this->at('2026-12-20 10:00:00')]);
        $failing = Mockery::mock();
        $failing->shouldReceive('send')->andThrow(new RuntimeException('bounced'));
        $working = Mockery::mock();
        $working->shouldReceive('send')->once();
        Mail::shouldReceive('to')->with($team->owner->email)->andReturn($failing);
        Mail::shouldReceive('to')->with($admin->email)->andReturn($working);

        $this->assertSame(1, $this->remind()['payment']);
        $this->assertSame(1, LicenceNoticeSent::count());
        $this->assertSame(0, $this->remind()['payment'], 'The owner who was not reached is not sent to again.');
    }

    public function test_one_run_reports_each_kind_separately_and_keeps_companies_apart(): void
    {
        $a = $this->company('Alpha');
        $this->batch($a, LicenceBatch::ACTIVE, 1, ['period_end' => $this->at('2026-12-15 10:00:00')]);
        $b = $this->company('Beta');
        $this->batch($b, LicenceBatch::GRACE, 1, ['grace_until' => $this->at('2026-12-20 10:00:00')]);
        $this->batch($b, LicenceBatch::REFUNDED, 2, ['grace_until' => $this->at('2026-12-21 10:00:00')]);
        $c = $this->company('Gamma');
        TeamLicence::create(['team_id' => $c->id, 'grandfathered_until' => $this->at('2027-03-12 10:00:00')]);

        $this->assertSame(['renewal' => 1, 'payment' => 2, 'shortfall' => 0, 'grandfather' => 1], $this->remind());
        Mail::assertSent(LicenceNotice::class, fn (LicenceNotice $m) => $m->hasTo($a->owner->email) && $m->team->is($a) && $m->heading === 'Your licences renew soon');
        Mail::assertNotSent(LicenceNotice::class, fn (LicenceNotice $m) => $m->hasTo($a->owner->email) && ! $m->team->is($a));
        $this->assertSame(2, LicenceNoticeSent::where('team_id', $b->id)->where('kind', 'payment')->count());
    }

    public function test_reminder_dates_are_in_south_african_time_and_the_reference_keeps_the_stored_day(): void
    {
        $team = $this->company();
        $batch = $this->batch($team, LicenceBatch::GRACE, 2, ['grace_until' => $this->at('2026-12-25 23:30:00')]);

        $this->remind();

        Mail::assertSent(LicenceNotice::class, fn (LicenceNotice $m) => str_contains(implode(' ', $m->lines), 'keep working until 26 December 2026.'));
        $this->assertSame("batch{$batch->id}:20261225:14", LicenceNoticeSent::sole()->ref);
        $this->assertSame('2026-12-25 23:30:00', $batch->fresh()->grace_until->format('Y-m-d H:i:s'));
    }
}
