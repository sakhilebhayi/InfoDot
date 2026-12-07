<?php

namespace Tests\Feature\Connect;

use App\Models\ConnectCompanyLink;
use App\Models\DotPlatform;
use App\Models\SsoPlatformSession;
use App\Models\User;
use App\Services\Connect\EventOutbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Feature\Platforms\PlatformTestCase;

/**
 * R-81 Phase 3 on InfoDot: a company can see how its platforms work together and stop a pair sharing; a business
 * chosen inside a platform is recorded here so it follows the person; and the registry says what can open what.
 */
class ConnectedPlatformsTest extends PlatformTestCase
{
    private const SHEET = 'sheet-service-secret-for-tests';

    private const ANALYTICS = 'analytics-service-secret-for-tests';

    private const EXCHANGE = 'urn:ietf:params:oauth:grant-type:token-exchange';

    protected function setUp(): void
    {
        parent::setUp();

        config(['connect.enabled' => true, 'ecosystem.service_secrets' => ['sheet' => self::SHEET, 'analytics' => self::ANALYTICS], 'ecosystem.service_secrets_next' => []]);
        RateLimiter::clear('connect-token:sheet');
        RateLimiter::clear('connect-token:analytics');
        RateLimiter::clear('connect-context:sheet');
    }

    private function as(string $platform, string $secret): static
    {
        return $this->flushHeaders()->withHeaders(['Authorization' => 'Bearer '.$secret, 'X-Dot-Platform' => $platform]);
    }

    private function signIn(User $person, string $slug): void
    {
        $platform = DotPlatform::firstOrCreate(['slug' => $slug], ['name' => 'Dot.'.ucfirst($slug), 'domain' => "https://$slug.test", 'oauth_client_id' => 'client-'.$slug, 'redirect_uris' => [], 'scopes' => ['openid'], 'status' => 'active']);
        SsoPlatformSession::updateOrCreate(['user_id' => $person->id, 'dot_platform_id' => $platform->id], ['last_issued_at' => now()]);
    }

    /** A company that holds Sheet and Analytics (Files is core), its owner, and a member signed in to Sheet. */
    private function northwind(): array
    {
        $team = $this->company();
        $this->activatePlatforms($team, 'sheet', 'analytics');
        $member = $this->memberOf($team);
        $this->signIn($member, 'sheet');

        return [$team, $team->owner, $member];
    }

    private function page(User $user)
    {
        return $this->flushHeaders()->actingAs($user)->get('/connected-platforms');
    }

    // ---- the page -----------------------------------------------------------------------------------

    public function test_the_page_is_not_there_until_connect_is_switched_on(): void
    {
        [, $owner] = $this->northwind();
        config(['connect.enabled' => false]);

        $this->page($owner)->assertNotFound();
        $this->actingAs($owner)->get('/platforms')->assertOk()->assertDontSee('Connected platforms');
    }

    public function test_it_lists_the_pairs_the_company_holds_in_plain_words_with_no_secret_or_address(): void
    {
        [$team, $owner] = $this->northwind();
        config(['connect.connections.sheet.hr' => ['records.read']]);   // connected in general, but this company does not hold Dot.HR

        $this->page($owner)->assertOk()
            ->assertSee('Dot.Sheet')->assertSee('Dot.Files')->assertSee('Dot.Analytics')
            ->assertSee('opens files from the library for the person who asks')
            ->assertSee('reads totals and counts, never the records themselves')
            ->assertSee('Not used yet')->assertSee('Stop sharing')
            ->assertSee('data-pair="sheet:files"', false)->assertSee('data-pair="analytics:finance"', false)
            ->assertDontSee('data-pair="sheet:hr"', false)
            ->assertDontSee('documents.read')->assertDontSee('records.read')->assertDontSee('secret');

        $this->assertSame(0, ConnectCompanyLink::count(), 'looking writes nothing');
        $this->assertNotNull($team);
    }

    public function test_a_personal_workspace_and_a_company_with_no_pairs_say_so(): void
    {
        $this->page($this->person())->assertOk()->assertSee('Your personal workspace has nothing to share');

        config(['connect.connections' => ['sheet' => ['hr' => ['records.read']]]]);
        $bare = $this->company('Solo Traders');
        $this->page($bare->owner)->assertOk()->assertSee('share anything with each other yet');
    }

    public function test_a_member_reads_the_page_but_cannot_stop_or_start_sharing(): void
    {
        [$team, , $member] = $this->northwind();

        $this->page($member)->assertOk()->assertSee('Dot.Sheet')->assertDontSee('Stop sharing')
            ->assertSee('Only the owner and administrators');

        $this->actingAs($member)->post('/connected-platforms/stop', ['company' => $team->uuid, 'caller' => 'sheet', 'receiver' => 'files'])->assertForbidden();
        $this->assertSame(0, ConnectCompanyLink::count());
    }

