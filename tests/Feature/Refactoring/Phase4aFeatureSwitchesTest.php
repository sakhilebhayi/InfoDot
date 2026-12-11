<?php

namespace Tests\Feature\Refactoring;

use App\Models\PlatformFeature;
use App\Services\Commercial\BillingPageFeature;
use App\Services\Journey\GoalsFeature;
use App\Services\Journey\InsightsFeature;
use App\Services\Journey\RecommendationsFeature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Refactoring Phase 4a: the four InfoDot feature switches that still read their own row, pinned before they move onto
 * InfoDotFeature. Each opens only when its row is available (a missing row is closed), reads the row once, and the three
 * journey switches open only while the journey desk is open too.
 */
class Phase4aFeatureSwitchesTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: class-string, 1: string, 2: bool}> */
    public static function switches(): array
    {
        return [
            'goals' => [GoalsFeature::class, 'journey_goals', true],
            'insights' => [InsightsFeature::class, 'journey_insights', true],
            'recommendations' => [RecommendationsFeature::class, 'journey_recommendations', true],
            'billing page' => [BillingPageFeature::class, 'billing_page', false],
        ];
    }

    private function set(string $key, ?string $state): void
    {
        PlatformFeature::query()->where('platform_key', 'infodot')->where('key', $key)->delete();

        if ($state !== null) {
            PlatformFeature::query()->create(['platform_key' => 'infodot', 'key' => $key, 'name' => $key, 'state' => $state]);
        }
    }

    #[DataProvider('switches')]
    public function test_a_switch_opens_only_when_its_row_is_available(string $class, string $key, bool $needsDesk): void
    {
        $this->assertSame('infodot', $class::PLATFORM);
        $this->assertSame($key, $class::KEY);
        $this->set('journey_desk', PlatformFeature::AVAILABLE);

        $this->set($key, null);
        $this->assertFalse((new $class)->available(), 'a missing row is closed');
        $this->assertNull((new $class)->row());

        foreach (PlatformFeature::STATES as $state) {
            $this->set($key, $state);
            $this->assertSame($state === PlatformFeature::AVAILABLE, (new $class)->available(), $state);
            $this->assertSame($state, (new $class)->row()?->state);
        }

        $this->set($key, PlatformFeature::AVAILABLE);
        foreach ([PlatformFeature::DEVELOPMENT, null] as $desk) {
            $this->set('journey_desk', $desk);
            $this->assertSame(! $needsDesk, (new $class)->available(), 'desk '.($desk ?? 'missing'));
        }
    }

    #[DataProvider('switches')]
    public function test_the_row_is_read_once_per_instance(string $class, string $key, bool $needsDesk): void
    {
        $this->set($key, null);
        $switch = new $class;

        DB::enableQueryLog();
        $switch->row();
        $switch->row();
        $switch->available();
        $reads = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'platform_features') && in_array($key, $q['bindings'], true));
        DB::disableQueryLog();

        $this->assertCount(1, $reads, 'a missing row is remembered too');
    }
}
