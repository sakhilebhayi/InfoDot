<?php

namespace Tests\Feature\Refactoring;

use App\Http\Controllers\PlatformCatalogueController;
use App\Models\PlatformEntitlement;
use App\Models\PlatformEntitlementEvent;
use App\Models\Seminar;
use App\Models\Team;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Knowledge\NoticeWords;
use App\Services\Library\MemoryRecommendationsClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Refactoring Phase 3d: the output of the three private methods this step breaks into steps, pinned before it.
 * They are private and reached in many ways from outside, so they are called directly here: the notice sentence for
 * every kind of notice, a platform's history line for every kind of event, and one Dot.Memory recommendation read.
 *
 * The notice sentences are in tests/Fixtures/notice-words.json, written once from the code as it was before the
 * refactoring (set NOTICE_WORDS_WRITE=1 to write it again, only when the wording is changed on purpose).
 */
class Phase3dPinsTest extends TestCase
{
    use RefreshDatabase;

    private function invokePrivate(object $on, string $method, mixed ...$args): mixed
    {
        return (new ReflectionMethod($on, $method))->invoke($on, ...$args);
    }

    public function test_every_notice_sentence_reads_as_before(): void
    {
        $words = app(NoticeWords::class);
        $kinds = array_values(array_unique(array_filter((new ReflectionClass(UserNotice::class))->getConstants(), 'is_string')));
        $seminars = [
            'no seminar' => null,
            'seminar running' => new Seminar,
            'removed, complainants refunded' => new Seminar(['removed_at' => now(), 'removed_refunds' => 'complainants']),
            'removed, none refunded' => new Seminar(['removed_at' => now(), 'removed_refunds' => 'none']),
            'removed, all refunded' => new Seminar(['removed_at' => now(), 'removed_refunds' => 'all']),
        ];

        $sentences = [];
        foreach ($kinds as $kind) {
            foreach ($seminars as $label => $seminar) {
                $sentences["{$kind} / {$label}"] = $this->invokePrivate($words, 'words', $kind, '  How do I register for VAT? ', $seminar);
            }
            $sentences["{$kind} / long title"] = $this->invokePrivate($words, 'words', $kind, str_repeat('word ', 30));
        }

        $path = base_path('tests/Fixtures/notice-words.json');
        if (getenv('NOTICE_WORDS_WRITE') === '1') {
            file_put_contents($path, json_encode($sentences, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
        }

        $this->assertFileExists($path);
        $this->assertSame(json_decode((string) file_get_contents($path), true), $sentences);
    }

    public function test_every_platform_history_line_reads_as_before(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');
        $owner = User::factory()->create(['name' => 'Thandi Mokoena']);
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false]);
        $member = User::factory()->create(['name' => 'Sipho Dube']);
        $team->users()->attach($member, ['role' => 'member']);
        $staff = User::factory()->create(['name' => 'An InfoDot moderator']);

        $events = [
            ['activated', $owner, ['source' => 'unpriced_free']],
            ['activated', $owner, ['source' => 'free']],
            ['activated', $owner, ['source' => 'paid']],
            ['activated', null, []],
            ['deactivated', $owner, []],
            ['complimentary_granted', $staff, []],
            ['suspended', $staff, []],
            ['restored', $staff, []],
            ['access_mode_changed', $owner, ['to' => PlatformEntitlement::SELECTED]],
            ['access_mode_changed', $owner, ['to' => 'everyone']],
            ['user_granted', $owner, ['user_uuid' => $member->uuid]],
            ['user_revoked', $owner, ['user_uuid' => 'no-such-person']],
            ['user_granted', $member, []],
            ['complimentary_ended', null, []],
            ['trial_started', $owner, []],
            ['trial_ended', null, []],
            ['subscription_requested', $owner, []],
            ['payment_confirmed', null, []],
            ['renewal_confirmed', null, []],
            ['payment_failed', null, []],
            ['grace_ended', null, []],
            ['refunded', null, []],
            ['cancelled', $owner, []],
            ['period_ended', null, []],
            ['something_new_here', null, []],
        ];

        foreach ($events as [$type, $actor, $details]) {
            PlatformEntitlementEvent::create(['team_id' => $team->id, 'platform_key' => 'hr', 'actor_id' => $actor?->id, 'type' => $type, 'details' => $details ?: null, 'created_at' => now()]);
        }
        PlatformEntitlementEvent::create(['team_id' => $team->id, 'platform_key' => 'tasks', 'type' => 'activated', 'created_at' => now()]);

        $history = $this->invokePrivate(app(PlatformCatalogueController::class), 'history', $team, 'hr');

        $this->assertSame([
            ['Something new here', 'InfoDot'],
            ['Paid period ended', 'InfoDot'],
            ['Plan cancelled', 'Thandi Mokoena'],
            ['Payment refunded, access ended', 'InfoDot'],
            ['Access stopped, payment not settled', 'InfoDot'],
            ['Payment did not go through', 'InfoDot'],
            ['Plan renewed', 'InfoDot'],
            ['Payment confirmed', 'InfoDot'],
            ['Paid plan asked for, waiting for the payment', 'Thandi Mokoena'],
            ['Trial ended', 'InfoDot'],
            ['Trial started', 'Thandi Mokoena'],
            ['The period at no charge ended', 'InfoDot'],
            ['Added someone who has since left', 'Sipho Dube'],
            ['Removed someone who has since left', 'Thandi Mokoena'],
            ['Added Sipho Dube', 'Thandi Mokoena'],
            ['Opened to everyone in the company', 'Thandi Mokoena'],
            ['Limited to selected people', 'Thandi Mokoena'],
            ['Restored by InfoDot', 'InfoDot'],
            ['Paused by InfoDot', 'InfoDot'],
            ['Given at no charge by InfoDot', 'InfoDot'],
            ['Switched off', 'Thandi Mokoena'],
            ['Switched on', 'InfoDot'],
            ['Switched on', 'Thandi Mokoena'],
            ['Switched on, free', 'Thandi Mokoena'],
            ['Switched on, free while pricing is being finalised', 'Thandi Mokoena'],
        ], $history->map(fn (array $line) => [$line['text'], $line['by']])->all());
        $this->assertSame('2026-12-10 10:00:00', $history->first()['at']->toDateTimeString());
    }

