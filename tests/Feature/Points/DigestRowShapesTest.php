<?php

namespace Tests\Feature\Points;

use App\Services\Points\PointsClient;
use App\Services\Points\PointsDigest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Refactoring Phase 3b: every rule a digest row from the points service must meet, one at a time, pinned before
 * PointsClient::digestFrom() is broken into steps. A row that breaks any rule is skipped; the good row beside it is kept.
 */
class DigestRowShapesTest extends TestCase
{
    use FakesDopemine;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDopemine();
    }

    /** @return array<string, mixed> */
    private static function row(array $override = []): array
    {
        return $override + [
            'digest_id' => '5d0c8f0e-6a1b-4f0c-9d54-2f1f3a9d7b21',
            'user_uuid' => '9b35d390-7031-4946-807e-784f03d09f42',
            'period' => 'week',
            'period_start' => '2026-10-12',
            'period_end' => '2026-10-18',
            'points_earned' => 20,
            'awards' => [['rule_key' => 'infodot.answer.accepted', 'label' => 'Answer accepted.', 'count' => 1, 'points' => 10]],
            'points_reversed' => 0,
            'balance' => 25,
            'expiring_next_30_days' => null,
        ];
    }

    /** @return list<PointsDigest> */
    private function pull(array $rows): array
    {
        $this->upstream['GET /api/points/digests'] = Http::response($rows);
        $this->app->forgetInstance(PointsClient::class);

        return app(PointsClient::class)->digests('week');
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function brokenRows(): array
    {
        $without = fn (string $key) => array_diff_key(self::row(), [$key => 1]);

        return [
            'no digest id' => [$without('digest_id')],
            'digest id too long' => [self::row(['digest_id' => str_repeat('a', 65)])],
            'digest id a number' => [self::row(['digest_id' => 5])],
            'no user' => [$without('user_uuid')],
            'user a number' => [self::row(['user_uuid' => 7])],
            'user too long' => [self::row(['user_uuid' => str_repeat('a', 65)])],
            'another period' => [self::row(['period' => 'month'])],
            'no period' => [$without('period')],
            'no start' => [$without('period_start')],
            'start with a time' => [self::row(['period_start' => '2026-10-12T00:00:00Z'])],
            'start not a real day' => [self::row(['period_start' => '2026-02-30'])],
            'no end' => [$without('period_end')],
            'end before start' => [self::row(['period_end' => '2026-10-11'])],
            'nothing earned' => [self::row(['points_earned' => 0])],
            'earned as text' => [self::row(['points_earned' => '20'])],
            'no earned' => [$without('points_earned')],
            'reversed below zero' => [self::row(['points_reversed' => -1])],
            'reversed as text' => [self::row(['points_reversed' => '0'])],
            'no reversed' => [$without('points_reversed')],
            'balance below zero' => [self::row(['balance' => -1])],
            'balance missing' => [$without('balance')],
            'awards missing' => [$without('awards')],
            'awards a map' => [self::row(['awards' => ['a' => ['rule_key' => 'x', 'label' => 'x', 'count' => 1, 'points' => 1]]])],
            'award not a list item' => [self::row(['awards' => ['x']])],
            'award without a rule' => [self::row(['awards' => [['label' => 'x', 'count' => 1, 'points' => 1]]])],
            'award without a label' => [self::row(['awards' => [['rule_key' => 'x', 'count' => 1, 'points' => 1]]])],
            'award counted zero times' => [self::row(['awards' => [['rule_key' => 'x', 'label' => 'x', 'count' => 0, 'points' => 1]]])],
            'award count as text' => [self::row(['awards' => [['rule_key' => 'x', 'label' => 'x', 'count' => '1', 'points' => 1]]])],
            'award points below zero' => [self::row(['awards' => [['rule_key' => 'x', 'label' => 'x', 'count' => 1, 'points' => -1]]])],
            'award points missing' => [self::row(['awards' => [['rule_key' => 'x', 'label' => 'x', 'count' => 1]]])],
            'expiring not an object' => [self::row(['expiring_next_30_days' => 12])],
            'expiring zero points' => [self::row(['expiring_next_30_days' => ['points' => 0, 'first_at' => '2026-11-04T00:00:00+00:00']])],
            'expiring points as text' => [self::row(['expiring_next_30_days' => ['points' => '5', 'first_at' => '2026-11-04T00:00:00+00:00']])],
            'expiring without a date' => [self::row(['expiring_next_30_days' => ['points' => 5]])],
            'expiring date a number' => [self::row(['expiring_next_30_days' => ['points' => 5, 'first_at' => 20261104]])],
            'expiring date unreadable' => [self::row(['expiring_next_30_days' => ['points' => 5, 'first_at' => 'not a date at all']])],
        ];
    }

    /** @param array<string, mixed> $broken */
    #[DataProvider('brokenRows')]
    public function test_a_row_that_breaks_one_rule_is_skipped_and_the_good_one_is_kept(array $broken): void
    {
        $digests = $this->pull([$broken, self::row(['digest_id' => 'good-1'])]);

        $this->assertCount(1, $digests);
        $this->assertSame('good-1', $digests[0]->digestId);
    }

    public function test_a_good_row_is_read_field_for_field(): void
    {
        $digests = $this->pull([self::row([
            'points_reversed' => 3,
            'awards' => [
                ['rule_key' => 'a', 'label' => 'A.', 'count' => 2, 'points' => 0, 'extra' => 'dropped'],
                ['rule_key' => 'b', 'label' => 'B.', 'count' => 1, 'points' => 7],
            ],
            'expiring_next_30_days' => ['points' => 12, 'first_at' => '2026-11-04T08:30:00+00:00'],
        ])]);

        $this->assertCount(1, $digests);
        $d = $digests[0];
        $this->assertSame('5d0c8f0e-6a1b-4f0c-9d54-2f1f3a9d7b21', $d->digestId);
        $this->assertSame('9b35d390-7031-4946-807e-784f03d09f42', $d->userUuid);
        $this->assertSame('week', $d->period);
        $this->assertSame('2026-10-12', $d->periodStart->format('Y-m-d'));
        $this->assertSame('2026-10-18', $d->periodEnd->format('Y-m-d'));
        $this->assertSame(20, $d->pointsEarned);
        $this->assertSame([['rule_key' => 'a', 'label' => 'A.', 'count' => 2, 'points' => 0], ['rule_key' => 'b', 'label' => 'B.', 'count' => 1, 'points' => 7]], $d->awards);
        $this->assertSame(3, $d->pointsReversed);
        $this->assertSame(25, $d->balance);
        $this->assertSame(12, $d->expiring['points']);
        $this->assertSame('2026-11-04 08:30', $d->expiring['first_at']->format('Y-m-d H:i'));
    }

    public function test_a_one_day_period_no_awards_and_nothing_expiring_are_all_allowed(): void
    {
        $digests = $this->pull([self::row(['period_end' => '2026-10-12', 'awards' => [], 'expiring_next_30_days' => null])]);

        $this->assertCount(1, $digests);
        $this->assertSame([], $digests[0]->awards);
        $this->assertNull($digests[0]->expiring);
    }
}
