<?php

namespace Tests\Feature\Connect;

use App\Models\ConnectCallStat;
use App\Models\DotPlatform;
use App\Models\PlatformCatalogue;
use App\Models\SsoPlatformSession;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Passport\Passport;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Lcobucci\JWT\Token\Plain;
use Lcobucci\JWT\Validation\Constraint\SignedWith;
use Tests\Feature\Platforms\PlatformTestCase;

/**
 * POST /api/connect/v1/token (R-81): a short-lived signed token one platform shows another, as itself or for a
 * person. Only connected pairs, only permitted scopes, and for a person only what that person may open themselves.
 */
class TokenEndpointTest extends PlatformTestCase
{
    private const SHEET = 'sheet-service-secret-for-tests';

    private const EXCHANGE = 'urn:ietf:params:oauth:grant-type:token-exchange';

    protected function setUp(): void
    {
        parent::setUp();

        config(['connect.enabled' => true, 'ecosystem.service_secrets' => ['sheet' => self::SHEET, 'hr' => 'hr-secret'], 'ecosystem.service_secrets_next' => []]);
        RateLimiter::clear('connect-token:sheet');
    }

    private function ask(array $body, ?string $platform = 'sheet', ?string $secret = self::SHEET)
    {
        return $this->flushHeaders()->withHeaders(($secret === null ? [] : ['Authorization' => 'Bearer '.$secret]) + ($platform === null ? [] : ['X-Dot-Platform' => $platform]))
            ->postJson('/api/connect/v1/token', $body);
    }

    private function parse(string $jwt): Plain
    {
        $config = Configuration::forAsymmetricSigner(new Sha256, InMemory::file(Passport::keyPath('oauth-private.key')), InMemory::file(Passport::keyPath('oauth-public.key')));
        $token = $config->parser()->parse($jwt);

        $this->assertInstanceOf(Plain::class, $token);
        $this->assertTrue($config->validator()->validate($token, new SignedWith($config->signer(), $config->verificationKey())), 'the token is signed with the sign-in key');

        return $token;
    }

    /** A company that holds Sheet (Files is core), and a member who has signed in to Sheet. */
    private function memberSignedInToSheet(string $role = 'member'): array
    {
        $team = $this->company();
        $this->activatePlatforms($team, 'sheet');
        $member = $this->memberOf($team, $role);
        $this->signIn($member, 'sheet');

        return [$team, $member];
    }

    private function signIn(User $person, string $slug, ?\DateTimeInterface $at = null): void
    {
        $platform = DotPlatform::firstOrCreate(['slug' => $slug], ['name' => 'Dot.'.ucfirst($slug), 'domain' => "https://$slug.test", 'oauth_client_id' => 'client-'.$slug, 'redirect_uris' => [], 'scopes' => ['openid'], 'status' => 'active']);
        SsoPlatformSession::updateOrCreate(['user_id' => $person->id, 'dot_platform_id' => $platform->id], ['last_issued_at' => $at ?? now()]);
    }

    private function forPerson(User $person, Team $team, array $extra = []): array
    {
        return $extra + ['grant_type' => self::EXCHANGE, 'audience' => 'files', 'subject' => $person->uuid, 'company' => $team->uuid];
    }

    public function test_it_is_not_there_until_it_is_switched_on(): void
    {
        config(['connect.enabled' => false]);

        $this->ask(['grant_type' => 'client_credentials', 'audience' => 'files'])->assertNotFound();
    }

    public function test_a_platform_gets_a_token_as_itself_for_a_connected_platform(): void
    {
        $response = $this->ask(['grant_type' => 'client_credentials', 'audience' => 'files'])->assertOk()
            ->assertJsonPath('token_type', 'Bearer')->assertJsonPath('expires_in', 300)->assertJsonPath('scope', 'documents.read documents.write')
            ->assertHeader('Cache-Control', 'no-store, private');

        $token = $this->parse($response->json('access_token'));
        $claims = $token->claims();

        $this->assertSame(rtrim(config('app.url'), '/'), $claims->get('iss'));
        $this->assertSame(['files'], $claims->get('aud'));
        $this->assertSame('platform:sheet', $claims->get('sub'));
        $this->assertSame('sheet', $claims->get('azp'));
        $this->assertSame('service', $claims->get('use'));
        $this->assertSame('documents.read documents.write', $claims->get('scope'));
        $this->assertFalse($claims->has('company'));
        $this->assertSame(300, $claims->get('exp')->getTimestamp() - $claims->get('iat')->getTimestamp());
        $this->assertNotEmpty($claims->get('jti'));
        $this->assertSame(config('openid.token_headers.kid'), $token->headers()->get('kid'));
        $this->assertSame('at+jwt', $token->headers()->get('typ'));
    }

