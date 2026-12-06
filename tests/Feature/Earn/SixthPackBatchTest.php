<?php

namespace Tests\Feature\Earn;

use App\Models\BusinessPack;
use App\Services\Earn\IdeaFinder;
use App\Support\Earn\PackDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * R-76, the sixth batch of business packs (owner, 2026-12-06). The same standard as the third batch, with one more rule the owner asked for: a
 * reader must be able to run the business with InfoDot and the Dot platforms, so at least five steps of every pack use one by name.
 */
class SixthPackBatchTest extends TestCase
{
    use RefreshDatabase;

    /** Platforms a pack may send a reader to. The others are not ready for a first-time seller, or are not for small businesses. */
    private const TOOLS = ['tasks', 'projects', 'forms', 'engage', 'press', 'finance', 'hr', 'files', 'sheet', 'docs', 'design', 'pulse', 'notify'];

    /** @return array<string, array<string, mixed>> */
    private function packs(): array
    {
        $all = [];
        foreach ((array) glob(database_path('earn/packs_batch6_*.php')) as $path) {
            $all += (array) require $path;
        }

        return $all;
    }

    public function test_every_pack_is_complete_followable_sourced_and_uses_the_ecosystem(): void
    {
        $packs = $this->packs();
        $this->assertGreaterThanOrEqual(3, count($packs));

        foreach ($packs as $slug => $p) {
            $this->assertMatchesRegularExpression('/^[a-z0-9-]{3,80}$/', $slug);
            foreach (['title', 'offer', 'steps', 'who_buys', 'price_note', 'needs', 'first_customer', 'templates', 'legal_tax', 'first_1000', 'sources'] as $field) {
                $this->assertNotSame('', trim((string) ($p[$field] ?? '')), "$slug has no $field");
                $this->assertLessThanOrEqual(5000, strlen((string) $p[$field]), "$slug $field is over 5000 characters");
            }
            $this->assertLessThanOrEqual(120, strlen($p['title']), $slug);
            $this->assertLessThanOrEqual(400, strlen($p['offer']), $slug);

            $steps = array_values(array_filter(array_map('trim', explode("\n", $p['steps']))));
            $this->assertGreaterThanOrEqual(12, count($steps), "$slug has fewer than twelve steps");
            $withEcosystem = 0;
            foreach ($steps as $i => $line) {
                $this->assertStringStartsWith('Step '.($i + 1).':', $line, "$slug step lines are numbered in order");
                $this->assertStringContainsString('You are done when', $line, "$slug step ".($i + 1).' says how to tell it worked');
                $withEcosystem += (int) preg_match('/InfoDot|Dot\.(Finance|Forms|Design|Tasks|Sheet|docs|Files|Engage|Pulse|HR|Projects|Press|Notify)/', $line);
            }
            $this->assertGreaterThanOrEqual(5, $withEcosystem, "$slug: at least five steps use InfoDot or a Dot platform");

            $this->assertStringContainsString('example', strtolower($p['price_note']), "$slug labels its prices as examples");
            $this->assertStringContainsString('SARS', $p['legal_tax'], "$slug says when to register for tax");

            $sources = array_values(array_filter(array_map('trim', explode("\n", $p['sources']))));
            $this->assertGreaterThanOrEqual(6, count($sources), "$slug lists at least five sources and a review line");
            $this->assertStringContainsString('Last reviewed: 2026-12-06', end($sources), $slug);
            foreach (array_slice($sources, 0, -1) as $line) {
                $this->assertMatchesRegularExpression('#https?://[a-z0-9.-]+\.[a-z]{2,}[^\s]*#i', $line, "$slug source line has a web address: $line");
            }

            $words = implode(' ', array_map('strval', array_filter($p, 'is_string')));
            foreach (['guarantee', 'easy money', 'get rich', 'passive income', 'dot.plug', 'dot.billing', 'dot.farms', 'dot.central', 'dot.memory', 'dot.dopemine', 'dot.emall', 'dot.ehail', 'dot.auction', 'dot.charts', 'dot.mines', 'dot.agents'] as $banned) {
                $this->assertStringNotContainsString($banned, strtolower($words), "$slug contains '$banned'");
            }
            $this->assertStringNotContainsString("\u{2014}", $words, "$slug has an em dash");
            $this->assertStringNotContainsString("\u{2013}", $words, "$slug has an en dash");

            $this->assertContains($p['starts_with'], ['phone', 'laptop', 'skill'], $slug);
            $this->assertContains((int) $p['budget'], [0, 500, 2000, 5000], $slug);
            $this->assertContains((int) $p['hours'], [3, 6, 10], $slug);
            $this->assertContains($p['place'], ['online', 'local', 'both'], $slug);
            $this->assertNotEmpty($p['skills'], $slug);
            $this->assertSame([], array_diff($p['skills'], array_keys(IdeaFinder::SKILLS)), $slug.' skills');
            $this->assertSame([], array_diff($p['enjoys'], array_keys(IdeaFinder::ENJOYS)), $slug.' enjoys');
            $this->assertNotEmpty($p['tools'], $slug);
            $this->assertSame([], array_diff($p['tools'], self::TOOLS), $slug.' tools');
        }
    }

    public function test_no_two_packs_share_a_slug_or_a_title_with_each_other_or_an_earlier_batch(): void
    {
        $slugs = [];
        $titles = [];
        foreach ((array) glob(database_path('earn/packs_*.php')) as $path) {
            foreach ((array) require $path as $slug => $p) {
                if (str_contains((string) $path, 'batch4_')) {
                    continue; // the fourth batch rewrites the words of the first ten: same slugs on purpose
                }
                $this->assertNotContains($slug, $slugs, "$slug appears twice");
                $slugs[] = $slug;
                if (isset($p['title'])) {
                    $this->assertNotContains($p['title'], $titles, $p['title'].' appears twice');
                    $titles[] = $p['title'];
                }
            }
        }
    }

    public function test_the_batch_arrives_in_the_review_queue_and_is_not_published(): void
    {
        $slugs = array_keys($this->packs());
        // The migration does this on a real site; in tests it stands aside so earlier pack counts hold.
        foreach ((array) glob(database_path('earn/packs_batch6_*.php')) as $path) {
            PackDrafts::load((string) $path);
        }

        $this->assertSame(count($slugs), BusinessPack::query()->whereIn('slug', $slugs)->count(), 'every pack loads');
        $this->assertSame(0, BusinessPack::query()->whereIn('slug', $slugs)->where('status', '!=', BusinessPack::IN_REVIEW)->count(), 'none is published before a reviewer reads it');
    }
}
