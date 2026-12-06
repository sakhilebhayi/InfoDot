<?php

namespace Tests\Feature\Connect;

use App\Actions\Jetstream\RemoveTeamMember;
use App\Actions\Teams\TransferTeamOwnership;
use App\Models\Team;
use App\Models\User;
use App\Services\Connect\EventOutbox;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Jetstream\Actions\UpdateTeamMemberRole;
use Laravel\Jetstream\Events\TeamMemberAdded;
use Laravel\Passport\Passport;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Lcobucci\JWT\Validation\Constraint\SignedWith;
use Tests\Feature\Platforms\PlatformTestCase;

/**
 * R-81: people and company changes become events in one envelope, written with the change and delivered to the
 * platforms that should hear, with retries. Nothing happens until Connect is on and a platform is named.
 */
class EventOutboxTest extends PlatformTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['connect.enabled' => true, 'connect.event_platforms' => ['files', 'forms']]);
        Http::fake(['*' => Http::response(['ok' => true])]);
    }

    private function outbox(): EventOutbox
    {
        return app(EventOutbox::class);
    }

    /** @return Collection<int, object> */
    private function rows(?string $type = null)
    {
        return DB::table('connect_outbox')->when($type, fn ($q) => $q->where('type', $type))->orderBy('id')->get();
    }

    /** @return array<string, mixed> */
    private function envelope(object $row): array
    {
        return json_decode($row->payload, true);
    }

    /** A person joins the company, as the add-member and join-link actions announce it (licences are another test's business). */
    private function join(Team $team, string $role = 'member'): User
    {
        $person = $this->memberOf($team, $role);
        TeamMemberAdded::dispatch($team, $person);

        return $person;
    }

    private function companyWithForms(): Team
    {
        $team = $this->company();
        $this->activatePlatforms($team, 'forms');
        DB::table('connect_outbox')->delete();

        return $team;
    }

    public function test_nothing_is_recorded_while_connect_is_off(): void
    {
        config(['connect.enabled' => false]);
        $team = $this->company();
        $this->activatePlatforms($team, 'forms');

        $this->join($team);

        $this->assertSame(0, DB::table('connect_outbox')->count());
        Http::assertNothingSent();
    }

    public function test_nothing_is_recorded_until_a_platform_is_named(): void
    {
        config(['connect.event_platforms' => []]);
        $team = $this->companyWithForms();

        $this->join($team);

        $this->assertSame(0, DB::table('connect_outbox')->count());
    }

    public function test_someone_joining_is_told_to_the_platforms_the_company_holds_by_uuid(): void
    {
        $team = $this->companyWithForms();
        $person = $this->join($team, 'manager');

        $rows = $this->rows(EventOutbox::MEMBER_ADDED);
        // Files is a core platform every company holds; Forms was switched on.
        $this->assertSame(['files', 'forms'], $rows->pluck('platform_key')->sort()->values()->all());
        $this->assertCount(1, $rows->pluck('event_id')->unique());

        $envelope = $this->envelope($rows[0]);
        $this->assertSame($rows[0]->event_id, $envelope['id']);
        $this->assertSame('member.added', $envelope['type']);
        $this->assertSame(1, $envelope['version']);
        $this->assertSame($team->uuid, $envelope['company_uuid']);
        $this->assertSame($person->uuid, $envelope['person_uuid']);
        $this->assertSame(['role' => 'editor', 'infodot_role' => 'manager'], $envelope['data']);
        $this->assertIsInt($envelope['sequence']);
        $this->assertStringNotContainsString($person->email, $rows[0]->payload);
    }

    public function test_a_platform_the_company_does_not_hold_is_not_told(): void
    {
        $team = $this->company();
        DB::table('connect_outbox')->delete();

        $this->join($team);

        $this->assertSame(['files'], $this->rows(EventOutbox::MEMBER_ADDED)->pluck('platform_key')->all());
    }

    public function test_a_role_change_and_a_removal_are_events(): void
    {
        $team = $this->companyWithForms();
        $member = $this->memberOf($team, 'member');
        DB::table('connect_outbox')->delete();

        app(UpdateTeamMemberRole::class)->update($team->owner, $team, $member->id, 'admin');
        $changed = $this->envelope($this->rows(EventOutbox::MEMBER_ROLE_CHANGED)[0]);
        $this->assertSame(['role' => 'admin', 'infodot_role' => 'admin'], $changed['data']);
        $this->assertSame($member->uuid, $changed['person_uuid']);

        app(RemoveTeamMember::class)->remove($team->owner, $team->fresh(), $member->fresh());
        $removed = $this->envelope($this->rows(EventOutbox::MEMBER_REMOVED)[0]);
        $this->assertSame($member->uuid, $removed['person_uuid']);
        $this->assertSame([], $removed['data']);
        $this->assertGreaterThan($changed['sequence'], $removed['sequence']);
    }

    public function test_a_change_of_owner_is_two_role_changes(): void
    {
        $team = $this->companyWithForms();
        $owner = $team->owner;
        $next = $this->memberOf($team, 'admin');
        DB::table('connect_outbox')->delete();

        app(TransferTeamOwnership::class)->transfer($owner, $team, $next);

        $byPerson = $this->rows(EventOutbox::MEMBER_ROLE_CHANGED)->where('platform_key', 'forms')->map(fn ($row) => $this->envelope($row))->keyBy('person_uuid');

        $this->assertSame('owner', $byPerson[$next->uuid]['data']['infodot_role']);
        $this->assertNotSame('owner', $byPerson[$owner->uuid]['data']['infodot_role']);
    }

    public function test_a_new_a_renamed_and_a_closed_company_are_events(): void
    {
        $team = $this->company('Northwind Freight');
        $created = $this->rows(EventOutbox::COMPANY_CREATED);
        $this->assertSame(['files'], $created->pluck('platform_key')->all());
        $this->assertSame(['name' => 'Northwind Freight'], $this->envelope($created[0])['data']);

        $this->activatePlatforms($team, 'forms');
        $team->forceFill(['name' => 'Northwind Logistics'])->save();
        $updated = $this->envelope($this->rows(EventOutbox::COMPANY_UPDATED)->firstWhere('platform_key', 'forms'));
        $this->assertSame(['name' => 'Northwind Logistics', 'changed' => ['name']], $updated['data']);
        $this->assertNull($updated['person_uuid']);

        $team->delete();
        // A closed company holds nothing any more, so every subscribed platform is told.
        $this->assertSame(['files', 'forms'], $this->rows(EventOutbox::COMPANY_CLOSED)->pluck('platform_key')->sort()->values()->all());
    }

    public function test_a_changed_business_profile_is_an_event_only_for_the_details_platforms_are_given(): void
    {
        $team = $this->companyWithForms();
        $profile = $team->profileOrNew();
        $profile->fill(['trading_name' => 'Northwind', 'vat_number' => '4123456789'])->save();

        $data = $this->envelope($this->rows(EventOutbox::COMPANY_UPDATED)[0])['data'];
        $this->assertEqualsCanonicalizing(['trading_name', 'vat_number'], $data['changed']);
        // Which details changed, never the details themselves: a platform reads them from the context interface.
        $this->assertStringNotContainsString('4123456789', $this->rows()[0]->payload);

        DB::table('connect_outbox')->delete();
        $profile->fill(['description' => 'We move freight.'])->save();
        $this->assertSame(0, DB::table('connect_outbox')->count());
    }

    public function test_switching_business_follows_the_person(): void
    {
        $team = $this->companyWithForms();
        $member = $this->memberOf($team);
        $personal = $member->ownedTeams()->where('personal_team', true)->firstOrFail();
        DB::table('connect_outbox')->delete();

        $member->forceFill(['current_team_id' => $personal->id])->save();

        $rows = $this->rows(EventOutbox::ACTIVE_BUSINESS_CHANGED);
        $this->assertSame(['files', 'forms'], $rows->pluck('platform_key')->sort()->values()->all());
        $envelope = $this->envelope($rows[0]);
        $this->assertNull($envelope['company_uuid']);
        $this->assertSame($member->uuid, $envelope['person_uuid']);
        $this->assertSame(['active_company_uuid' => $personal->uuid, 'previous_company_uuid' => $team->uuid], $envelope['data']);
    }

    public function test_a_personal_workspace_tells_nobody(): void
    {
        $person = $this->person();
        DB::table('connect_outbox')->delete();
        $personal = $person->ownedTeams()->firstOrFail();

        $personal->forceFill(['name' => 'Renamed'])->save();

        $this->assertSame(0, DB::table('connect_outbox')->count());
    }

    public function test_only_live_platforms_on_the_central_sign_in_can_subscribe(): void
    {
        config(['connect.event_platforms' => ['files', 'charts', 'memory', 'infodot', 'nonsense', 'forms'], 'ecosystem.platforms.forms.active' => false]);

        $this->assertSame(['files'], $this->outbox()->subscribers());
    }

    public function test_an_event_is_delivered_with_a_token_the_platform_can_check(): void
    {
        $team = $this->companyWithForms();
        $this->outbox()->record(EventOutbox::COMPANY_UPDATED, $team, null, ['name' => 'X'], false);

        $this->assertSame(2, $this->outbox()->flush());
        $this->assertSame(0, DB::table('connect_outbox')->whereNull('sent_at')->count());

        Http::assertSent(function (Request $request) {
            if ($request->url() !== rtrim(config('ecosystem.platforms.forms.url'), '/').'/api/connect/v1/events') {
                return false;
            }

            $config = Configuration::forAsymmetricSigner(new Sha256, InMemory::file(Passport::keyPath('oauth-private.key')), InMemory::file(Passport::keyPath('oauth-public.key')));
            $token = $config->parser()->parse(substr($request->header('Authorization')[0], 7));

            return $config->validator()->validate($token, new SignedWith($config->signer(), $config->verificationKey()))
                && $token->claims()->get('aud') === ['forms'] && $token->claims()->get('azp') === 'infodot'
                && $token->claims()->get('scope') === 'events.deliver' && $request['type'] === 'company.updated';
        });
    }

    public function test_an_unreachable_platform_is_retried_later_and_nothing_is_lost(): void
    {
        $team = $this->companyWithForms();
        Http::swap(new Factory);
        Http::fake(fn () => throw new ConnectionException('down'));

        $this->outbox()->record(EventOutbox::COMPANY_UPDATED, $team, null, ['name' => 'X']);
        $this->assertSame(0, $this->outbox()->flush());

        $row = $this->rows()->firstWhere('platform_key', 'forms');
        $this->assertSame(1, $row->attempts);
        $this->assertSame('unreachable', $row->last_error);
        $this->assertNull($row->sent_at);
        $this->assertTrue(now()->lt($row->next_attempt_at));

        // Not due yet: nothing is tried.
        $this->assertSame(0, $this->outbox()->flush());
        $this->assertSame(1, $this->rows()->firstWhere('platform_key', 'forms')->attempts);

        $this->travel(31)->seconds();
        Http::swap(new Factory);
        Http::fake(['*' => Http::response(['ok' => true])]);
        $this->assertSame(2, $this->outbox()->flush());
    }

    public function test_a_later_event_waits_behind_an_earlier_one_for_the_same_company(): void
    {
        config(['connect.event_platforms' => ['forms']]);
        $team = $this->companyWithForms();
        Http::swap(new Factory);
        Http::fake(['*' => Http::sequence()->push('', 503)->push(['ok' => true])->push(['ok' => true])]);

        $this->outbox()->record(EventOutbox::COMPANY_UPDATED, $team, null, ['name' => 'First']);
        $this->outbox()->record(EventOutbox::COMPANY_UPDATED, $team, null, ['name' => 'Second']);

        $this->assertSame(0, $this->outbox()->flush());
        Http::assertSentCount(1);

        $this->travel(31)->seconds();
        $this->assertSame(2, $this->outbox()->flush());
        $sent = $this->rows()->sortBy('sent_at')->values();
        $this->assertSame('First', $this->envelope($sent[0])['data']['name']);
    }

    public function test_a_platform_with_no_receiver_is_written_down_after_three_tries(): void
    {
        config(['connect.event_platforms' => ['forms']]);
        $team = $this->companyWithForms();
        Http::swap(new Factory);
        Http::fake(['*' => Http::response('', 404)]);

        $this->outbox()->record(EventOutbox::COMPANY_UPDATED, $team, null, []);

        foreach ([0, 31, 121] as $wait) {
            $this->travel($wait)->seconds();
            $this->outbox()->flush();
        }

        $row = $this->rows()[0];
        $this->assertNotNull($row->sent_at);
        $this->assertSame(EventOutbox::NOT_IMPLEMENTED, $row->last_error);
    }

    public function test_a_refused_event_is_parked_and_can_be_retried(): void
    {
        config(['connect.event_platforms' => ['forms']]);
        $team = $this->companyWithForms();
        Http::swap(new Factory);
        Http::fake(['*' => Http::sequence()->push('', 422)->push(['ok' => true])]);

        $this->outbox()->record(EventOutbox::COMPANY_UPDATED, $team, null, []);
        $this->outbox()->flush();

        $row = $this->rows()[0];
        $this->assertNotNull($row->failed_at);
        $this->assertSame('HTTP 422', $row->last_error);

        $this->assertTrue($this->outbox()->retry($row->id));
        $this->assertSame(1, $this->outbox()->flush());
    }

    public function test_the_flush_command_runs_under_the_essential_only_schedule(): void
    {
        $this->assertContains('connect:flush-events', config('dot_cron.essential'));
        $this->artisan('connect:flush-events')->assertSuccessful();
    }
}