    public function test_a_memory_recommendation_is_read_only_in_the_documented_shape(): void
    {
        $client = app(MemoryRecommendationsClient::class);
        $good = ['decision_event_id' => 'dec-1', 'contribution_ref' => ' infodot:answer:42 ', 'verdict' => MemoryRecommendationsClient::VERDICT];

        foreach ([
            'not a row' => 'x',
            'no id' => array_diff_key($good, ['decision_event_id' => 1]),
            'empty id' => ['decision_event_id' => ''] + $good,
            'id too long' => ['decision_event_id' => str_repeat('d', 121)] + $good,
            'id a number' => ['decision_event_id' => 5] + $good,
            'ref a number' => ['contribution_ref' => 42] + $good,
            'ref about something else' => ['contribution_ref' => 'infodot:question:42'] + $good,
            'another verdict' => ['verdict' => 'ignore'] + $good,
        ] as $label => $row) {
            $this->assertNull($this->invokePrivate($client, 'item', $row), $label);
        }

        $this->assertSame([
            'decision_event_id' => 'dec-1', 'contribution_ref' => 'infodot:answer:42', 'confidence' => null, 'rationale' => [],
            'rule_version' => null, 'decided_at' => null, 'status' => null,
        ], $this->invokePrivate($client, 'item', $good));

        $this->assertSame([
            'decision_event_id' => str_repeat('d', 120), 'contribution_ref' => 'infodot:solution:7', 'confidence' => 0.82,
            'rationale' => [
                ['rule' => 'reused', 'effect' => '1', 'detail' => ''],
                ['rule' => 'accepted', 'effect' => '+0.3', 'detail' => 'by the asker'],
            ],
            'rule_version' => '3', 'decided_at' => '2026-12-01T10:00:00Z', 'status' => 'open',
        ], $this->invokePrivate($client, 'item', [
            'decision_event_id' => str_repeat('d', 120), 'contribution_ref' => 'infodot:solution:7', 'verdict' => MemoryRecommendationsClient::VERDICT,
            'confidence' => 0.82,
            'rationale' => [['rule' => 'reused', 'effect' => true, 'detail' => ['x']], 'junk', ['effect' => 'no rule'], ['rule' => 'accepted', 'effect' => '+0.3', 'detail' => 'by the asker']],
            'rule_version' => 3, 'decided_at' => '2026-12-01T10:00:00Z', 'status' => 'open',
        ]));

        foreach (['7' => '7', 'confidence as text' => 'high', 'int' => 3] as $confidence) {
            $this->assertSame($confidence, $this->invokePrivate($client, 'item', ['confidence' => $confidence] + $good)['confidence']);
        }
        $read = $this->invokePrivate($client, 'item', ['confidence' => ['x'], 'rationale' => 'none', 'rule_version' => ['x'], 'decided_at' => 5, 'status' => 1] + $good);
        $this->assertSame([null, [], null, null, null], [$read['confidence'], $read['rationale'], $read['rule_version'], $read['decided_at'], $read['status']]);
    }
}
