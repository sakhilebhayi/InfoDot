<?php

namespace Tests\Feature\Migrations;

use App\Models\BusinessVerification;
use App\Models\Team;
use App\Models\User;
use App\Models\VerificationEvent;
use App\Models\VerifiedIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Owner, 2026-12-12: businesses that kept their name protection after a suspension or a lapse (before #594) lose it. Only an identity
 * whose verification is verified, or verified and being checked again, stays protected. Each one ended is written into that
 * business's verification history.
 */
class EndStaleProtectionMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function protectedBusiness(string $status): BusinessVerification
    {
        $owner = User::factory()->withPersonalTeam()->create();
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false]);
        $v = (new BusinessVerification)->forceFill([
            'team_id' => $team->id, 'applicant_id' => $owner->id, 'status' => $status, 'category' => 'registered_company',
            'registered_name' => 'Business '.$status, 'registration_country' => 'South Africa', 'applicant_role' => 'Director', 'declared_at' => now(),
        ]);
        $v->save();
        (new VerifiedIdentity)->forceFill(['team_id' => $team->id, 'business_verification_id' => $v->id, 'active' => true])->save();

        return $v;
    }

    private function migrate(): void
    {
        (require database_path('migrations/2026_12_17_100000_end_protection_for_businesses_no_longer_verified.php'))->up();
    }

    public function test_only_verified_or_rechecked_businesses_stay_protected_and_each_ending_is_in_the_history(): void
    {
        $kept = [$this->protectedBusiness(BusinessVerification::VERIFIED), $this->protectedBusiness(BusinessVerification::UNDER_REVIEW)];
        $ended = [$this->protectedBusiness(BusinessVerification::SUSPENDED), $this->protectedBusiness(BusinessVerification::EXPIRED)];

        $this->migrate();

        foreach ($kept as $v) {
            $this->assertTrue(VerifiedIdentity::where('business_verification_id', $v->id)->value('active'), $v->status.' stays protected');
            $this->assertFalse(VerificationEvent::where('business_verification_id', $v->id)->exists());
        }
        foreach ($ended as $v) {
            $this->assertFalse((bool) VerifiedIdentity::where('business_verification_id', $v->id)->value('active'), $v->status.' is no longer protected');
            $event = VerificationEvent::where('business_verification_id', $v->id)->sole();
            $this->assertSame(['protection_ended', $v->status, $v->status, null], [$event->event, $event->from_status, $event->to_status, $event->actor_id]);
            $this->assertSame($v->status, $v->fresh()->status, 'the verification itself is not changed');
        }

        // Running it again changes nothing and writes nothing more.
        $this->migrate();
        $this->assertSame(2, VerificationEvent::count());
    }

    public function test_the_business_history_shows_the_ending_in_plain_words(): void
    {
        $v = $this->protectedBusiness(BusinessVerification::SUSPENDED);
        $this->migrate();

        $html = view('business.verification._history', ['history' => collect([$v->fresh()->load('events')])])->render();
        $this->assertStringContainsString('Name protection ended', $html);
        $this->assertStringNotContainsString('protection_ended', $html);
    }
}