    public function test_it_may_ask_for_fewer_scopes_and_never_more(): void
    {
        $this->ask(['grant_type' => 'client_credentials', 'audience' => 'files', 'scope' => 'documents.read'])->assertOk()->assertJsonPath('scope', 'documents.read');

        $this->ask(['grant_type' => 'client_credentials', 'audience' => 'files', 'scope' => 'documents.read documents.delete'])
            ->assertStatus(400)->assertExactJson(['error' => 'invalid_scope']);
    }

    public function test_a_pair_that_is_not_connected_gets_no_token(): void
    {
        $this->ask(['grant_type' => 'client_credentials', 'audience' => 'hr'])->assertStatus(400)->assertExactJson(['error' => 'invalid_target']);
        $this->ask(['grant_type' => 'client_credentials', 'audience' => 'sheet'])->assertStatus(400)->assertExactJson(['error' => 'invalid_target']);
        $this->ask(['grant_type' => 'client_credentials', 'audience' => 'no such platform'])->assertStatus(400)->assertExactJson(['error' => 'invalid_target']);
        // HR is a real platform with a real secret and no connections of its own.
        $this->ask(['grant_type' => 'client_credentials', 'audience' => 'files'], 'hr', 'hr-secret')->assertStatus(400)->assertExactJson(['error' => 'invalid_target']);
    }

    public function test_a_receiver_that_is_switched_off_gets_no_token(): void
    {
        config(['ecosystem.platforms.files.active' => false]);

        $this->ask(['grant_type' => 'client_credentials', 'audience' => 'files'])->assertStatus(400)->assertExactJson(['error' => 'invalid_target']);
    }

    public function test_a_caller_without_its_secret_is_refused(): void
    {
        $body = ['grant_type' => 'client_credentials', 'audience' => 'files'];

        $this->ask($body, secret: null)->assertUnauthorized()->assertExactJson(['error' => 'invalid_client']);
        $this->ask($body, secret: 'wrong')->assertUnauthorized();
        $this->ask($body, platform: null)->assertUnauthorized();
        $this->ask($body, platform: 'finance')->assertUnauthorized();
    }

    public function test_an_unknown_grant_is_refused(): void
    {
        $this->ask(['grant_type' => 'password', 'audience' => 'files'])->assertStatus(400)->assertExactJson(['error' => 'unsupported_grant_type']);
    }

    public function test_a_platform_acts_for_a_person_with_that_persons_role(): void
    {
        [$team, $member] = $this->memberSignedInToSheet('manager');

        $response = $this->ask($this->forPerson($member, $team, ['scope' => 'documents.read']))->assertOk()->assertJsonPath('scope', 'documents.read');
        $claims = $this->parse($response->json('access_token'))->claims();

        $this->assertSame($member->uuid, $claims->get('sub'));
        $this->assertSame('on_behalf', $claims->get('use'));
        $this->assertSame('sheet', $claims->get('azp'));
        $this->assertSame(['files'], $claims->get('aud'));
        $this->assertSame($team->uuid, $claims->get('company'));
        $this->assertSame('editor', $claims->get('role'));
        $this->assertSame('manager', $claims->get('infodot_role'));
    }

    public function test_the_owner_acts_as_the_owner(): void
    {
        $team = $this->company();
        $this->activatePlatforms($team, 'sheet');
        $this->signIn($team->owner, 'sheet');

        $claims = $this->parse($this->ask($this->forPerson($team->owner, $team))->assertOk()->json('access_token'))->claims();

        $this->assertSame('owner', $claims->get('role'));
    }

    public function test_nothing_is_done_for_a_person_who_is_not_in_the_company(): void
    {
        [$team] = $this->memberSignedInToSheet();
        $stranger = $this->person();
        $this->signIn($stranger, 'sheet');

        $this->ask($this->forPerson($stranger, $team))->assertStatus(400)->assertExactJson(['error' => 'invalid_grant']);
    }

    public function test_nothing_is_done_for_a_person_who_may_not_use_the_calling_platform(): void
    {
        $team = $this->company();
        $member = $this->memberOf($team);
        $this->signIn($member, 'sheet');

        // The company never switched Sheet on.
        $this->ask($this->forPerson($member, $team))->assertStatus(400)->assertExactJson(['error' => 'invalid_grant']);
    }

    public function test_nothing_is_done_for_a_person_who_may_not_use_the_receiving_platform(): void
    {
        [$team, $member] = $this->memberSignedInToSheet();

        // Finance is connected to Sheet, but under maintenance nobody may use it.
        PlatformCatalogue::where('key', 'finance')->update(['operational_status' => PlatformCatalogue::MAINTENANCE]);

        $this->ask($this->forPerson($member, $team, ['audience' => 'finance']))->assertStatus(400)->assertExactJson(['error' => 'invalid_grant']);
    }

    public function test_nothing_is_done_for_a_suspended_person(): void
    {
        [$team, $member] = $this->memberSignedInToSheet();
        $member->forceFill(['suspended_at' => now()])->save();

        $this->ask($this->forPerson($member, $team))->assertStatus(400)->assertExactJson(['error' => 'invalid_grant']);
    }

