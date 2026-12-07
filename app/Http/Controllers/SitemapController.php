<?php

namespace App\Http\Controllers;

use App\Models\Questions;
use App\Models\Solutions;
use App\Models\Team;
use App\Services\Demo\DemoRegistry;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * sitemap.xml (R-17 §13): the public, guest-readable pages only. Nothing behind sign-in belongs here — private
 * content is protected by authorisation, never by omission from a sitemap. Served from code so the list cannot
 * drift from the routes that actually exist.
 */
class SitemapController extends Controller
{
    /** route name => how often the page meaningfully changes */
    private const PAGES = [
        'welcome' => 'weekly',
        'about' => 'monthly',
        'features' => 'monthly',
        'business-tools' => 'monthly',
        'faqs' => 'monthly',
        'contact' => 'yearly',
        'complains' => 'yearly',
        'terms' => 'monthly',
        'policy' => 'monthly',
        'cookies' => 'yearly',
        'security' => 'yearly',
        'businesses.index' => 'daily',
    ];

    public function __invoke(): Response
    {
        $xml = Cache::remember('sitemap.xml', 3600, function (): string {
            $lines = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];

            foreach (self::PAGES as $name => $frequency) {
                $lines[] = '  <url><loc>'.e(route($name)).'</loc><changefreq>'.$frequency.'</changefreq></url>';
            }

            // Business pages listed for everyone (R-33): the only businesses a visitor or crawler can open.
            // Demonstration businesses (R-49) are listed for people but are not real: a crawler is never pointed at them.
            Team::query()->listedFor(null)->whereNotIn('id', app(DemoRegistry::class)->ids(Team::class))->with('profile:id,team_id,updated_at')->select(['id', 'uuid', 'updated_at'])
                ->orderBy('id')->limit(5000)->get()
                ->each(function (Team $team) use (&$lines) {
                    $modified = max($team->updated_at?->getTimestamp() ?? 0, $team->profile?->updated_at?->getTimestamp() ?? 0);
                    $lines[] = '  <url><loc>'.e(route('business.show', $team)).'</loc>'.($modified ? '<lastmod>'.date('Y-m-d', $modified).'</lastmod>' : '').'<changefreq>weekly</changefreq></url>';
                });

            // Questions and solutions shared with everyone have a preview a visitor or crawler can open (reading in full needs an account).
            // The rule is written out here, not left to the visibility scopes, which also let a signed-in person see their own:
            // this list is cached and served to everybody. Demonstration questions and solutions are listed like the rest
            // (owner decision 2026-12-07); demonstration businesses, above, are not.
            foreach ([[Solutions::class, fn ($id) => route('solutions.view', ['id' => $id])], [Questions::class, fn ($id) => route('questions.view', ['qid' => $id])]] as [$model, $address]) {
                $model::withoutGlobalScopes()->where('visibility', $model::VISIBILITY_PUBLIC)->whereNull('hidden_at')->whereNull('withdrawn_at')
                    ->select(['id', 'updated_at'])
                    ->orderBy('id')->limit(5000)->get()
                    ->each(function ($item) use (&$lines, $address) {
                        $lines[] = '  <url><loc>'.e($address($item->id)).'</loc>'.($item->updated_at ? '<lastmod>'.$item->updated_at->format('Y-m-d').'</lastmod>' : '').'<changefreq>monthly</changefreq></url>';
                    });
            }

            $lines[] = '</urlset>';

            return implode("\n", $lines);
        });

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }
}
