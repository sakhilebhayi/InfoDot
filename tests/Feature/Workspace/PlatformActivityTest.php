<?php

namespace Tests\Feature\Workspace;

use App\Models\PlatformActivity;
use App\Models\PlatformEntitlement;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Business workspace, W4: a Dot platform reports a company's work there; InfoDot keeps only what the company holds, links on the platform's
 * own address and people who belong to the company, shows each item to its audience, and says when a platform has gone quiet.
 */
class PlatformActivityTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'hr-activity-secret';

    private Team $team;

    private User $owner;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'connect.enabled' => true,
            'ecosystem.service_secrets.hr' => self::SECRET,
            'ecosystem.platforms.hr.url' => 'https://hr.example.test',
        ]);

        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        $this->member = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($this->member, ['role' => 'member']);
        PlatformEntitlement::create(['team_id' => $this->team->id, 'platform_key' => 'hr', 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone']);
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'workspace')->update(['state' => 'available']);
    }

    /** @param  array<string, mixed>  $body */
    private function report(array $body, string $secret = self::SECRET): TestResponse
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$secret, 'X-Dot-Platform' => 'hr'])
            ->postJson(route('api.connect.activity'), $body + ['company' => $this->team->uuid]);
    }

    /** @return array<string, mixed> */
    private function item(string $id, array $over = []): array
    {
        return $over + ['id' => $id, 'title' => 'Send the quote to Mahlangu Builders', 'what' => 'Task overdue', 'url' => 'https://hr.example.test/people/'.$id, 'at' => now()->subHour()->toIso8601String(), 'priority' => 'high'];
    }

    public function test_a_report_is_kept_and_checked_item_by_item(): void
    {
        $this->report(['items' => [
            $this->item('t1'),
            $this->item('t2', ['url' => 'https://evil.example.com/x']),
            $this->item('t3', ['url' => 'http://hr.example.test/people/3']),
            $this->item('t4', ['audience' => 'person', 'person' => User::factory()->create()->uuid]),
            $this->item('t5', ['audience' => 'person', 'person' => $this->member->uuid]),
        ]])->assertOk()->assertJson(['saved' => 2, 'refused' => ['t2', 't3', 't4']]);

        $this->assertSame(['t1', 't5'], PlatformActivity::orderBy('external_id')->pluck('external_id')->all());
        $this->assertSame($this->member->id, PlatformActivity::where('external_id', 't5')->value('user_id'));

        $this->report(['items' => [$this->item('t1', ['what' => 'Task done', 'priority' => 'normal'])], 'removed' => ['t5']])->assertOk()->assertJson(['saved' => 1, 'removed' => 1]);
        $this->assertSame(['Task done'], PlatformActivity::pluck('what')->all());

        $this->report(['items' => [$this->item('t9')], 'complete' => true])->assertOk()->assertJson(['saved' => 1, 'removed' => 1]);
        $this->assertSame(['t9'], PlatformActivity::pluck('external_id')->all());

        $this->report(['items' => [], 'complete' => true])->assertOk()->assertJson(['removed' => 1]);
        $this->assertSame(0, PlatformActivity::count());
    }

    /** The live site has businesses whose owner account is gone: every report that said who is away failed for them. */
    public function test_a_report_is_kept_for_a_business_whose_owner_account_is_gone(): void
    {
        DB::table('users')->where('id', $this->owner->id)->delete();

        $this->report(['items' => [$this->item('t1')], 'away' => [
            ['person' => $this->member->uuid, 'until' => now()->addDays(3)->format('Y-m-d')],
            ['person' => $this->owner->uuid, 'until' => now()->addDays(3)->format('Y-m-d')],
        ]])->assertOk()->assertJson(['saved' => 1]);

        $this->assertSame(['t1'], PlatformActivity::pluck('external_id')->all());
        $this->assertSame([$this->member->id], $this->team->fresh()->allUsers()->pluck('id')->all());
    }

    public function test_the_people_of_a_business_still_include_its_owner(): void
    {
        $this->assertEqualsCanonicalizing([$this->owner->id, $this->member->id], $this->team->fresh()->allUsers()->pluck('id')->all());
    }

    public function test_wrong_secret_company_without_the_platform_and_switch_off_are_refused(): void
    {
        $this->report(['items' => []], 'wrong')->assertUnauthorized();

        $other = Team::factory()->create(['personal_team' => false]);
        $this->withHeaders(['Authorization' => 'Bearer '.self::SECRET, 'X-Dot-Platform' => 'hr'])
            ->postJson(route('api.connect.activity'), ['company' => $other->uuid, 'items' => [$this->item('x')]])->assertNotFound();
        $this->assertSame(0, PlatformActivity::count());

        config(['connect.enabled' => false]);
        $this->report(['items' => []])->assertNotFound();
    }

    public function test_each_item_shows_only_to_its_audience(): void
    {
        $this->report(['items' => [
            $this->item('all', ['title' => 'For everyone']),
            $this->item('mgr', ['title' => 'For the owners', 'audience' => 'approvers']),
            $this->item('me', ['title' => 'For the member', 'audience' => 'person', 'person' => $this->member->uuid]),
        ]])->assertOk();

        $this->actingAs($this->member)->get(route('business.activity', $this->team))->assertOk()
            ->assertSee('For everyone')->assertSee('For the member')->assertDontSee('For the owners')
            ->assertSee('Task overdue in Dot.HR');
        $this->actingAs($this->owner)->get(route('business.activity', $this->team))->assertOk()
            ->assertSee('For everyone')->assertSee('For the owners')->assertDontSee('For the member');
    }

    public function test_a_quiet_platform_is_named_and_a_platform_the_company_left_is_hidden(): void
    {
        $this->report(['items' => [$this->item('t1')]])->assertOk();
        $this->actingAs($this->owner)->get(route('business.activity', $this->team))->assertSee('Dot.HR last reported');

        $this->travel(2)->days();
        $this->actingAs($this->owner)->get(route('business.activity', $this->team))->assertSee('Dot.HR has not reported since');

        PlatformEntitlement::where('team_id', $this->team->id)->update(['status' => 'cancelled']);
        $this->actingAs($this->owner)->get(route('business.activity', $this->team))->assertOk()
            ->assertDontSee('Send the quote to Mahlangu Builders')->assertDontSee('data-platform-feeds', false);
    }

    public function test_dot_hr_reports_who_is_on_leave_through_the_api(): void
    {
        $this->report(['items' => [], 'away' => [['person' => $this->member->uuid, 'until' => now()->addDays(3)->toDateString()], ['person' => 'not-a-uuid', 'until' => 'soon']]])
            ->assertOk()->assertJsonPath('away', 1);

        $this->report(['items' => [], 'away' => 'everyone'])->assertStatus(422);
        $this->report(['items' => [], 'away' => array_fill(0, 501, ['person' => $this->member->uuid, 'until' => '2026-12-14'])])->assertStatus(422);
    }
}
