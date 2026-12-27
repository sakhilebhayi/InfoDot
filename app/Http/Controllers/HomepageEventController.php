<?php

namespace App\Http\Controllers;

use App\Support\HomepageVersions;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * R-80: counts what happens on the homepage (which hero button was pressed and under which question, how far down the story people read).
 * A count per day and event only: no cookie, no identifier and nothing about the visitor is stored. Crawlers are not counted.
 */
class HomepageEventController extends Controller
{
    /** The parts of the story, in page order. Reaching each one is an event of its own. */
    public const SECTIONS = ['where', 'library', 'process', 'platforms', 'office', 'different', 'network', 'trust', 'close'];

    private const BOTS = '/bot|crawl|spider|slurp|preview|facebookexternalhit|curl|wget|python|headless|lighthouse/i';

    /** What is counted for each homepage, so the versions can be compared: shown, "Create account" pressed, "Sign in" pressed. */
    private const BY_VERSION = ['shown', 'join', 'signin'];

    /** @return list<string> every event the homepage may report */
    public static function events(): array
    {
        $byVersion = array_map(fn (string $what): array => array_map(fn (string $key): string => $what.'_'.$key, HomepageVersions::keys()), self::BY_VERSION);

        return [...self::shared(), ...array_merge(...$byVersion)];
    }

    /** @return list<string> the events that are not kept apart by homepage */
    private static function shared(): array
    {
        return [
            ...array_map(fn (int $question): string => 'hero_cta_q'.$question, range(1, 6)),
            'hero_explore',
            ...array_map(fn (string $section): string => 'reach_'.$section, self::SECTIONS),
            'close_cta',
            'close_explore',
            ...array_map(fn (string $situation): string => 'pick_'.$situation, array_keys((array) config('homepage.next_steps'))),
        ];
    }

    public function __invoke(Request $request, string $event): Response
    {
        $agent = (string) $request->userAgent();

        if ($agent !== '' && ! preg_match(self::BOTS, $agent)) {
            self::add($event);
        }

        return response()->noContent();
    }

    private static function add(string $event): void
    {
        DB::table('homepage_events')->upsert(
            [['day' => Carbon::today()->toDateString(), 'event' => $event, 'count' => 1]],
            ['day', 'event'],
            ['count' => DB::raw('homepage_events.count + 1')],
        );
    }

    /** A sign-in finished by somebody who saw a homepage earlier in the same visit. Counted here, never sent by a page. */
    public static function signedIn(string $version): void
    {
        self::add('signedin_'.$version);
    }

    /**
     * Each homepage beside the others: how often it was shown, the presses and the finished sign-ins. Accounts come from the sign-up step
     * (OnboardingFunnel::byHomepage).
     *
     * @return array<string, array{shown: int, join: int, signin: int, signedin: int}>
     */
    public static function byVersion(?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        $counts = self::counts($from, $to);

        return collect(HomepageVersions::keys())->mapWithKeys(fn (string $key): array => [$key => [
            'shown' => (int) ($counts['shown_'.$key] ?? 0),
            'join' => (int) ($counts['join_'.$key] ?? 0),
            'signin' => (int) ($counts['signin_'.$key] ?? 0),
            'signedin' => (int) ($counts['signedin_'.$key] ?? 0),
        ]])->all();
    }

    /**
     * The counts for a period, in page order, for the Growth Centre.
     *
     * @return list<array{event: string, count: int}>
     */
    public static function totals(?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        $counts = self::counts($from, $to);

        return array_map(fn (string $event): array => ['event' => $event, 'count' => (int) ($counts[$event] ?? 0)], self::shared());
    }

    /** @return Collection<string, int|string> */
    private static function counts(?CarbonInterface $from, ?CarbonInterface $to): Collection
    {
        return DB::table('homepage_events')
            ->when($from, fn ($query) => $query->where('day', '>=', $from->toDateString()))
            ->when($to, fn ($query) => $query->where('day', '<=', $to->toDateString()))
            ->groupBy('event')->selectRaw('event, sum(count) as total')->pluck('total', 'event');
    }
}
