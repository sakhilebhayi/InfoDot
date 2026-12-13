<?php

namespace Tests\Feature\CommandsActions;

use App\Actions\Jetstream\InviteTeamMember;
use App\Models\OnboardingEvent;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\TeamLicence;
use App\Models\TeamLicenceEvent;
use App\Models\User;
use App\Models\UserNotice;
use App\Rules\DeliverableEmailDomain;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Laravel\Jetstream\Events\InvitingTeamMember;
use Laravel\Jetstream\Mail\TeamInvitation as TeamInvitationMail;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

/**
 * Refactoring Phase 5d: pins InviteTeamMember as it is today: who may invite and as what, every refusal word for word with its error
 * bag, what is stored (the invitation, the ledger events, the onboarding step), the mail and the in-app notice, the clean-up when the
 * mail is refused, and resending (seat rules, a new expiry, and putting the old expiry back when the mail fails).
 */
class InviteTeamMemberPinTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Team $company;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        Carbon::setTestNow('2026-12-10 10:00:00');
        config(['licensing.included_seats' => 1, 'licensing.pending_invitations_reserve_a_seat' => true, 'licensing.invitation_days' => 14]);

        $this->owner = User::factory()->create();
        $this->company = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false, 'name' => 'Ledger Works']);
        $this->owner->forceFill(['current_team_id' => $this->company->id])->save();
        TeamLicence::create(['team_id' => $this->company->id, 'purchased_seats' => 5, 'payment_status' => 'active']);
    }

    private function action(): InviteTeamMember
    {
        return app(InviteTeamMember::class);
    }

    private function withRole(string $role): User
    {
        $user = User::factory()->create();
        $this->company->users()->attach($user, ['role' => $role]);
        $this->company->unsetRelation('users');

        return $user;
    }

    /** Runs the call and returns the refusal it raised. */
    private function refusal(callable $attempt): ValidationException
    {
        try {
            $attempt();
        } catch (ValidationException $e) {
            return $e;
        }

        $this->fail('No refusal was raised.');
    }

    private function inviteRefusal(string $email, ?string $role = 'member', ?User $by = null): ValidationException
    {
        return $this->refusal(fn () => $this->action()->invite($by ?? $this->owner, $this->company, $email, $role));
    }

    public function test_an_invitation_is_stored_mailed_and_recorded(): void
    {
        Event::fake([InvitingTeamMember::class]);

        $this->action()->invite($this->owner, $this->company, 'colleague@infodot.co.za', 'admin');

        $invitation = TeamInvitation::where('team_id', $this->company->id)->sole();
        $this->assertSame(['colleague@infodot.co.za', 'admin'], [$invitation->email, $invitation->role]);
        $this->assertTrue($invitation->expires_at->equalTo(now()->addDays(14)));

        Mail::assertSent(TeamInvitationMail::class, 1);
        Mail::assertSent(TeamInvitationMail::class, fn (TeamInvitationMail $mail) => $mail->hasTo('colleague@infodot.co.za') && $mail->invitation->is($invitation));
        Event::assertDispatched(InvitingTeamMember::class, fn ($e) => $e->team->is($this->company) && $e->email === 'colleague@infodot.co.za' && $e->role === 'admin');

        $event = TeamLicenceEvent::where('team_id', $this->company->id)->sole();
        $this->assertSame(['invited', 'colleague@infodot.co.za', $this->owner->id], [$event->type, $event->subject, (int) $event->actor_id]);

        $this->assertTrue(OnboardingEvent::where(['user_id' => $this->owner->id, 'step' => 'team_invited', 'team_id' => $this->company->id])->exists());
        $this->assertSame(0, UserNotice::count(), 'Nobody with that address has an account, so no in-app notice.');
    }

    public function test_the_old_editor_role_is_stored_as_member(): void
    {
        $this->action()->invite($this->owner, $this->company, 'editor@infodot.co.za', 'editor');

        $this->assertSame('member', TeamInvitation::where('email', 'editor@infodot.co.za')->value('role'));
    }

    public function test_a_confirmed_account_with_that_address_gets_an_in_app_notice_matched_without_case(): void
    {
        $invitee = User::factory()->create(['email' => 'Known.Person@infodot.co.za']);

        $this->action()->invite($this->owner, $this->company, 'known.person@INFODOT.co.za', 'member');

        $invitation = TeamInvitation::sole();
        $notice = UserNotice::where('user_id', $invitee->id)->sole();
        $this->assertSame([UserNotice::TEAM_INVITATION, 'invitation', $invitation->id, 'inv:'.$invitation->id], [$notice->kind, $notice->subject_type, (int) $notice->subject_id, $notice->ref]);
        Mail::assertSent(TeamInvitationMail::class, 1);
    }

    public function test_an_unconfirmed_account_with_that_address_gets_no_in_app_notice(): void
    {
        User::factory()->unverified()->create(['email' => 'unconfirmed@infodot.co.za']);

        $this->action()->invite($this->owner, $this->company, 'unconfirmed@infodot.co.za', 'member');

        $this->assertSame(1, TeamInvitation::count());
        $this->assertSame(0, UserNotice::count());
    }

    public function test_a_personal_workspace_cannot_invite_anyone(): void
    {
        $personal = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => true]);

        $this->expectException(AuthorizationException::class);
        $this->action()->invite($this->owner, $personal, 'x@infodot.co.za', 'member');
    }

    public function test_a_plain_member_cannot_invite(): void
    {
        $member = $this->withRole('member');

        try {
            $this->action()->invite($member, $this->company, 'x@infodot.co.za', 'member');
            $this->fail('A member invited someone.');
        } catch (AuthorizationException) {
            $this->assertSame(0, TeamInvitation::count());
        }
    }

    public function test_the_roles_each_inviter_may_give_are_named_in_the_refusal(): void
    {
        $owner = $this->inviteRefusal('x@infodot.co.za', 'boss');
        $this->assertSame(['role' => ['You can invite people as admin, manager, member only.']], $owner->errors());
        $this->assertSame('addTeamMember', $owner->errorBag);

        $admin = $this->inviteRefusal('x@infodot.co.za', 'admin', $this->withRole('admin'));
        $this->assertSame(['role' => ['You can invite people as manager, member only.']], $admin->errors());

        $manager = $this->inviteRefusal('x@infodot.co.za', 'manager', $this->withRole('manager'));
        $this->assertSame(['role' => ['You can invite people as member only.']], $manager->errors());

        $this->assertSame(0, TeamInvitation::count());
        Mail::assertNothingSent();
    }

    public function test_an_admin_and_a_manager_may_invite_within_their_roles(): void
    {
        $this->action()->invite($this->withRole('admin'), $this->company, 'by-admin@infodot.co.za', 'manager');
        $this->action()->invite($this->withRole('manager'), $this->company, 'by-manager@infodot.co.za', 'member');

        $this->assertSame(['by-admin@infodot.co.za' => 'manager', 'by-manager@infodot.co.za' => 'member'], TeamInvitation::orderBy('id')->pluck('role', 'email')->all());
    }

    public function test_address_and_role_validation_messages(): void
    {
        $this->assertSame(['email' => ['The email field is required.']], $this->inviteRefusal('')->errors());
        $this->assertSame(['email' => ['The email must be a valid email address.']], $this->inviteRefusal('not-an-email')->errors());
        $missingRole = $this->inviteRefusal('x@infodot.co.za', null);
        $this->assertSame(['role' => ['The role field is required.']], $missingRole->errors());
        $this->assertSame('addTeamMember', $missingRole->errorBag);
    }

    public function test_a_reserved_domain_is_refused_with_its_own_message_when_the_block_is_on(): void
    {
        config(['auth.block_reserved_email_domains' => true]);

        $this->assertSame(['email' => [DeliverableEmailDomain::MESSAGE]], $this->inviteRefusal('someone@example.com')->errors());
        $this->assertSame(
            'Please use a real email address that can receive mail: addresses on example, test, invalid and localhost domains are not accepted.',
            DeliverableEmailDomain::MESSAGE,
        );
    }

    public function test_an_address_already_invited_is_refused(): void
    {
        $this->action()->invite($this->owner, $this->company, 'twice@infodot.co.za', 'member');

        $e = $this->inviteRefusal('twice@infodot.co.za');
        $this->assertSame(['email' => ['This person has already been invited to the company.']], $e->errors());
        $this->assertSame('addTeamMember', $e->errorBag);
        $this->assertSame(1, TeamInvitation::count());
    }

    public function test_an_invitation_to_the_same_address_in_another_company_is_not_a_clash(): void
    {
        $otherOwner = User::factory()->create();
        $other = Team::factory()->create(['user_id' => $otherOwner->id, 'personal_team' => false]);
        $other->teamInvitations()->create(['email' => 'shared@infodot.co.za', 'role' => 'member']);

        $this->action()->invite($this->owner, $this->company, 'shared@infodot.co.za', 'member');

        $this->assertSame(1, TeamInvitation::where('team_id', $this->company->id)->count());
    }

    public function test_an_expired_invitation_to_the_same_address_is_replaced(): void
    {
        $old = $this->company->teamInvitations()->create(['email' => 'back@infodot.co.za', 'role' => 'member']);
        $old->forceFill(['expires_at' => now()->subMinute()])->save();

        $this->action()->invite($this->owner, $this->company, 'back@infodot.co.za', 'manager');

        $this->assertNull(TeamInvitation::find($old->id));
        $this->assertSame('manager', TeamInvitation::where('email', 'back@infodot.co.za')->sole()->role);
    }

    public function test_someone_already_in_the_company_is_refused_including_the_owner(): void
    {
        $member = $this->withRole('member');

        $this->assertSame(['email' => ['This person is already in the company.']], $this->inviteRefusal($member->email)->errors());
        $this->assertSame(['email' => ['This person is already in the company.']], $this->inviteRefusal($this->owner->email)->errors());
        $this->assertSame(0, TeamInvitation::count());
    }

    /** Defect fix: a member's address written with different capitals is still "already in the company". */
    public function test_the_already_in_the_company_check_ignores_capitals(): void
    {
        $member = User::factory()->create(['email' => 'case@infodot.co.za']);
        $this->company->users()->attach($member, ['role' => 'member']);

        $this->assertSame(['email' => ['This person is already in the company.']], $this->inviteRefusal('CASE@infodot.co.za')->errors());
        $this->assertSame(['email' => ['This person is already in the company.']], $this->inviteRefusal(strtoupper($this->owner->email))->errors());
        $this->assertSame(0, TeamInvitation::count());
    }

    public function test_a_full_company_refuses_and_records_the_block(): void
    {
        TeamLicence::where('team_id', $this->company->id)->update(['purchased_seats' => 0]);

        $e = $this->inviteRefusal('one-too-many@infodot.co.za');

        $this->assertSame('addTeamMember', $e->errorBag);
        $this->assertSame(['email'], array_keys($e->errors()));
        $this->assertStringStartsWith('Ledger Works has no licence left: 1 licence, 1 in use.', $e->errors()['email'][0]);
        $this->assertSame(0, TeamInvitation::count());
        Mail::assertNothingSent();
        $blocked = TeamLicenceEvent::where('team_id', $this->company->id)->sole();
        $this->assertSame(['blocked', 'one-too-many@infodot.co.za', ['capacity' => 1, 'people' => 1, 'reserved' => 0]], [$blocked->type, $blocked->subject, $blocked->details]);
        $this->assertFalse(OnboardingEvent::where('step', 'team_invited')->exists());
    }

    public function test_a_refused_mail_removes_the_invitation_frees_the_seat_and_says_so(): void
    {
        Log::spy();
        Mail::shouldReceive('to')->once()->andThrow(new TransportException('Connection refused'));
        $invitee = User::factory()->create(['email' => 'unlucky@infodot.co.za']);

        $e = $this->inviteRefusal('unlucky@infodot.co.za');

        $this->assertSame(['email' => ['The invitation email could not be sent just now, so nobody was invited. Please try again in a few minutes.']], $e->errors());
        $this->assertSame('addTeamMember', $e->errorBag);
        $this->assertSame(0, TeamInvitation::count());
        $this->assertSame(['invited', 'invitation_cancelled'], TeamLicenceEvent::orderBy('id')->pluck('type')->all());
        $this->assertSame(['reason' => 'email_not_sent'], TeamLicenceEvent::where('type', 'invitation_cancelled')->sole()->details);
        $this->assertSame(0, UserNotice::where('user_id', $invitee->id)->count(), 'Nobody is told about an invitation that is gone.');
        $this->assertFalse(OnboardingEvent::where('step', 'team_invited')->exists(), 'Defect fix: nobody was invited, so the onboarding step is not recorded.');
        Log::shouldHaveReceived('error')->with('team.invitation_mail_failed', ['category' => 'mail', 'team_id' => $this->company->id, 'exception' => TransportException::class])->once();
    }

    public function test_resending_a_live_invitation_renews_its_expiry_and_mails_it_again_without_a_seat_check(): void
    {
        $invitation = $this->company->teamInvitations()->create(['email' => 'again@infodot.co.za', 'role' => 'member']);
        $this->travel(3)->days();
        TeamLicence::where('team_id', $this->company->id)->update(['purchased_seats' => 0]);   // full now, but this one already holds its seat

        $this->action()->resend($this->owner, $this->company, $invitation);

        $this->assertTrue($invitation->fresh()->expires_at->equalTo(now()->addDays(14)));
        Mail::assertSent(TeamInvitationMail::class, fn (TeamInvitationMail $mail) => $mail->hasTo('again@infodot.co.za'));
        $this->assertSame(0, TeamLicenceEvent::count(), 'A live invitation is renewed outside the ledger.');
    }

    public function test_resending_an_expired_invitation_goes_through_the_ledger(): void
    {
        $invitation = $this->company->teamInvitations()->create(['email' => 'late@infodot.co.za', 'role' => 'member']);
        $this->travel(15)->days();

        $this->action()->resend($this->owner, $this->company, $invitation);

        $this->assertFalse($invitation->fresh()->isExpired());
        $event = TeamLicenceEvent::sole();
        $this->assertSame(['invited', 'late@infodot.co.za'], [$event->type, $event->subject]);
    }

    public function test_resending_an_expired_invitation_into_a_full_company_is_refused_and_nothing_changes(): void
    {
        $invitation = $this->company->teamInvitations()->create(['email' => 'late@infodot.co.za', 'role' => 'member']);
        $this->travel(15)->days();
        $before = $invitation->fresh()->expires_at;
        TeamLicence::where('team_id', $this->company->id)->update(['purchased_seats' => 0]);

        $e = $this->refusal(fn () => $this->action()->resend($this->owner, $this->company, $invitation));

        $this->assertSame(['email'], array_keys($e->errors()));
        $this->assertTrue($invitation->fresh()->expires_at->equalTo($before));
        Mail::assertNothingSent();
    }

    public function test_a_refused_resend_mail_puts_the_old_expiry_back(): void
    {
        $invitation = $this->company->teamInvitations()->create(['email' => 'again@infodot.co.za', 'role' => 'member']);
        $before = $invitation->fresh()->expires_at;
        $this->travel(2)->days();
        Log::spy();
        Mail::shouldReceive('to')->once()->andThrow(new TransportException('Connection refused'));

        $e = $this->refusal(fn () => $this->action()->resend($this->owner, $this->company, $invitation));

        $this->assertSame(['email' => ['The invitation email could not be sent just now, so nothing changed. Please try again in a few minutes.']], $e->errors());
        $this->assertSame('addTeamMember', $e->errorBag);
        $this->assertTrue($invitation->fresh()->expires_at->equalTo($before));
        Log::shouldHaveReceived('error')->with('team.invitation_mail_failed', ['category' => 'mail', 'team_id' => $this->company->id, 'exception' => TransportException::class])->once();
    }

    public function test_resending_another_companys_invitation_is_not_found(): void
    {
        $otherOwner = User::factory()->create();
        $other = Team::factory()->create(['user_id' => $otherOwner->id, 'personal_team' => false]);
        $foreign = $other->teamInvitations()->create(['email' => 'theirs@infodot.co.za', 'role' => 'member']);

        $this->expectException(NotFoundHttpException::class);
        $this->action()->resend($this->owner, $this->company, $foreign);
    }

    public function test_a_member_may_not_resend(): void
    {
        $invitation = $this->company->teamInvitations()->create(['email' => 'again@infodot.co.za', 'role' => 'member']);

        $this->expectException(AuthorizationException::class);
        $this->action()->resend($this->withRole('member'), $this->company, $invitation);
    }
}
