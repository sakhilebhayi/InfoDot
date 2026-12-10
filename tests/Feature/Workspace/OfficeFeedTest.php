<?php

namespace Tests\Feature\Workspace;

use App\Models\PlatformActivity;
use App\Models\PlatformEntitlement;
use App\Models\Team;
use App\Models\User;
use App\Services\Workspace\PlatformActivityFeed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Digital office, O1: an item may carry its kind and due date, a report may carry summary figures for the platform's card, each figure and
 * item shows only to its audience, and the attention list ranks work across platforms by priority, then deadline, then age.
 */
class OfficeFeedTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'hr-office-secret';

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
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(10, 0));

        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->member = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($this->member, ['role' => 'member']);
        PlatformEntitlement::create(['team_id' => $this->team->id, 'platform_key' => 'hr', 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone']);
    }

    /** @param  array<string, mixed>  $body */
    private function report(array $body, ?Team $team = null): TestResponse
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.self::SECRET, 'X-Dot-Platform' => 'hr'])
            ->postJson(route('api.connect.activity'), $body + ['company' => ($team ?? $this->team)->uuid, 'items' => []]);
    }

    /** @return array<string, mixed> */
    private function item(string $id, array $over = []): array
    {
        return $over + ['id' => $id, 'title' => 'Leave for Thandi', 'what' => 'Waiting for a decision', 'url' => 'https://hr.example.test/leave/'.$id, 'at' => now()->subHour()->toIso8601String(), 'priority' => 'normal'];
    }

    private function feed(): PlatformActivityFeed
    {
        return app(PlatformActivityFeed::class);
    }

    public function test_kind_and_due_are_kept_and_bad_ones_refuse_the_item(): void
    {
        $this->report(['items' => [
            $this->item('a', ['kind' => 'approval', 'due' => '2026-12-12']),
            $this->item('b'),
            $this->item('c', ['kind' => 'urgent']),
            $this->item('d', ['due' => '12 December']),
            $this->item('e', ['due' => '2026-02-30']),
        ]])->assertOk()->assertJson(['saved' => 2, 'refused' => ['c', 'd', 'e']]);

        $a = PlatformActivity::where('external_id', 'a')->firstOrFail();
        $this->assertSame(['approval', '2026-12-12'], [$a->kind, $a->due_on?->toDateString()]);
        $this->assertNull(PlatformActivity::where('external_id', 'b')->value('kind'));
    }

    public function test_summary_figures_are_checked_kept_and_shown_to_their_audience(): void
    {
        $this->report(['summary' => [
            ['label' => 'Leave waiting', 'count' => 2, 'tone' => 'attention', 'url' => 'https://hr.example.test/leave', 'audience' => 'approvers'],
            ['label' => 'People', 'count' => 14],
            ['label' => 'Payroll due', 'count' => 1, 'amount' => 'R 182 400', 'audience' => 'approvers'],
            ['label' => 'Off site', 'count' => 1, 'url' => 'https://evil.example.com/x'],
            ['label' => 'Negative', 'count' => -1],
            ['label' => 'Loud', 'count' => 3, 'tone' => 'panic'],
            ['label' => '', 'count' => 3],
        ]])->assertOk()->assertJson(['figures' => 3]);

        $ownerCard = $this->feed()->office($this->team, $this->owner, true)[0];
        $this->assertSame(['Leave waiting', 'People', 'Payroll due'], array_column($ownerCard['figures'], 'label'));
        $this->assertSame(['attention', 'R 182 400'], [$ownerCard['figures'][0]['tone'], $ownerCard['figures'][2]['amount']]);

        $memberCard = $this->feed()->office($this->team, $this->member, false)[0];
        $this->assertSame([['label' => 'People', 'count' => 14, 'amount' => null, 'tone' => 'normal', 'url' => null, 'last_week' => null]], $memberCard['figures']);

        // A report without a summary keeps the last figures; an empty summary clears them.
        $this->report(['items' => [$this->item('x')]])->assertOk()->assertJson(['figures' => null]);
        $this->assertCount(3, $this->feed()->office($this->team, $this->owner, true)[0]['figures']);
        $this->report(['summary' => []])->assertOk()->assertJson(['figures' => 0]);
        $this->assertSame([], $this->feed()->office($this->team, $this->owner, true)[0]['figures']);

        $this->report(['summary' => array_fill(0, 8, ['label' => 'Plenty', 'count' => 1])])->assertOk()->assertJson(['figures' => 6]);
        $this->report(['summary' => array_fill(0, 21, ['label' => 'Too many', 'count' => 1])])->assertUnprocessable();
    }

    public function test_attention_ranks_by_priority_then_deadline_then_age_and_respects_audiences(): void
    {
        $this->report(['items' => [
            $this->item('new-normal', ['title' => 'New routine note', 'at' => now()->subMinutes(2)->toIso8601String()]),
            $this->item('due-today', ['title' => 'Due today', 'due' => '2026-12-10', 'kind' => 'due_today']),
            $this->item('old-high', ['title' => 'Old urgent', 'priority' => 'high', 'at' => now()->subDays(2)->toIso8601String()]),
            $this->item('new-high', ['title' => 'New urgent', 'priority' => 'high', 'at' => now()->subMinutes(5)->toIso8601String()]),
            $this->item('high-due', ['title' => 'Urgent with deadline', 'priority' => 'high', 'due' => '2026-12-11']),
            $this->item('critical', ['title' => 'Critical', 'priority' => 'critical', 'audience' => 'approvers']),
            $this->item('mine', ['title' => 'For the member', 'priority' => 'high', 'audience' => 'person', 'person' => $this->member->uuid]),
            $this->item('later', ['title' => 'Due next week', 'due' => '2026-12-17']),
        ]])->assertOk()->assertJson(['saved' => 8]);

        $this->assertSame(
            ['Critical', 'Urgent with deadline', 'Old urgent', 'New urgent', 'Due today'],
            array_column($this->feed()->attention($this->team, $this->owner, true), 'title'),
        );
        $this->assertSame(
            ['Urgent with deadline', 'Old urgent', 'For the member', 'New urgent', 'Due today'],
            array_column($this->feed()->attention($this->team, $this->member, false), 'title'),
        );

        $card = $this->feed()->office($this->team, $this->member, false)[0];
        $this->assertSame('Dot.HR', $card['name']);
        $this->assertSame(['Urgent with deadline', 'Old urgent', 'For the member', 'New urgent', 'Due today', 'Due next week', 'New routine note'], array_column($card['items'], 'title'));
    }

    public function test_the_office_never_shows_another_company_or_a_platform_the_company_left(): void
    {
        $other = Team::factory()->create(['personal_team' => false]);
        PlatformEntitlement::create(['team_id' => $other->id, 'platform_key' => 'hr', 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone']);
        $this->report(['items' => [$this->item('o', ['priority' => 'critical'])], 'summary' => [['label' => 'Other people', 'count' => 9]]], $other)->assertOk();
        $this->report(['items' => [$this->item('m')], 'summary' => [['label' => 'People', 'count' => 3]]])->assertOk();

        $this->assertSame([], $this->feed()->attention($this->team, $this->owner, true));
        $this->assertSame(['People'], array_column($this->feed()->office($this->team, $this->owner, true)[0]['figures'], 'label'));

        PlatformEntitlement::where('team_id', $this->team->id)->update(['status' => 'cancelled']);
        $this->assertSame([], $this->feed()->office($this->team, $this->owner, true));
        $this->assertSame(1, DB::table('platform_activity_feeds')->where('team_id', $other->id)->count());
    }
}
