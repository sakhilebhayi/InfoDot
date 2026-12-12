<?php

namespace Tests\Feature\Brains;

use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * "Ask about your business": only behind the brains_ask switch, only for a company on the Brains pilot list, only for its people.
 * The token the page hands the browser is for this person and this company, for Brains, and carries no more than asking and deciding.
 */
class AskPageTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withPersonalTeam()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false, 'name' => 'Northwind']);
        $this->team->users()->attach($this->owner, ['role' => 'admin']);
        config(['connect.companions.brain.enabled' => true, 'connect.companions.brain.url' => 'https://brains.example.test', 'connect.companions.brain.pilot_companies' => [$this->team->uuid]]);
        $this->open();
    }

    private function open(string $state = 'available'): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'brains_ask')->update(['state' => $state]);
    }

    public function test_the_switch_is_registered_in_development(): void
    {
        $this->open('development');
        $this->assertSame('development', DB::table('platform_features')->where('key', 'brains_ask')->value('state'));
        $this->actingAs($this->owner)->get(route('business.ask', $this->team))->assertNotFound();
    }

    public function test_a_member_of_a_pilot_company_sees_the_page_and_gets_a_token_for_brains(): void
    {
        $this->actingAs($this->owner)->get(route('business.ask', $this->team))
            ->assertOk()->assertSee('Ask about Northwind')->assertSee('https:\/\/brains.example.test', false)->assertSee('tasks.infodot.co.za', false)->assertDontSee('free');

        $token = $this->actingAs($this->owner)->postJson(route('business.ask.token', $this->team))->assertOk()->assertHeader('Cache-Control')->json('token');
        $claims = json_decode(base64_decode(strtr(explode('.', $token)[1], '-_', '+/')), true);

        $this->assertSame('brain', $claims['aud']);
        $this->assertSame('on_behalf', $claims['use']);
        $this->assertSame($this->team->uuid, $claims['company']);
        $this->assertEqualsCanonicalizing(['brain.ask', 'brain.actions'], explode(' ', $claims['scope']));
    }

    public function test_nobody_else_and_no_other_company_gets_the_page_or_a_token(): void
    {
        $stranger = User::factory()->withPersonalTeam()->create();
        $this->actingAs($stranger)->get(route('business.ask', $this->team))->assertNotFound();
        $this->actingAs($stranger)->postJson(route('business.ask.token', $this->team))->assertNotFound();

        $other = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $other->users()->attach($this->owner, ['role' => 'admin']);
        $this->actingAs($this->owner)->get(route('business.ask', $other))->assertNotFound();

        config(['connect.companions.brain.enabled' => false]);
        $this->actingAs($this->owner)->get(route('business.ask', $this->team))->assertNotFound();
        $this->actingAs($this->owner)->postJson(route('business.ask.token', $this->team))->assertNotFound();
    }

    public function test_a_guest_is_sent_to_sign_in(): void
    {
        $this->post('/logout');
        auth()->logout();
        $this->get(route('business.ask', $this->team))->assertRedirect();
    }

    public function test_the_company_home_links_to_the_page_only_while_it_is_open(): void
    {
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        $this->actingAs($this->owner)->get('/home')->assertOk()->assertSee(route('business.ask', $this->team), false);

        $this->open('development');
        $this->actingAs($this->owner)->get('/home')->assertOk()->assertDontSee(route('business.ask', $this->team), false);
    }
}
