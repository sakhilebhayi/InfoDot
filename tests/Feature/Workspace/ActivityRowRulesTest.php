<?php

namespace Tests\Feature\Workspace;

use App\Models\PlatformActivity;
use App\Models\PlatformEntitlement;
use App\Models\Team;
use App\Models\User;
use App\Services\Workspace\PlatformActivityFeed;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Refactoring Phase 3c: every rule one reported item must meet before InfoDot keeps it, one at a time, pinned before
 * PlatformActivityFeed::row() is broken into steps. An item that breaks a rule is refused by its id (or silently, when
 * it has no usable id); a good item is kept field for field.
 */
class ActivityRowRulesTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 10:00:00');
        config(['ecosystem.platforms.hr.url' => 'https://hr.example.test']);
        $owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false]);
        $this->member = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($this->member, ['role' => 'member']);
        PlatformEntitlement::create(['team_id' => $this->team->id, 'platform_key' => 'hr', 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone']);
    }

    /** @return array<string, mixed> */
    private static function item(array $over = []): array
    {
        return $over + ['id' => 'x1', 'title' => 'Approve leave', 'what' => 'Waiting for you', 'url' => 'https://hr.example.test/leave/1', 'at' => '2026-12-10T08:00:00+00:00', 'priority' => 'high'];
    }

    /** @return array{saved: int, removed: int, refused: list<string>, figures: int|null, away?: int}|null */
    private function receive(array $items): ?array
    {
        return app(PlatformActivityFeed::class)->receive('hr', $this->team, $items, []);
    }

    /** @return array<string, array{0: Closure(array<string, mixed>): array<string, mixed>}> */
    public static function refusedItems(): array
    {
        $with = fn (array $over) => fn (array $i) => $over + $i;
        $without = fn (string $key) => fn (array $i) => array_diff_key($i, [$key => 1]);

        return [
            'no title' => [$without('title')],
            'empty title' => [$with(['title' => ''])],
            'title not text' => [$with(['title' => ['a']])],
            'no what' => [$without('what')],
            'unknown audience' => [$with(['audience' => 'all'])],
            'unknown priority' => [$with(['priority' => 'urgent'])],
            'priority not text' => [$with(['priority' => 1])],
            'no time' => [$without('at')],
            'time not text' => [$with(['at' => 1765353600])],
            'time unreadable' => [$with(['at' => 'not a time at all'])],
            'unknown kind' => [$with(['kind' => 'gossip'])],
            'due not a date' => [$with(['due' => 'tomorrow'])],
            'due 30 February' => [$with(['due' => '2026-02-30'])],
            'due a number' => [$with(['due' => 20261211])],
            'link on another host' => [$with(['url' => 'https://evil.example/x'])],
            'link over http' => [$with(['url' => 'http://hr.example.test/x'])],
            'link with a user' => [$with(['url' => 'https://me@hr.example.test/x'])],
            'link with a password' => [$with(['url' => 'https://me:pw@hr.example.test/x'])],
            'link too long' => [$with(['url' => 'https://hr.example.test/'.str_repeat('a', 480)])],
            'no link' => [$without('url')],
            'a person nobody knows' => [$with(['audience' => 'person', 'person' => 'no-such-uuid'])],
            'a person without a uuid' => [$with(['audience' => 'person'])],
        ];
    }

    /** @param Closure(array<string, mixed>): array<string, mixed> $change */
    #[DataProvider('refusedItems')]
    public function test_an_item_that_breaks_one_rule_is_refused_by_its_id(Closure $change): void
    {
        $result = $this->receive([$change(self::item()), self::item(['id' => 'good'])]);

        $this->assertSame(['saved' => 1, 'removed' => 0, 'refused' => ['x1'], 'figures' => null], $result);
        $this->assertSame(['good'], PlatformActivity::pluck('external_id')->all());
    }

    public function test_items_without_a_usable_id_are_dropped_without_naming_them(): void
    {
        $result = $this->receive([self::item(['id' => '']), self::item(['id' => str_repeat('i', 101)]), self::item(['id' => 7]), 'not an item', self::item(['id' => 'good'])]);

        $this->assertSame(['saved' => 1, 'removed' => 0, 'refused' => [], 'figures' => null], $result);
    }

    public function test_a_person_outside_the_company_is_refused(): void
    {
        $this->assertSame(['x1'], $this->receive([self::item(['audience' => 'person', 'person' => User::factory()->create()->uuid])])['refused']);
    }

    public function test_a_good_item_is_kept_field_for_field(): void
    {
        $this->receive([self::item([
            'id' => str_repeat('i', 100),
            'title' => str_repeat('t', 170),
            'what' => 'Waiting',
            'url' => 'https://HR.example.test/leave/1',
            'audience' => 'person',
            'person' => $this->member->uuid,
            'priority' => 'critical',
            'kind' => 'approval',
            'due' => '2026-12-11',
            'at' => '2026-12-11T08:00:00+00:00',
        ])]);

        $row = PlatformActivity::firstOrFail();
        $this->assertSame(str_repeat('i', 100), $row->external_id);
        $this->assertSame('person', $row->audience);
        $this->assertSame($this->member->id, (int) $row->user_id);
        $this->assertSame(str_repeat('t', 160), $row->title);
        $this->assertSame('Waiting', $row->what);
        $this->assertSame('https://HR.example.test/leave/1', $row->url);
        $this->assertSame('critical', $row->priority);
        $this->assertSame('approval', $row->kind);
        $this->assertSame('2026-12-11', Carbon::parse($row->due_on)->toDateString());
        $this->assertSame('2026-12-10 10:00:00', Carbon::parse($row->happened_at)->toDateTimeString(), 'A time in the future is kept as now.');
    }

    public function test_defaults_are_everyone_normal_no_kind_and_no_due_date(): void
    {
        $this->receive([array_diff_key(self::item(), ['priority' => 1])]);

        $row = PlatformActivity::firstOrFail();
        $this->assertSame(['everyone', null, 'normal', null, null], [$row->audience, $row->user_id, $row->priority, $row->kind, $row->due_on]);
        $this->assertSame('2026-12-10 08:00:00', Carbon::parse($row->happened_at)->toDateTimeString());
    }
}
