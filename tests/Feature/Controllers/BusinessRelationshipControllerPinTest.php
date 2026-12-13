<?php

namespace Tests\Feature\Controllers;

use App\Models\BusinessRelationship;
use App\Models\BusinessVerification;
use App\Models\Team;
use App\Models\User;
use App\Models\UserNotice;
use App\Models\VerifiedIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Refactoring Phase 5b: pins BusinessRelationshipController (claiming a link by owner code, confirming or declining it,
 * ending it), including the refusals, the not-found guards and every flash and error message word for word.
 */
class BusinessRelationshipControllerPinTest extends TestCase
{
    use RefreshDatabase;

    private User $parentOwner;

    private User $childOwner;

    private Team $parent;

    private Team $child;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();

        $this->parentOwner = User::factory()->withPersonalTeam()->create();
        $this->childOwner = User::factory()->withPersonalTeam()->create();
        $this->parent = $this->business($this->parentOwner, 'Acme Boreholes');
        $this->child = $this->business($this->childOwner, 'Acme Rustenburg');
        $this->markVerified($this->parent);
    }

    private function business(User $owner, string $name): Team
    {
        return Team::forceCreate(['user_id' => $owner->id, 'name' => $name, 'personal_team' => false])->fresh();
    }

    private function markVerified(Team $team): void
    {
        $verification = BusinessVerification::forceCreate([
            'team_id' => $team->id, 'status' => 'verified', 'category' => 'registered_company', 'registered_name' => $team->name,
            'registration_country' => 'South Africa', 'applicant_role' => 'Director', 'declared_at' => now(),
        ]);
        VerifiedIdentity::forceCreate(['team_id' => $team->id, 'business_verification_id' => $verification->id, 'active' => true]);
    }

    private function link(string $status = 'pending'): BusinessRelationship
    {
        return BusinessRelationship::create([
            'team_id' => $this->child->id, 'parent_team_id' => $this->parent->id, 'kind' => 'branch',
            'status' => $status, 'requested_by' => $this->childOwner->id,
        ]);
    }

    private function claimUrl(Team $team): string
    {
        return '/business/'.$team->uuid.'/relationships';
    }

    public function test_claim_sends_the_request_and_flashes_who_decides(): void
    {
        $this->actingAs($this->childOwner)->from('/business/'.$this->child->uuid)
            ->post($this->claimUrl($this->child), ['code' => strtolower($this->parent->code), 'kind' => 'branch', 'note' => 'Our Rustenburg branch'])
            ->assertRedirect('/business/'.$this->child->uuid)
            ->assertSessionHas('status', 'Sent to Acme Boreholes. Their owner or an administrator confirms or declines it.');

        $link = BusinessRelationship::sole();
        $this->assertSame([$this->child->id, $this->parent->id, 'branch', 'pending', 'Our Rustenburg branch', $this->childOwner->id],
            [$link->team_id, $link->parent_team_id, $link->kind, $link->status, $link->note, $link->requested_by]);
        $this->assertTrue(UserNotice::where('user_id', $this->parentOwner->id)->where('kind', UserNotice::RELATIONSHIP_REQUEST)->exists());
    }

    public function test_claim_with_an_unknown_code_returns_the_code_error_with_input(): void
    {
        $this->actingAs($this->childOwner)->post($this->claimUrl($this->child), ['code' => 'ZZZZ', 'kind' => 'branch'])
            ->assertRedirect()
            ->assertSessionHasErrors(['code' => 'We could not find a business with that owner code. Check the code with the other business and try again.'])
            ->assertSessionHasInput('code', 'ZZZZ');
        $this->assertSame(0, BusinessRelationship::count());
    }

    public function test_claim_never_matches_a_personal_team_code(): void
    {
        $personal = $this->parentOwner->personalTeam();
        $this->assertNotNull($personal->code, 'every team gets an owner code, personal ones too');

        $this->actingAs($this->childOwner)->post($this->claimUrl($this->child), ['code' => $personal->code, 'kind' => 'branch'])
            ->assertSessionHasErrors(['code' => 'We could not find a business with that owner code. Check the code with the other business and try again.']);
    }

    public function test_claim_validation_messages(): void
    {
        $this->actingAs($this->childOwner)->post($this->claimUrl($this->child), ['code' => 'ABC', 'kind' => 'branch'])
            ->assertSessionHasErrors(['code' => 'An owner code has four letters.']);
        $this->actingAs($this->childOwner)->post($this->claimUrl($this->child), ['code' => $this->parent->code, 'kind' => 'cousin'])
            ->assertSessionHasErrors(['kind']);
        $this->actingAs($this->childOwner)->post($this->claimUrl($this->child), ['code' => $this->parent->code, 'kind' => 'branch', 'note' => str_repeat('x', 501)])
            ->assertSessionHasErrors(['note']);
        $this->assertSame(0, BusinessRelationship::count());
    }

    public function test_claim_against_the_business_itself_is_refused(): void
    {
        $this->markVerified($this->child);

        $this->actingAs($this->childOwner)->post($this->claimUrl($this->child), ['code' => $this->child->code, 'kind' => 'branch'])
            ->assertSessionHasErrors(['code' => 'That is this business itself.']);
    }

    public function test_claim_against_an_unverified_business_is_refused(): void
    {
        $other = $this->business(User::factory()->withPersonalTeam()->create(), 'Nobody Verified');

        $this->actingAs($this->childOwner)->post($this->claimUrl($this->child), ['code' => $other->code, 'kind' => 'branch'])
            ->assertSessionHasErrors(['code' => 'Only a verified business can confirm a relationship. That business is not verified.']);
    }

    public function test_claim_twice_says_a_request_is_already_waiting_then_already_confirmed(): void
    {
        $link = $this->link();

        $this->actingAs($this->childOwner)->post($this->claimUrl($this->child), ['code' => $this->parent->code, 'kind' => 'branch'])
            ->assertSessionHasErrors(['code' => 'A request to that business is already waiting.']);

        $link->forceFill(['status' => 'confirmed'])->save();
        $this->actingAs($this->childOwner)->post($this->claimUrl($this->child), ['code' => $this->parent->code, 'kind' => 'branch'])
            ->assertSessionHasErrors(['code' => 'That relationship is already confirmed.']);
        $this->assertSame(1, BusinessRelationship::count());
    }

    public function test_claim_from_a_personal_team_is_not_found(): void
    {
        $personal = $this->childOwner->personalTeam();

        $this->actingAs($this->childOwner)->post($this->claimUrl($personal), ['code' => $this->parent->code, 'kind' => 'branch'])->assertNotFound();
    }

    public function test_claim_by_a_plain_member_is_forbidden(): void
    {
        $member = User::factory()->withPersonalTeam()->create();
        $this->child->users()->attach($member, ['role' => 'member']);

        $this->actingAs($member)->post($this->claimUrl($this->child), ['code' => $this->parent->code, 'kind' => 'branch'])->assertForbidden();
        $this->assertSame(0, BusinessRelationship::count());
    }

    public function test_confirm_links_the_businesses_and_flashes(): void
    {
        $link = $this->link();

        $this->actingAs($this->parentOwner)->from('/business/'.$this->parent->uuid)
            ->post('/business/'.$this->parent->uuid.'/relationships/'.$link->id.'/confirm')
            ->assertRedirect('/business/'.$this->parent->uuid)
            ->assertSessionHas('status', 'Confirmed. The two businesses are linked.');
        $this->assertSame('confirmed', $link->fresh()->status);
        $this->assertSame($this->parentOwner->id, (int) $link->fresh()->decided_by);
    }

    public function test_decline_rejects_and_flashes_that_the_other_business_was_told(): void
    {
        $link = $this->link();

        $this->actingAs($this->parentOwner)->post('/business/'.$this->parent->uuid.'/relationships/'.$link->id.'/decline')
            ->assertRedirect()
            ->assertSessionHas('status', 'You declined the link. The other business has been told.');
        $this->assertSame('rejected', $link->fresh()->status);
        $this->assertTrue(UserNotice::where('user_id', $this->childOwner->id)->where('kind', UserNotice::RELATIONSHIP_DECIDED)->exists());
    }

    public function test_deciding_an_answered_request_is_refused(): void
    {
        $link = $this->link('confirmed');

        $this->actingAs($this->parentOwner)->post('/business/'.$this->parent->uuid.'/relationships/'.$link->id.'/decline')
            ->assertSessionHasErrors(['status' => 'That request was already answered.']);
        $this->assertSame('confirmed', $link->fresh()->status);
    }

    public function test_deciding_through_the_wrong_business_is_not_found(): void
    {
        $link = $this->link();

        $this->actingAs($this->childOwner)->post('/business/'.$this->child->uuid.'/relationships/'.$link->id.'/confirm')->assertNotFound();
        $this->assertSame('pending', $link->fresh()->status);
    }

    public function test_an_unknown_decision_word_does_not_match_the_route(): void
    {
        $link = $this->link();

        $this->actingAs($this->parentOwner)->post('/business/'.$this->parent->uuid.'/relationships/'.$link->id.'/maybe')->assertNotFound();
    }

    public function test_end_by_either_side_ends_the_link_and_flashes(): void
    {
        $link = $this->link('confirmed');

        $this->actingAs($this->childOwner)->delete('/business/'.$this->child->uuid.'/relationships/'.$link->id)
            ->assertRedirect()->assertSessionHas('status', 'The link was ended.');
        $this->assertSame('ended', $link->fresh()->status);

        $second = $this->link('confirmed');
        $this->actingAs($this->parentOwner)->delete('/business/'.$this->parent->uuid.'/relationships/'.$second->id)
            ->assertSessionHas('status', 'The link was ended.');
        $this->assertSame('ended', $second->fresh()->status);
    }

    /** Defect fix: a link that already ended, or a request that was declined, cannot be ended again; who decided it and when are kept. */
    public function test_ending_a_link_that_already_ended_or_was_declined_is_refused_and_changes_nothing(): void
    {
        foreach (['ended', 'rejected'] as $status) {
            $link = $this->link($status);
            $link->forceFill(['decided_by' => $this->parentOwner->id, 'decided_at' => now()->subDays(3)->startOfSecond()])->save();
            $before = $link->fresh()->only(['status', 'decided_by', 'decided_at']);

            $this->actingAs($this->childOwner)->delete('/business/'.$this->child->uuid.'/relationships/'.$link->id)
                ->assertSessionHasErrors(['status' => $status === 'ended' ? 'That link has already ended.' : 'That request was declined, so there is no link to end.']);
            $this->assertEquals($before, $link->fresh()->only(['status', 'decided_by', 'decided_at']), $status);
        }
    }

    public function test_a_waiting_request_can_still_be_withdrawn_by_ending_it(): void
    {
        $link = $this->link('pending');

        $this->actingAs($this->childOwner)->delete('/business/'.$this->child->uuid.'/relationships/'.$link->id)
            ->assertSessionHas('status', 'The link was ended.');
        $this->assertSame('ended', $link->fresh()->status);
    }

    public function test_end_through_an_unrelated_business_is_not_found(): void
    {
        $link = $this->link('confirmed');
        $stranger = User::factory()->withPersonalTeam()->create();
        $elsewhere = $this->business($stranger, 'Unrelated Co');

        $this->actingAs($stranger)->delete('/business/'.$elsewhere->uuid.'/relationships/'.$link->id)->assertNotFound();
        $this->assertSame('confirmed', $link->fresh()->status);
    }

    public function test_end_by_a_member_who_administers_neither_side_is_forbidden(): void
    {
        $link = $this->link('confirmed');
        $member = User::factory()->withPersonalTeam()->create();
        $this->child->users()->attach($member, ['role' => 'member']);

        $this->actingAs($member)->delete('/business/'.$this->child->uuid.'/relationships/'.$link->id)->assertForbidden();
        $this->assertSame('confirmed', $link->fresh()->status);
    }
}
