<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The homepages InfoDot has had, kept so the official account can choose which one visitors see (owner, 2026-12-26).
 * Each version is a page body on today's public layout; the choice is one row in site_settings.
 */
final class HomepageVersions
{
    public const DEFAULT = 'office';

    private const CACHE_KEY = 'site.homepage';

    /**
     * @var array<string, array{name: string, live: string, about: string, view: string}>
     */
    public const VERSIONS = [
        'story' => [
            'name' => 'The story page',
            'live' => '26 November to 5 December 2026',
            'about' => '"A better, more connected way to build your business." The dream, the reality, four things every business needs, and the journey in four steps.',
            'view' => 'home.story.page',
        ],
        'office' => [
            'name' => 'The digital office',
            'live' => 'From 13 December 2026',
            'about' => '"Your business gets an office." Where you are in the journey, the step-by-step processes, and the Dot platforms that do the work.',
            'view' => 'welcome',
        ],
    ];

    public static function current(): string
    {
        $key = Cache::rememberForever(self::CACHE_KEY, function (): string {
            if (! Schema::hasTable('site_settings')) {
                return self::DEFAULT;
            }

            return (string) (DB::table('site_settings')->where('key', 'homepage')->value('value') ?? self::DEFAULT);
        });

        return array_key_exists($key, self::VERSIONS) ? $key : self::DEFAULT;
    }

    public static function view(?string $key = null): string
    {
        return self::VERSIONS[$key ?? self::current()]['view'] ?? self::VERSIONS[self::DEFAULT]['view'];
    }

    public static function choose(string $key, ?int $userId): void
    {
        DB::table('site_settings')->updateOrInsert(['key' => 'homepage'], ['value' => $key, 'updated_by' => $userId, 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<int, string>
     */
    public static function keys(): array
    {
        return array_keys(self::VERSIONS);
    }
}
