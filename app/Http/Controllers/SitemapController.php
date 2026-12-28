<?php

namespace App\Http\Controllers;

use App\Models\Answer;
use App\Models\ProcessTemplate;
use App\Models\Questions;
use App\Models\Solutions;
use App\Models\Team;
use App\Services\Demo\DemoRegistry;
use App\Services\Journey\FindCustomersFeature;
use App\Services\Skills\SkillFinder;
use App\Support\Knowledge\PublicTopics;
use App\Support\Processes\CustomerMethods;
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
        'process-library' => 'weekly',
    ];

    public function __invoke(): Response
    {
        $xml = Cache::remember('sitemap.xml', 3600, function (): string {
            $lines = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];

            foreach (self::PAGES as $name => $frequency) {
                $lines[] = '  <url><loc>'.e(route($name)).'</loc><changefreq>'.$frequency.'</changefreq></url>';
            }

            // The public topic pages (owner, 2026-12-15): the index and every numbered page of every topic a visitor can open.
            $lines[] = '  <url><loc>'.e(route('topics')).'</loc><changefreq>weekly</changefreq></url>';
            app(PublicTopics::class)->listed()->each(function (array $row) use (&$lines) {
                $pages = max(1, (int) ceil($row['questions'] / TopicsController::PUBLIC_PAGE_SIZE));
                for ($page = 1; $page <= $pages; $page++) {
                    $lines[] = '  <url><loc>'.e($row['topic']->url().($page > 1 ? '?page='.$page : '')).'</loc><changefreq>weekly</changefreq></url>';
                }
            });

            // Business pages listed for everyone (R-33): the only businesses a visitor or crawler can open.
            // Demonstration businesses (R-49) are listed for people but are not real: a crawler is never pointed at them.
            Team::query()->listedFor(null)->whereNotIn('id', app(DemoRegistry::class)->ids(Team::class))->with('profile:id,team_id,updated_at')->select(['id', 'uuid', 'updated_at'])
                ->orderBy('id')->limit(5000)->get()
                ->each(function (Team $team) use (&$lines) {
                    $modified = max($team->updated_at?->getTimestamp() ?? 0, $team->profile?->updated_at?->getTimestamp() ?? 0);
                    $lines[] = '  <url><loc>'.e(route('business.show', $team)).'</loc>'.($modified ? '<lastmod>'.date('Y-m-d', $modified).'</lastmod>' : '').'<changefreq>weekly</changefreq></url>';
                });

            // The skills page is worth finding only once it has a business to show.
            if (app(SkillFinder::class)->open()->isNotEmpty()) {
                $lines[] = '  <url><loc>'.e(route('skills')).'</loc><changefreq>weekly</changefreq></url>';
            }

            // The page of ways to find customers, once it is switched on and has something to show.
            if (app(FindCustomersFeature::class)->available() && CustomerMethods::published()->isNotEmpty()) {
                $lines[] = '  <url><loc>'.e(route('find-customers')).'</loc><changefreq>weekly</changefreq></url>';
            }

            // Every published process template has a public page (owner, 2026-12-15).
            ProcessTemplate::published()->orderBy('title')->get(['slug', 'updated_at'])
                ->each(function (ProcessTemplate $template) use (&$lines) {
                    $lines[] = '  <url><loc>'.e(route('process-library.show', $template)).'</loc>'.($template->updated_at ? '<lastmod>'.$template->updated_at->format('Y-m-d').'</lastmod>' : '').'<changefreq>monthly</changefreq></url>';
                });

            // Questions and solutions shared with everyone have a page a visitor or crawler can open (a question in full, a solution in
            // full when it is the official library's, otherwise a preview). The rule is written out here, not left to the visibility
            // scopes, which also let a signed-in person see their own: this list is cached and served to everybody. A question's date
            // is its newest published answer's when that is later: a new answer is a change worth crawling again.
            foreach ([[Solutions::class, fn ($id) => route('solutions.view', ['id' => $id])], [Questions::class, fn ($id) => route('questions.view', ['qid' => $id])]] as [$model, $address]) {
                $query = $model::withoutGlobalScopes()->where('visibility', $model::VISIBILITY_PUBLIC)->whereNull('hidden_at')->whereNull('withdrawn_at')
                    ->whereNotIn('id', app(DemoRegistry::class)->ids($model))->select(['id', 'updated_at']);
                if ($model === Questions::class) {
                    $query->withMax(['answers as last_answer_at' => fn ($answers) => $answers->where('status', Answer::PUBLISHED)], 'updated_at');
                }
                $query->orderBy('id')->limit(5000)->get()
                    ->each(function ($item) use (&$lines, $address) {
                        $modified = max($item->updated_at?->getTimestamp() ?? 0, isset($item->last_answer_at) ? (int) strtotime((string) $item->last_answer_at) : 0);
                        $lines[] = '  <url><loc>'.e($address($item->id)).'</loc>'.($modified ? '<lastmod>'.date('Y-m-d', $modified).'</lastmod>' : '').'<changefreq>monthly</changefreq></url>';
                    });
            }

            $lines[] = '</urlset>';

            return implode("\n", $lines);
        });

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }
}
