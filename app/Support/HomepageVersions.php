<?php

namespace App\Support;

use Illuminate\Http\Request;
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

    /** The request attribute and session key that hold the homepage a visitor was shown. */
    public const SEEN = 'home.seen';

    /**
     * @var array<string, array{name: string, live: ?string, about: string, view: string}> `live` is null for a page visitors have not seen yet
     */
    public const VERSIONS = [
        'search' => [
            'name' => 'Search first',
            'live' => '28 October to 23 November 2026',
            'about' => '"Find practical business solutions." A search box over a photograph, the platform logos and the researched library.',
            'view' => 'home.search.page',
        ],
        'allinone' => [
            'name' => 'All in one place',
            'live' => '23 to 25 November 2026',
            'about' => '"Your business, all in one place." Discover, Manage and Grow, how it works, and the tools by goal.',
            'view' => 'home.allinone.page',
        ],
        'story' => [
            'name' => 'The story page',
            'live' => '26 November to 5 December 2026',
            'about' => '"A better, more connected way to build your business." The dream, the reality, four things every business needs, and the journey in four steps.',
            'view' => 'home.story.page',
        ],
        'question' => [
            'name' => 'The question page',
            'live' => '6 to 11 December 2026',
            'about' => '"How\'s business going? Really." Questions from a business owner\'s day over photographs, each answered by the part of InfoDot that helps.',
            'view' => 'home.question.page',
        ],
        'plain' => [
            'name' => 'The plain page',
            'live' => '11 to 13 December 2026',
            'about' => '"InfoDot helps businesses start, run and grow." What InfoDot is, how it works in four points, and the public templates.',
            'view' => 'home.plain.page',
        ],
        'office' => [
            'name' => 'The digital office',
            'live' => 'From 13 December 2026',
            'about' => '"Your business gets an office." Where you are in the journey, the step-by-step processes, and the Dot platforms that do the work.',
            'view' => 'welcome',
        ],
        'next' => [
            'name' => 'The next step page',
            'live' => 'From 27 December 2026',
            'about' => 'Six titles, from starting a business to winning bigger work: "What if your business idea could become your next source of income?" One hero with six slides that change by themselves, each with a photograph and the first step of a real process. The visitor can also pick one.',
            'view' => 'home.next.page',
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
     * Notes which homepage a visitor who is not signed in was shown, so what people do next can be compared between them (owner brief, 2026-12-27). The page
     * reads it from the request to count presses; the session a visitor already has carries it to sign-up or sign-in. A look from the switch
     * page is never noted, so it is never counted.
     */
    public static function shown(Request $request, string $key): void
    {
        if ($request->user() !== null) {
            return;
        }
        $request->attributes->set(self::SEEN, $key);
        if ($request->hasSession()) {
            $request->session()->put(self::SEEN, $key);
        }
    }

    /** The homepage this visitor saw before signing up or in, once; null when they came another way. */
    public static function takeSeen(): ?string
    {
        $key = request()->hasSession() ? request()->session()->pull(self::SEEN) : null;

        return is_string($key) && array_key_exists($key, self::VERSIONS) ? $key : null;
    }

    /**
     * @return array<int, string>
     */
    public static function keys(): array
    {
        return array_keys(self::VERSIONS);
    }
}