    public function test_an_owner_stops_a_pair_and_infodot_issues_nothing_for_it_until_it_is_started_again(): void
    {
        [$team, $owner, $member] = $this->northwind();
        $forMember = ['grant_type' => self::EXCHANGE, 'audience' => 'files', 'subject' => $member->uuid, 'company' => $team->uuid];
        $asItself = ['grant_type' => 'client_credentials', 'audience' => 'files', 'company' => $team->uuid];

        $this->as('sheet', self::SHEET)->postJson('/api/connect/v1/token', $forMember)->assertOk();
        $this->assertNotNull(ConnectCompanyLink::where('team_id', $team->id)->where('caller', 'sheet')->where('receiver', 'files')->value('last_used_at'));
        $this->page($owner)->assertSee('Last used');

        $this->actingAs($owner)->post('/connected-platforms/stop', ['company' => $team->uuid, 'caller' => 'sheet', 'receiver' => 'files'])
            ->assertRedirect('/connected-platforms')->assertSessionHas('status');
        $this->page($owner)->assertSee('Stopped')->assertSee('by '.$owner->name)->assertSee('Share again');

        $this->as('sheet', self::SHEET)->postJson('/api/connect/v1/token', $forMember)->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
        $this->as('sheet', self::SHEET)->postJson('/api/connect/v1/token', $asItself)->assertStatus(400)->assertJsonPath('error', 'invalid_grant');

        // Another pair of the same company, and the same pair for another company, carry on.
        $this->as('analytics', self::ANALYTICS)->postJson('/api/connect/v1/token', ['grant_type' => 'client_credentials', 'audience' => 'files', 'company' => $team->uuid])->assertOk();
        $other = $this->company('Southwind');
        $this->as('sheet', self::SHEET)->postJson('/api/connect/v1/token', ['grant_type' => 'client_credentials', 'audience' => 'files', 'company' => $other->uuid])->assertOk();

        $this->actingAs($owner)->post('/connected-platforms/resume', ['company' => $team->uuid, 'caller' => 'sheet', 'receiver' => 'files'])->assertRedirect('/connected-platforms');
        $this->as('sheet', self::SHEET)->postJson('/api/connect/v1/token', $forMember)->assertOk();
    }

    public function test_a_stop_names_a_real_pair_of_the_company_the_page_was_drawn_for(): void
    {
        [$team, $owner] = $this->northwind();
        $act = fn (array $body) => $this->flushHeaders()->actingAs($owner)->post('/connected-platforms/stop', $body);

        config(['connect.connections.sheet.hr' => ['records.read']]);
        $act(['company' => $team->uuid, 'caller' => 'sheet', 'receiver' => 'hr'])->assertNotFound();        // connected, but not held
        $act(['company' => $team->uuid, 'caller' => 'files', 'receiver' => 'sheet'])->assertNotFound();     // not a connection
        $act(['company' => $this->company('Other')->uuid, 'caller' => 'sheet', 'receiver' => 'files'])->assertStatus(409);
        $this->assertSame(0, ConnectCompanyLink::count());
    }

    public function test_a_platform_acting_as_itself_may_name_no_company_and_an_unknown_one_is_refused(): void
    {
        $this->as('sheet', self::SHEET)->postJson('/api/connect/v1/token', ['grant_type' => 'client_credentials', 'audience' => 'files'])->assertOk();
        $this->as('sheet', self::SHEET)->postJson('/api/connect/v1/token', ['grant_type' => 'client_credentials', 'audience' => 'files', 'company' => '11111111-1111-4111-8111-111111111111'])
            ->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
        $this->assertSame(0, ConnectCompanyLink::count());
    }

    // ---- the active business ---------------------------------------------------------------------

    private function choose(User $person, mixed $company, string $platform = 'sheet', string $secret = self::SHEET)
    {
        return $this->as($platform, $secret)->putJson('/api/connect/v1/people/'.$person->uuid.'/active-company', ['company' => $company]);
    }

    public function test_a_business_chosen_in_a_platform_becomes_the_persons_active_business_and_is_announced(): void
    {
        [$team, , $member] = $this->northwind();
        config(['connect.event_platforms' => ['files', 'sheet']]);
        $second = $this->company('Southwind');
        $second->users()->attach($member, ['role' => 'member']);
        $member = $member->fresh();
        $this->assertSame($team->id, $member->current_team_id);

        $this->choose($member, $second->uuid)->assertOk()->assertJsonPath('active_company_uuid', (string) $second->uuid)->assertJsonPath('changed', true)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame($second->id, $member->fresh()->current_team_id);
        $this->assertGreaterThan(0, DB::table('connect_outbox')->where('type', EventOutbox::ACTIVE_BUSINESS_CHANGED)->count());

        $before = DB::table('connect_outbox')->count();
        $this->choose($member, $second->uuid)->assertOk()->assertJsonPath('changed', false);
        $this->assertSame($before, DB::table('connect_outbox')->count(), 'choosing the same business again announces nothing');
    }

    public function test_only_the_persons_own_business_and_only_from_a_platform_they_signed_in_to(): void
    {
        [$team, , $member] = $this->northwind();
        $stranger = $this->company('Elsewhere');

        $this->choose($member, $stranger->uuid)->assertForbidden();
        $this->choose($member, 'not-a-uuid')->assertStatus(422);
        $this->choose($member, $team->uuid, 'analytics', self::ANALYTICS)->assertForbidden();   // never signed in to Analytics
        $this->choose($member, $team->uuid, 'sheet', 'wrong-secret')->assertUnauthorized();
        $this->as('sheet', self::SHEET)->putJson('/api/connect/v1/people/11111111-1111-4111-8111-111111111111/active-company', ['company' => $team->uuid])->assertNotFound();

        $member->forceFill(['suspended_at' => now()])->save();
        $this->choose($member, $team->uuid)->assertForbidden();
        $this->assertSame($team->id, $member->fresh()->current_team_id);

        config(['connect.enabled' => false]);
        $this->choose($member, $team->uuid)->assertNotFound();
    }

    // ---- the registry ----------------------------------------------------------------------------

    public function test_the_registry_says_what_each_platform_can_open(): void
    {
        $platforms = collect($this->as('sheet', self::SHEET)->getJson('/api/connect/v1/registry')->assertOk()->json('platforms'))->keyBy('key');

        $this->assertSame([['from' => 'files', 'label' => 'Open in Dot.Sheet', 'extensions' => ['csv', 'xlsx', 'xls', 'ods'], 'path' => '/open/files/{uuid}']], $platforms['sheet']['opens']);
        $this->assertSame([], $platforms['files']['opens']);
    }
}
