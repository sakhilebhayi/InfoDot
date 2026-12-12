<?php

namespace Tests\Feature\CommandsActions;

use App\Actions\Jetstream\JoinByInviteLink;
use App\Models\LicenceAssignment;
use App\Models\Team;
use App\Models\TeamInviteLink;
use App\Models\TeamLicence;
use App\Models\TeamLicenceEvent;
use App\Models\User;
use App\Services\Licensing\SeatLimitReached;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Laravel\Jetstream\Events\AddingTeamMember;
use Laravel\Jetstream\Events\TeamMemberAdded;
use Tests\TestCase;

/**
 * Refactoring Phase 5d: pins JoinByInviteLink as it is today: the one refusal message and its key, which link states it covers, that
 * someone already in the company is let through without using the link, what a join stores (the use, the member role, the licence
 * row, the ledger event), which events fire, and the seat refusal (keyed on email, recorded as blocked). Also the HTTP entry point.
 */
class JoinByInviteLinkPinTest extends TestCase
{
    use RefreshDatabase;

    private const REFUSAL = ['link' => ['This link no longer works.']];

    private User $owner;

    private Team $company;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        Carbon::setTestNow('2026-12-10 10:00:00');
        config(['licensing.included_seats' => 1]);

        $this->owner = User::factory()->create();
        $this->company = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false, 'name' => 'Ledger Works']);
        $this->owner->forceFill(['current_team_id' => $this->company->id])->save();
        TeamLicence::create(['team_id' => $this->company->id, 'purchased_seats' => 5, 'payment_status' => 'active']);
    }

    private function action(): JoinByInviteLink
    {
        return app(JoinByInviteLink::class);
    }

    /** @return array{0: TeamInviteLink, 1: string} */
    private function link(?int $maxUses = null): array
    {
        return TeamInviteLink::issue($this->company, $this->owner, 7, $maxUses);
    }

    private function refusalOf(User $user, TeamInviteLink $link): ValidationException
    {
        try {
            $this->action()->join($user, $link);
        } catch (ValidationException $e) {
            return $e;
        }

        $this->fail('The join was not refused.');
    }

    public function test_a_person_joins_as_a_member_and_everything_is_recorded(): void
    {
        Event::fake([AddingTeamMember::class, TeamMemberAdded::class]);
        [$link] = $this->link();
        $person = User::factory()->create();

        $team = $this->action()->join($person, $link);

        $this->assertTrue($team->is($this->company));
        $this->assertSame('member', $this->company->fresh()->users()->whereKey($person->id)->first()->membership->role);
        $this->assertSame(1, $link->fresh()->uses);
        $this->assertSame(LicenceAssignment::ACTIVE, LicenceAssignment::where(['team_id' => $this->company->id, 'user_id' => $person->id])->sole()->state);
        $event = TeamLicenceEvent::where('team_id', $this->company->id)->sole();
        $this->assertSame(['joined', 'via invitation link', $person->id], [$event->type, $event->subject, (int) $event->actor_id]);
        Event::assertDispatched(AddingTeamMember::class, fn ($e) => $e->team->is($this->company) && $e->user->is($person));
        Event::assertDispatched(TeamMemberAdded::class, fn ($e) => $e->team->is($this->company) && $e->user->is($person));
        Mail::assertNothingSent();
    }

    public function test_someone_already_in_the_company_is_let_through_and_no_use_is_counted(): void
    {
        Event::fake([AddingTeamMember::class, TeamMemberAdded::class]);
        [$link] = $this->link();
        $member = User::factory()->create();
        $this->company->users()->attach($member, ['role' => 'admin']);

        $this->assertTrue($this->action()->join($member, $link)->is($this->company));
        $this->assertTrue($this->action()->join($this->owner, $link)->is($this->company));

        $this->assertSame(0, $link->fresh()->uses);
        $this->assertSame('admin', $this->company->fresh()->users()->whereKey($member->id)->first()->membership->role, 'The role is not changed.');
        $this->assertSame(0, TeamLicenceEvent::count());
        Event::assertNotDispatched(AddingTeamMember::class);
        Event::assertNotDispatched(TeamMemberAdded::class);
    }

    public function test_someone_already_in_is_let_through_even_on_a_revoked_link(): void
    {
        [$link] = $this->link();
        $link->forceFill(['revoked_at' => now()])->save();

        $this->assertTrue($this->action()->join($this->owner, $link)->is($this->company));
    }

    public function test_a_link_into_a_personal_workspace_is_refused(): void
    {
        $personal = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => true]);
        [$link] = TeamInviteLink::issue($personal, $this->owner);

        $e = $this->refusalOf(User::factory()->create(), $link);

        $this->assertSame(self::REFUSAL, $e->errors());
        $this->assertSame('default', $e->errorBag);
        $this->assertSame(0, $link->fresh()->uses);
    }

    public function test_a_link_whose_company_is_gone_is_refused(): void
    {
        $link = new TeamInviteLink(['team_id' => 999999, 'token_hash' => str_repeat('a', 64), 'role' => 'member', 'uses' => 0, 'expires_at' => now()->addDay()]);

        $this->assertSame(self::REFUSAL, $this->refusalOf(User::factory()->create(), $link)->errors());
    }

    public function test_revoked_expired_and_used_up_links_are_refused_with_the_same_words_and_nothing_is_stored(): void
    {
        Event::fake([AddingTeamMember::class, TeamMemberAdded::class]);
        [$revoked] = $this->link();
        $revoked->forceFill(['revoked_at' => now()])->save();
        [$expired] = $this->link();
        $expired->forceFill(['expires_at' => now()->subSecond()])->save();
        [$usedUp] = $this->link(1);
        $usedUp->forceFill(['uses' => 1])->save();

        foreach ([$revoked, $expired, $usedUp] as $link) {
            $person = User::factory()->create();
            $this->assertSame(self::REFUSAL, $this->refusalOf($person, $link)->errors());
            $this->assertFalse($this->company->fresh()->hasUser($person));
        }

        $this->assertSame([0, 0, 1], [$revoked->fresh()->uses, $expired->fresh()->uses, $usedUp->fresh()->uses]);
        $this->assertSame(0, LicenceAssignment::count());
        $this->assertSame(0, TeamLicenceEvent::count());
        // Defect fix: "adding a member" is announced only once the link has been read again and accepted.
        Event::assertNotDispatched(AddingTeamMember::class);
        Event::assertNotDispatched(TeamMemberAdded::class);
    }

    public function test_the_link_is_read_again_so_a_stale_copy_cannot_overrun_its_limit(): void
    {
        [$link] = $this->link(1);
        $stale = TeamInviteLink::find($link->id);
        $this->action()->join(User::factory()->create(), $link);

        $this->assertSame(0, $stale->uses, 'The copy in hand still shows a use left.');
        $this->assertSame(self::REFUSAL, $this->refusalOf(User::factory()->create(), $stale)->errors());
        $this->assertSame(1, $link->fresh()->uses);
    }

    public function test_a_link_deleted_after_it_was_loaded_is_refused(): void
    {
        [$link] = $this->link();
        TeamInviteLink::whereKey($link->id)->delete();

        $this->assertSame(self::REFUSAL, $this->refusalOf(User::factory()->create(), $link)->errors());
    }

    public function test_a_full_company_refuses_on_the_email_key_and_records_the_block(): void
    {
        Event::fake([AddingTeamMember::class]);
        TeamLicence::where('team_id', $this->company->id)->update(['purchased_seats' => 0]);
        [$link] = $this->link();
        $person = User::factory()->create();

        $e = $this->refusalOf($person, $link);

        $this->assertInstanceOf(SeatLimitReached::class, $e);
        $this->assertSame(['email'], array_keys($e->errors()));
        $this->assertStringStartsWith('Ledger Works has no licence left: 1 licence, 1 in use.', $e->errors()['email'][0]);
        $this->assertSame('addTeamMember', $e->errorBag);
        $this->assertSame(0, $link->fresh()->uses);
        $this->assertFalse($this->company->fresh()->hasUser($person));
        $blocked = TeamLicenceEvent::sole();
        $this->assertSame(['blocked', 'via invitation link', $person->id, ['capacity' => 1, 'people' => 1, 'reserved' => 0]], [$blocked->type, $blocked->subject, (int) $blocked->actor_id, $blocked->details]);
        Event::assertNotDispatched(AddingTeamMember::class);
    }

    public function test_the_join_page_switches_the_person_into_the_company_with_a_banner(): void
    {
        [, $token] = $this->link();
        $person = User::factory()->create();

        $this->actingAs($person)->post(route('join.accept', $token))
            ->assertRedirect(config('fortify.home'))
            ->assertSessionHas('flash.banner', 'You joined Ledger Works.');

        $this->assertSame($this->company->id, $person->fresh()->current_team_id);
    }

    public function test_the_join_page_returns_a_refusal_to_the_link_page_with_its_errors(): void
    {
        TeamLicence::where('team_id', $this->company->id)->update(['purchased_seats' => 0]);
        [, $token] = $this->link();

        $this->actingAs(User::factory()->create())->post(route('join.accept', $token))
            ->assertRedirect(route('join.show', $token))
            ->assertSessionHasErrors('email');
    }

    public function test_the_join_page_sends_a_stranger_with_a_dead_link_back_without_calling_the_action(): void
    {
        [$link, $token] = $this->link();
        $link->forceFill(['revoked_at' => now()])->save();

        $this->actingAs(User::factory()->create())->post(route('join.accept', $token))
            ->assertRedirect(route('join.show', $token))
            ->assertSessionHasNoErrors();
    }

    public function test_the_join_page_answers_not_found_for_a_made_up_token(): void
    {
        $this->actingAs(User::factory()->create())->post(route('join.accept', str_repeat('a', 48)))->assertNotFound();
    }
}
