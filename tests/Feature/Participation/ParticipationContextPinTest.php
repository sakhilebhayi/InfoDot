<?php

namespace Tests\Feature\Participation;

use App\Models\User;
use App\Services\Participation\ParticipationClient;
use App\Services\Participation\ParticipationUnavailableException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Refactoring Phase 4g: pins ParticipationClient::context at the edges of the documented shape, so the reading of the
 * topic rows can move into its own method without a row being read differently.
 */
class ParticipationContextPinTest extends TestCase
{
    use FakesMemory;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeMemory();
    }

    private function answering(User $user, mixed $data): ParticipationClient
    {
        $this->memoryOverride['GET /api/participation/{uuid}/context'] = Http::response(['data' => $data]);
        $this->app->forgetInstance(ParticipationClient::class);

        return app(ParticipationClient::class);
    }

    public function test_rows_at_each_edge_are_kept_or_left_out_exactly(): void
    {
        $user = User::factory()->create();
        $context = $this->answering($user, ['consent' => ['granted' => false], 'topics' => [
            ['topic' => 'zero', 'count' => 0],
            ['topic' => 'two-parts', 'count' => 1, 'kinds' => ['accepted' => 0, 'verified' => -1, 'liked' => 4]],
            ['topic' => 'strings', 'count' => 2, 'kinds' => ['accepted' => '2', 'verified' => 1.0]], // JSON sends 1.0 as 1, an int
            ['topic' => 'kinds-not-a-list', 'count' => 5, 'kinds' => 'accepted'],
            ['topic' => 'negative', 'count' => -1],
            ['topic' => '-leading-hyphen', 'count' => 1],
            ['topic' => 'double--hyphen', 'count' => 1],
            ['topic' => 7, 'count' => 1],
            ['count' => 1],
        ]])->context($user);

        $this->assertFalse($context->granted);
        $this->assertSame([
            ['topic' => 'zero', 'count' => 0, 'kinds' => []],
            ['topic' => 'two-parts', 'count' => 1, 'kinds' => ['accepted' => 0]],
            ['topic' => 'strings', 'count' => 2, 'kinds' => ['verified' => 1]],
            ['topic' => 'kinds-not-a-list', 'count' => 5, 'kinds' => []],
        ], $context->topics);
    }

    /** @return array<string, array{mixed}> */
    public static function malformed(): array
    {
        return [
            'topics keyed by name' => [['consent' => ['granted' => true], 'topics' => ['a' => ['topic' => 'a', 'count' => 1]]]],
            'topics missing' => [['consent' => ['granted' => true]]],
            'consent as a string' => [['consent' => ['granted' => 'yes'], 'topics' => []]],
            'consent missing' => [['topics' => []]],
            'data not an object' => ['nothing'],
        ];
    }

    #[DataProvider('malformed')]
    public function test_an_answer_not_in_the_documented_shape_is_unavailable_as_malformed(mixed $data): void
    {
        $user = User::factory()->create();

        try {
            $this->answering($user, $data)->context($user);
            $this->fail('Unavailable was expected.');
        } catch (ParticipationUnavailableException $e) {
            $this->assertSame(ParticipationUnavailableException::MALFORMED, $e->reason);
        }
    }

    public function test_an_empty_list_with_consent_is_read_as_nothing_yet(): void
    {
        $user = User::factory()->create();
        $context = $this->answering($user, ['consent' => ['granted' => true], 'topics' => []])->context($user);

        $this->assertTrue($context->granted);
        $this->assertSame([], $context->topics);
    }
}
