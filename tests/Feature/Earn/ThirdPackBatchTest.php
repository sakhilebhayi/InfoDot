<?php

namespace Tests\Feature\Earn;

use App\Services\Earn\IdeaFinder;
use Tests\TestCase;

/**
 * R-76: the third batch of business packs. Each one has to be followable (a numbered path with a way to tell each step worked), safe (no income
 * promise, the tax and registration notes, no retired platform names), sourced (real addresses, a review date) and shaped for the idea finder.
 */
class ThirdPackBatchTest extends TestCase
{
    /** @return array<string, array<string, mixed>> */
    private function packs(): array
    {
        $all = [];
        // The third batch (new packs) and the fourth (the first ten, upgraded to the same standard).
        foreach ((array) glob(database_path('earn/packs_batch[34]_*.php')) as $path) {
            $all += (array) require $path;
        }

        return $all;
    }

    public function test_every_pack_in_the_batch_is_complete_followable_and_sourced(): void
    {
        $packs = $this->packs();
        $this->assertNotEmpty($packs);

        foreach ($packs as $slug => $p) {
            $this->assertMatchesRegularExpression('/^[a-z0-9-]{3,80}$/', $slug);
            foreach (['title', 'offer', 'steps', 'who_buys', 'price_note', 'needs', 'first_customer', 'templates', 'legal_tax', 'first_1000', 'sources'] as $field) {
                $this->assertNotSame('', trim((string) ($p[$field] ?? '')), "$slug has no $field");
                $this->assertLessThanOrEqual(5000, strlen((string) $p[$field]), "$slug $field is over 5000 characters");
            }
            $this->assertLessThanOrEqual(120, strlen($p['title']), $slug);
            $this->assertLessThanOrEqual(400, strlen($p['offer']), $slug);

            $steps = array_values(array_filter(array_map('trim', explode("\n", $p['steps']))));
            $this->assertGreaterThanOrEqual(10, count($steps), "$slug has fewer than ten steps");
            foreach ($steps as $i => $line) {
                $this->assertStringStartsWith('Step '.($i + 1).':', $line, "$slug step lines are numbered in order");
                $this->assertStringContainsString('You are done when', $line, "$slug step ".($i + 1).' says how to tell it worked');
            }

            $this->assertStringContainsString('example', strtolower($p['price_note']), "$slug labels its prices as examples");
            $this->assertStringContainsString('SARS', $p['legal_tax'], "$slug says when to register for tax");

            $sources = array_values(array_filter(array_map('trim', explode("\n", $p['sources']))));
            $this->assertGreaterThanOrEqual(6, count($sources), "$slug lists at least five sources and a review line");
            $this->assertStringContainsString('Last reviewed: 2026-12-02', end($sources), $slug);
            foreach (array_slice($sources, 0, -1) as $line) {
                $this->assertMatchesRegularExpression('#https?://[a-z0-9.-]+\.[a-z]{2,}[^\s]*#i', $line, "$slug source line has a web address: $line");
            }

            $text = strtolower(implode(' ', array_map('strval', array_filter($p, 'is_string'))));
            foreach (['guarantee', 'easy money', 'get rich', 'dot.plug', 'dot.billing', 'dot.farms', 'dot.central', 'dot.memory', 'dot.dopemine'] as $banned) {
                $this->assertStringNotContainsString($banned, $text, "$slug contains '$banned'");
            }
            $this->assertStringNotContainsString("\u{2014}", implode(' ', array_filter($p, 'is_string')), "$slug has an em dash");
            $this->assertStringNotContainsString("\u{2013}", implode(' ', array_filter($p, 'is_string')), "$slug has an en dash");
        }
    }

    public function test_every_pack_in_the_batch_fits_the_idea_finder_and_the_kit(): void
    {
        foreach ($this->packs() as $slug => $p) {
            if (! isset($p['starts_with'])) {
                continue; // an upgraded pack carries words only: its matching fields stay as first written
            }
            $this->assertContains($p['starts_with'], ['phone', 'laptop', 'skill'], $slug);
            $this->assertContains((int) $p['budget'], [0, 500, 2000], $slug);
            $this->assertContains((int) $p['hours'], [3, 6, 10], $slug);
            $this->assertContains($p['place'], ['online', 'local', 'both'], $slug);
            $this->assertSame([], array_diff($p['skills'], array_keys(IdeaFinder::SKILLS)), $slug.' skills');
            $this->assertSame([], array_diff($p['enjoys'], array_keys(IdeaFinder::ENJOYS)), $slug.' enjoys');
            $this->assertSame([], array_diff($p['tools'], ['tasks', 'projects', 'emall', 'forms', 'engage', 'press', 'finance', 'hr', 'files', 'sheet', 'docs', 'design', 'pulse', 'notify', 'analytics', 'tutor', 'ehail', 'auction']), $slug.' tools');
            $this->assertNotEmpty($p['skills'], $slug);
        }
    }
}
