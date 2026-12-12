<?php

namespace Tests\Feature\Brains;

use App\Models\BusinessGoal;
use App\Models\Team;
use App\Models\User;
use App\Services\Brains\BrainContext;
use App\Services\Brains\Brains;
use App\Services\Connect\TokenVerifier;
use App\Support\PlatformSecret;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\Feature\Platforms\PlatformTestCase;

/**
 * Dot.Brains as a Connect companion: it acts for a person only while that person is asking it (it must show the token
 * InfoDot gave it for that person), only for a company in its pilot, and never as itself. And the business context it reads.
 */
class BrainsConnectTest extends PlatformTestCase
{
    private const SECRET = 'brain-service-secret-for-tests';

    private const EXCHANGE = 'urn:ietf:params:oauth:grant-type:token-exchange';

    private Team $team;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = $this->company();
        $this->owner = $this->team->owner;
        config([
            'connect.enabled' => true,
            'connect.companions.brain.enabled' => true,
            'connect.companions.brain.url' => 'https://brains.test',
            'connect.companions.brain.pilot_companies' => [(string) $this->team->uuid],
            'ecosystem.service_secrets' => ['brain' => self::SECRET],
            'ecosystem.service_secrets_next' => [],
        ]);
        RateLimiter::clear('connect-token:brain');
    }

    private function askToken(?User $person = null, ?Team $team = null): string
    {
        return (string) app(Brains::class)->askToken($person ?? $this->owner, $team ?? $this->team);
    }

    private function exchange(array $body, string $secret = self::SECRET)
    {
        return $this->flushHeaders()->withHeaders(['Authorization' => 'Bearer '.$secret, 'X-Dot-Platform' => 'brain'])->postJson('/api/connect/v1/token', $body);
    }

    private function forOwner(array $extra = []): array
    {
        return $extra + ['grant_type' => self::EXCHANGE, 'audience' => 'infodot', 'scope' => 'context.read',
            'subject' => $this->owner->uuid, 'company' => $this->team->uuid, 'subject_token' => $this->askToken()];
    }

    public function test_the_ask_token_names_the_person_company_and_brains(): void
    {
        $claims = app(TokenVerifier::class)->onBehalf($this->askToken(), 'brain', 'infodot', 'brain.ask');

        $this->assertNotNull($claims);
        $this->assertSame((string) $this->owner->uuid, $claims['sub']);
        $this->assertSame((string) $this->team->uuid, $claims['company']);
        $this->assertSame('brain.ask brain.actions', $claims['scope']);
    }

    public function test_no_ask_token_outside_the_pilot_or_when_switched_off(): void
    {
        $other = $this->company('Elsewhere Ltd');
        $this->assertSame('', $this->askToken($other->owner, $other));

        config(['connect.companions.brain.enabled' => false]);
        $this->assertSame('', $this->askToken());

        config(['connect.companions.brain.enabled' => true, 'connect.companions.brain.url' => '']);
        $this->assertSame('', $this->askToken());
    }

    public function test_brains_exchanges_the_persons_token_for_one_to_read_the_context(): void
    {
        $token = $this->exchange($this->forOwner())->assertOk()->json('access_token');

        $this->flushHeaders()->withHeaders(['Authorization' => 'Bearer '.$token])
            ->getJson('/api/connect/v1/companies/'.$this->team->uuid.'/brain-context')
            ->assertOk()->assertJsonPath('company.uuid', (string) $this->team->uuid)->assertJsonPath('contract', 1);
    }

    public function test_brains_needs_the_persons_current_token(): void
    {
        $this->exchange($this->forOwner(['subject_token' => null]))->assertStatus(400)->assertExactJson(['error' => 'invalid_grant']);
        $this->exchange($this->forOwner(['subject_token' => 'not-a-token']))->assertStatus(400);

        // A token for someone else in the same company does not let Brains act for the owner.
        $member = $this->memberOf($this->team);
        $this->exchange($this->forOwner(['subject_token' => $this->askToken($member)]))->assertStatus(400);

        // An expired one does not either.
        $old = $this->askToken();
        $this->travel(10)->minutes();
        $this->exchange($this->forOwner(['subject_token' => $old]))->assertStatus(400);
    }

    public function test_brains_never_gets_a_token_as_itself_or_outside_its_pilot(): void
    {
        $this->exchange(['grant_type' => 'client_credentials', 'audience' => 'tasks'])->assertStatus(400)->assertExactJson(['error' => 'unauthorized_client']);

        config(['connect.companions.brain.pilot_companies' => []]);
        $this->exchange($this->forOwner())->assertStatus(400);

        config(['connect.companions.brain.enabled' => false]);
        $this->exchange($this->forOwner())->assertStatus(400)->assertExactJson(['error' => 'invalid_target']);
    }

    public function test_the_context_endpoint_refuses_everything_else_with_404(): void
    {
        $url = '/api/connect/v1/companies/'.$this->team->uuid.'/brain-context';

        $this->getJson($url)->assertNotFound();
        // The person's own ask token is for Brains, not for InfoDot.
        $this->flushHeaders()->withHeaders(['Authorization' => 'Bearer '.$this->askToken()])->getJson($url)->assertNotFound();
        // A context token for one company cannot read another.
        $token = $this->exchange($this->forOwner())->json('access_token');
        $other = $this->company('Elsewhere Ltd');
        $this->flushHeaders()->withHeaders(['Authorization' => 'Bearer '.$token])->getJson('/api/connect/v1/companies/'.$other->uuid.'/brain-context')->assertNotFound();
        // Switched off, it is not there at all.
        config(['connect.companions.brain.enabled' => false]);
        $this->flushHeaders()->withHeaders(['Authorization' => 'Bearer '.$token])->getJson($url)->assertNotFound();
    }

    public function test_the_context_carries_profile_goals_and_maturity(): void
    {
        $this->team->profile()->updateOrCreate([], ['stage' => 'running', 'employee_count' => 6, 'trading_name' => 'Kasi Fresh']);
        BusinessGoal::forceCreate(['uuid' => (string) Str::uuid(), 'team_id' => $this->team->id, 'title' => 'Cut stock-outs', 'unit' => 'per month',
            'start_value' => '8', 'target_value' => '2', 'due_on' => now()->addMonths(3), 'status' => BusinessGoal::OPEN, 'created_by' => $this->owner->id]);

        $body = app(BrainContext::class)->for($this->team->fresh(), $this->owner);

        $this->assertSame('small', $body['maturity']);
        $this->assertSame('Kasi Fresh', $body['profile']['trading_name']);
        $this->assertSame('I am running it', $body['profile']['stage']);
        $this->assertSame('Cut stock-outs', $body['goals'][0]['title']);
        $this->assertArrayNotHasKey('vat_number', $body['profile']);
    }

    public function test_maturity_bands(): void
    {
        $this->assertSame('idea', BrainContext::maturity('idea', 3, null, true));
        $this->assertSame('registered', BrainContext::maturity('starting', null, null, true));
        $this->assertSame('idea', BrainContext::maturity('starting', null, null, false));
        $this->assertSame('small', BrainContext::maturity('running', null, null, false));
        $this->assertSame('growing', BrainContext::maturity('growing', 30, null, true));
        $this->assertSame('established', BrainContext::maturity('running', null, '21-100', true));
        $this->assertSame('large', BrainContext::maturity('established', 600, null, true));
    }

    public function test_the_brains_secret_opens_the_token_exchange_and_no_platform_endpoint(): void
    {
        $as = ['Authorization' => 'Bearer '.self::SECRET, 'X-Dot-Platform' => 'brain'];

        // Handoff codes are for platforms a person signs in to; Brains has no sign-in.
        $this->flushHeaders()->withHeaders(['Authorization' => 'Bearer '.self::SECRET])
            ->postJson('/api/ecosystem/redeem', ['token' => 'anything', 'platform' => 'brain'])->assertForbidden();
        $this->flushHeaders()->withHeaders($as)->getJson('/api/connect/v1/registry')->assertStatus(403);
        $this->flushHeaders()->withHeaders($as)->postJson('/api/connect/v1/work-updates', [])->assertStatus(403);

        $this->assertFalse(PlatformSecret::live('brain'));
        $this->assertTrue(PlatformSecret::companionLive('brain'));
    }
}
