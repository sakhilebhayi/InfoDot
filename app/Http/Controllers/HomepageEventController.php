<?php

namespace App\Http\Controllers;

use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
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

    /** @return list<string> every event the homepage may report */
    public static function events(): array
    {
        return [
            ...array_map(fn (int $question): string => 'hero_cta_q'.$question, range(1, 6)),
            'hero_explore',
            ...array_map(fn (string $section): string => 'reach_'.$section, self::SECTIONS),
            'close_cta',
            'close_explore',
        ];
    }

    public function __invoke(Request $request, string $event): Response
    {
        $agent = (string) $request->userAgent();

        if ($agent !== '' && ! preg_match(self::BOTS, $agent)) {
            DB::table('homepage_events')->upsert(
                [['day' => Carbon::today()->toDateString(), 'event' => $event, 'count' => 1]],
                ['day', 'event'],
                ['count' => DB::raw('homepage_events.count + 1')],
            );
        }

        return response()->noContent();
    }

    /**
     * The counts for a period, in page order, for the Growth Centre.
     *
     * @return list<array{event: string, count: int}>
     */
    public static function totals(?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        $counts = DB::table('homepage_events')
            ->when($from, fn ($query) => $query->where('day', '>=', $from->toDateString()))
            ->when($to, fn ($query) => $query->where('day', '<=', $to->toDateString()))
            ->groupBy('event')->selectRaw('event, sum(count) as total')->pluck('total', 'event');

        return array_map(fn (string $event): array => ['event' => $event, 'count' => (int) ($counts[$event] ?? 0)], self::events());
    }
}