    public function test_nothing_is_done_for_a_person_who_never_signed_in_to_the_caller(): void
    {
        $team = $this->company();
        $this->activatePlatforms($team, 'sheet');
        $member = $this->memberOf($team);

        $this->ask($this->forPerson($member, $team))->assertStatus(400)->assertExactJson(['error' => 'invalid_grant']);

        // Signed in to another platform is not signed in to this one.
        $this->signIn($member, 'finance');
        $this->ask($this->forPerson($member, $team))->assertStatus(400);

        $this->signIn($member, 'sheet');
        $this->ask($this->forPerson($member, $team))->assertOk();
    }

    public function test_signing_out_everywhere_stops_a_platform_acting_for_the_person(): void
    {
        [$team, $member] = $this->memberSignedInToSheet();
        $this->ask($this->forPerson($member, $team))->assertOk();

        // What the central sign-out does once the platforms are told.
        SsoPlatformSession::where('user_id', $member->id)->delete();

        $this->ask($this->forPerson($member, $team))->assertStatus(400)->assertExactJson(['error' => 'invalid_grant']);
    }

    public function test_an_old_sign_in_no_longer_counts(): void
    {
        [$team, $member] = $this->memberSignedInToSheet();
        $this->signIn($member, 'sheet', now()->subDays(31));

        $this->ask($this->forPerson($member, $team))->assertStatus(400)->assertExactJson(['error' => 'invalid_grant']);
    }

    public function test_a_person_and_a_company_must_both_be_named(): void
    {
        [$team, $member] = $this->memberSignedInToSheet();

        $this->ask(['grant_type' => self::EXCHANGE, 'audience' => 'files', 'subject' => $member->uuid])->assertStatus(400)->assertExactJson(['error' => 'invalid_grant']);
        $this->ask(['grant_type' => self::EXCHANGE, 'audience' => 'files', 'company' => $team->uuid])->assertStatus(400);
        $this->ask(['grant_type' => self::EXCHANGE, 'audience' => 'files', 'subject' => 'x', 'company' => ['a']])->assertStatus(400);
    }

    public function test_issues_and_refusals_are_counted_without_naming_anyone(): void
    {
        [$team, $member] = $this->memberSignedInToSheet();

        $this->ask(['grant_type' => 'client_credentials', 'audience' => 'files'])->assertOk();
        $this->ask(['grant_type' => 'client_credentials', 'audience' => 'files'])->assertOk();
        $this->ask($this->forPerson($member, $team))->assertOk();
        $this->ask($this->forPerson($this->person(), $team))->assertStatus(400);

        $service = ConnectCallStat::where(['caller' => 'sheet', 'receiver' => 'files', 'kind' => 'service'])->firstOrFail();
        $this->assertSame(2, $service->issued);
        $this->assertSame(0, $service->refused);
        $this->assertNotNull($service->last_issued_at);

        $onBehalf = ConnectCallStat::where(['caller' => 'sheet', 'receiver' => 'files', 'kind' => 'on_behalf'])->firstOrFail();
        $this->assertSame(1, $onBehalf->issued);
        $this->assertSame(1, $onBehalf->refused);
        $this->assertSame('person is not in that company', $onBehalf->last_refusal);
        $this->assertStringNotContainsString($member->uuid, (string) json_encode(ConnectCallStat::all()));
    }

    public function test_the_registry_publishes_who_may_call_whom(): void
    {
        $platforms = collect($this->flushHeaders()->withHeaders(['Authorization' => 'Bearer '.self::SHEET, 'X-Dot-Platform' => 'sheet'])->getJson('/api/connect/v1/registry')->assertOk()->json('platforms'))->keyBy('key');

        $this->assertSame(['files' => ['documents.read', 'documents.write'], 'finance' => ['records.read', 'records.import']], $platforms['sheet']['calls']);
        $this->assertSame(['finance' => ['records.read']], $platforms['assets']['calls'], 'Dot.Assets reads delivered equipment and writes nothing');
        $this->assertSame([], $platforms['hr']['calls']);
    }

    public function test_every_connection_names_platforms_in_the_registry(): void
    {
        // The registry's platforms, and the companion services (Dot.Brains) that are not platforms a business opens.
        $known = [...array_keys(config('ecosystem.platforms')), ...array_keys(config('connect.companions'))];

        foreach (config('connect.connections') as $caller => $receivers) {
            $this->assertContains($caller, $known);
            foreach ($receivers as $receiver => $scopes) {
                $this->assertContains($receiver, $known);
                $this->assertNotSame($caller, $receiver);
                foreach ($scopes as $scope) {
                    $this->assertMatchesRegularExpression('/^[a-z_]+\.[a-z_]+$/', $scope);
                }
            }
        }
    }
}
