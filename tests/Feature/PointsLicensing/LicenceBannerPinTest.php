<?php

namespace Tests\Feature\PointsLicensing;

use App\Models\LicenceAssignment;
use App\Models\LicenceBatch;
use App\Models\Team;
use App\Models\TeamLicence;
use App\Models\User;
use App\Services\Licensing\LicenceBanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Refactoring Phase 5c: pins LicenceBanner, the one banner an owner or administrator sees: who sees it, the exact wording for a failed or
 * refunded payment, a shortfall in its grace and the end of the transition period, which one wins when several apply, the 30 day window, and what
 * is remembered for the request.
 */
class LicenceBannerPinTest extends TestCase
{
    use RefreshDatabase;

    private const NOW = '2026-12-12 10:00:00';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse(self::NOW));
        config(['licensing.included_seats' => 1, 'licensing.grace_days' => 14, 'licensing.pending_invitations_reserve_a_seat' => true]);
    }

    private function banner(?Team $team, ?User $user): ?array
    {
        return app(LicenceBanner::class)->for($team, $user);
    }

    private function person(): User
    {
        return User::factory()->create(['email_verified_at' => now()]);
    }

    private function company(string $name = 'Northwind Freight'): Team
    {
        $owner = $this->person();
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false, 'name' => $name]);
        $owner->forceFill(['current_team_id' => $team->id])->save();

        return $team;
    }

    private function memberOf(Team $team, string $role = 'member'): User
    {
        $user = $this->person();
        $team->users()->attach($user, ['role' => $role]);
        $team->unsetRelation('users');

        return $user->fresh();
    }

    private function licence(Team $team, array $values = []): TeamLicence
    {
        return TeamLicence::create(['team_id' => $team->id] + $values);
    }

    private function batch(Team $team, string $status, int $quantity, ?string $graceUntil): LicenceBatch
    {
        $batch = LicenceBatch::create(['team_id' => $team->id, 'quantity' => $quantity, 'interval' => 'month', 'unit_price_minor' => 9900, 'total_minor' => 9900 * $quantity, 'currency' => 'ZAR']);
        $batch->forceFill(['status' => $status, 'grace_until' => $graceUntil ? Carbon::parse($graceUntil) : null])->save();

        return $batch;
    }

    // ---------------------------------------------------------------- who sees it

    public function test_nobody_but_an_owner_or_administrator_of_a_company_sees_anything(): void
    {
        $team = $this->company();
        $this->licence($team);
        $this->batch($team, LicenceBatch::GRACE, 2, '2026-12-20 10:00:00');
        $member = $this->memberOf($team);
        $manager = $this->memberOf($team, 'manager');
        $outsider = $this->person();

        $this->assertNull($this->banner(null, $team->owner));
        $this->assertNull($this->banner($team, null));
        $this->assertNull($this->banner($team, $member));
        $this->assertNull($this->banner($team, $manager), 'A manager does not manage licences.');
        $this->assertNull($this->banner($team, $outsider));
        $this->assertNotNull($this->banner($team, $team->owner));
        $this->assertNotNull($this->banner($team, $this->memberOf($team, 'admin')));
    }

    public function test_a_personal_workspace_never_shows_a_banner(): void
    {
        $owner = $this->person();
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => true]);
        $this->licence($team);
        $this->batch($team, LicenceBatch::GRACE, 1, '2026-12-20 10:00:00');

        $this->assertNull($this->banner($team, $owner));
    }

    public function test_a_company_without_a_licence_row_or_with_nothing_to_say_shows_nothing(): void
    {
        $team = $this->company();
        $this->assertNull($this->banner($team, $team->owner), 'No licence row: nothing.');
        $this->assertSame(0, TeamLicence::count(), 'Asking does not create the licence row.');

        $this->licence($team);
        $this->batch($team, LicenceBatch::ACTIVE, 2, '2026-12-20 10:00:00');
        $this->batch($team, LicenceBatch::ENDED, 2, '2026-12-20 10:00:00');
        $this->batch($team, LicenceBatch::PENDING, 2, '2026-12-20 10:00:00');
        $this->batch($team, LicenceBatch::GRACE, 2, null);
        $this->batch($team, LicenceBatch::GRACE, 2, '2026-12-12 10:00:00');
        $this->assertNull(app(LicenceBanner::class)->for($team, $team->owner), 'Only a grace or refunded batch with a grace still ahead counts.');
    }

    // ---------------------------------------------------------------- failed and refunded payments

    public function test_a_failed_payment_for_one_licence_to_the_owner(): void
    {
        $team = $this->company();
        $this->licence($team);
        $this->batch($team, LicenceBatch::GRACE, 1, '2026-12-26 10:00:00');

        $this->assertSame(['tone' => 'warn', 'text' => 'A licence payment failed. The 1 licence keeps working until 26 December 2026. After that the people beyond your licences lose access to the platforms. Nothing is deleted.'], $this->banner($team, $team->owner));
    }

    public function test_a_refunded_payment_for_several_licences_to_an_administrator_ends_with_tell_the_owner(): void
    {
        $team = $this->company();
        $admin = $this->memberOf($team, 'admin');
        $this->licence($team);
        $this->batch($team, LicenceBatch::REFUNDED, 3, '2027-01-02 08:00:00');

        $this->assertSame(['tone' => 'warn', 'text' => 'A licence payment was refunded. The 3 licences keep working until 2 January 2027. After that the people beyond your licences lose access to the platforms. Nothing is deleted. Tell the owner.'], $this->banner($team, $admin));
    }

    public function test_the_batch_whose_grace_ends_first_is_the_one_named(): void
    {
        $team = $this->company();
        $this->licence($team);
        $this->batch($team, LicenceBatch::GRACE, 5, '2026-12-25 10:00:00');
        $this->batch($team, LicenceBatch::REFUNDED, 2, '2026-12-15 10:00:00');
        $this->batch($team, LicenceBatch::GRACE, 1, '2026-12-01 10:00:00');

        $this->assertStringStartsWith('A licence payment was refunded. The 2 licences keep working until 15 December 2026.', $this->banner($team, $team->owner)['text']);
    }

    public function test_another_companys_failed_payment_is_never_shown(): void
    {
        $team = $this->company();
        $this->licence($team);
        $other = $this->company('Elsewhere Ltd');
        $this->licence($other);
        $this->batch($other, LicenceBatch::GRACE, 2, '2026-12-20 10:00:00');

        $this->assertNull($this->banner($team, $team->owner));
        $this->assertNotNull($this->banner($other, $other->owner));
    }

    public function test_the_date_is_written_in_the_app_timezone_not_the_display_timezone(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
        $team = $this->company();
        $this->licence($team);
        $this->batch($team, LicenceBatch::GRACE, 2, '2026-12-26 23:30:00');

        $this->assertStringContainsString('keep working until 26 December 2026.', $this->banner($team, $team->owner)['text'], 'Late evening UTC is already the next day in Johannesburg, but the banner says the UTC day.');
    }

    // ---------------------------------------------------------------- shortfall in its grace

    public function test_a_shortfall_of_several_people_inside_its_grace(): void
    {
        $team = $this->company();
        $this->memberOf($team);
        $this->memberOf($team);
        $this->licence($team, ['grace_until' => Carbon::parse('2026-12-20 10:00:00')]);

        $this->assertSame(['tone' => 'warn', 'text' => 'Northwind Freight has 2 more people than licences. They keep access until 20 December 2026, then the newest members without a licence lose it. Nothing is deleted.'], $this->banner($team, $team->owner));
    }

    public function test_a_shortfall_of_one_person_to_an_administrator(): void
    {
        $team = $this->company();
        $admin = $this->memberOf($team, 'admin');
        $this->licence($team, ['grace_until' => Carbon::parse('2026-12-20 10:00:00')]);

        $this->assertSame(['tone' => 'warn', 'text' => 'Northwind Freight has 1 more person than licences. They keep access until 20 December 2026, then the newest members without a licence lose it. Nothing is deleted. Tell the owner.'], $this->banner($team, $admin));
    }

    public function test_a_grace_with_nobody_over_or_a_grace_already_ended_says_nothing(): void
    {
        $team = $this->company();
        $member = $this->memberOf($team);
        $this->licence($team, ['grace_until' => Carbon::parse('2026-12-20 10:00:00'), 'included_seats' => 2]);
        $this->assertNull($this->banner($team, $team->owner), 'Two people, two free places: nobody is over.');

        $second = $this->company('Second Co');
        $this->memberOf($second);
        $this->licence($second, ['grace_until' => Carbon::parse('2026-12-12 09:59:59')]);
        $this->assertNull($this->banner($second, $second->owner), 'A grace that has ended says nothing.');

        $third = $this->company('Third Co');
        $lapsed = $this->memberOf($third);
        LicenceAssignment::create(['team_id' => $third->id, 'user_id' => $lapsed->id, 'state' => LicenceAssignment::LAPSED]);
        $this->licence($third, ['grace_until' => Carbon::parse('2026-12-20 10:00:00')]);
        $this->assertNull($this->banner($third, $third->owner), 'A member who already lost their licence is not counted as over.');
        $this->assertNotNull($member);
    }

    public function test_paid_licences_that_count_today_reduce_the_shortfall(): void
    {
        $team = $this->company();
        $this->memberOf($team);
        $this->memberOf($team);
        $this->memberOf($team);
        $this->licence($team, ['grace_until' => Carbon::parse('2026-12-20 10:00:00')]);
        $active = $this->batch($team, LicenceBatch::ACTIVE, 2, null);
        $active->forceFill(['period_end' => Carbon::parse('2027-01-12 10:00:00')])->save();

        $this->assertStringStartsWith('Northwind Freight has 1 more person than licences.', $this->banner($team, $team->owner)['text']);
    }

    // ---------------------------------------------------------------- end of the transition period

    public function test_the_free_period_ending_inside_30_days_is_an_info_banner(): void
    {
        $team = $this->company();
        $this->licence($team, ['grandfathered_until' => Carbon::parse('2027-01-05 10:00:00'), 'included_seats' => 5]);

        $this->assertSame(['tone' => 'info', 'text' => 'The transition period for the people already in Northwind Freight ends on 5 January 2027. After that each person other than the owner needs a licence.'], $this->banner($team, $team->owner));
        $this->assertSame('The transition period for the people already in Northwind Freight ends on 5 January 2027. After that each person other than the owner needs a licence. Tell the owner.', $this->banner($team, $this->memberOf($team, 'admin'))['text']);
    }

    public function test_the_free_period_window_is_exactly_30_days_and_an_ended_period_says_nothing(): void
    {
        $at30 = $this->company('At Thirty');
        $this->licence($at30, ['grandfathered_until' => Carbon::parse(self::NOW)->addDays(30)]);
        $this->assertSame('info', $this->banner($at30, $at30->owner)['tone']);

        $beyond = $this->company('Beyond Thirty');
        $this->licence($beyond, ['grandfathered_until' => Carbon::parse(self::NOW)->addDays(30)->addSecond()]);
        $this->assertNull($this->banner($beyond, $beyond->owner));

        $ended = $this->company('Ended');
        $this->licence($ended, ['grandfathered_until' => Carbon::parse(self::NOW)]);
        $this->assertNull($this->banner($ended, $ended->owner));
    }

    // ---------------------------------------------------------------- which wins

    public function test_a_failed_payment_beats_a_shortfall_which_beats_the_free_period(): void
    {
        $team = $this->company();
        $this->memberOf($team);
        $this->memberOf($team);
        $licence = $this->licence($team, ['grace_until' => Carbon::parse('2026-12-20 10:00:00'), 'grandfathered_until' => Carbon::parse('2026-12-30 10:00:00')]);
        $batch = $this->batch($team, LicenceBatch::GRACE, 1, '2026-12-22 10:00:00');

        $this->assertStringStartsWith('A licence payment failed.', $this->banner($team, $team->owner)['text']);

        $batch->forceFill(['status' => LicenceBatch::ENDED])->save();
        $this->assertStringStartsWith('Northwind Freight has 2 more people than licences.', $this->banner($team, $team->owner)['text']);

        $licence->forceFill(['grace_until' => null])->save();
        $this->assertSame('info', $this->banner($team, $team->owner)['tone']);
    }

    // ---------------------------------------------------------------- remembered for the request

    public function test_an_answer_is_remembered_per_company_and_person_but_nothing_to_say_is_asked_again(): void
    {
        $team = $this->company();
        $licence = $this->licence($team);
        $banner = app(LicenceBanner::class);

        $this->assertNull($banner->for($team, $team->owner));
        $batch = $this->batch($team, LicenceBatch::GRACE, 2, '2026-12-20 10:00:00');
        $first = $banner->for($team, $team->owner);
        $this->assertNotNull($first, 'A null answer is not remembered: the next call asks again.');

        $batch->forceFill(['status' => LicenceBatch::ENDED])->save();
        $this->assertSame($first, $banner->for($team, $team->owner), 'A banner, once found, is remembered by the same instance.');
        $this->assertNull(app(LicenceBanner::class)->for($team, $team->owner), 'A new instance asks again.');

        $admin = $this->memberOf($team, 'admin');
        $this->assertNull($banner->for($team, $admin), 'The memory is per person.');
        $this->assertNotNull($licence);
    }
}
