<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * R-75 phase 1, carried into R-80's question-led homepage: add-on messages on the homepage ("Business is hard enough. Getting the support you need shouldn't be."). They are
 * additions: the hero, the story sections and the journey tabs keep their own words, and every new link is a real public page.
 */
class HomepageAddOnMessagesTest extends TestCase
{
    use RefreshDatabase;

    private function html(): string
    {
        return html_entity_decode((string) $this->get('/')->assertOk()->getContent(), ENT_QUOTES | ENT_HTML5);
    }

    public function test_the_central_proposition_is_said_once_on_the_promise_band(): void
    {
        $html = $this->html();

        // R-80 (owner brief 2026-12-05): the band now carries the turn of the story. The R-75 promise line and the old hero heading made way for it.
        $this->assertSame(1, substr_count(strip_tags($html), 'A better and connected way to build business.'));
        $this->assertStringContainsString("What if you didn't have to work it all out alone?", $html);
        $this->assertStringContainsString('We connect you to the knowledge, tools and business opportunities to start, manage and grow.', $html);
    }

    public function test_someone_who_does_not_know_where_to_start_has_a_path(): void
    {
        $html = $this->html();

        $this->assertStringContainsString('Still an idea', $html);
        $this->assertStringContainsString('Read the first steps.', $html);
        $this->assertStringContainsString("You don't have to learn the whole ecosystem first.", $html);
    }

    public function test_every_journey_stage_carries_one_feeling_line(): void
    {
        $html = $this->html();

        foreach ([
            "You don't need everything figured out before you begin.",
            'Fewer places to look, so the day-to-day feels more organised.',
            "The people you need are easier to find when they're in one place.",
            'Progress one step at a time, with the numbers that matter in view.',
            'Ways to put your skills to work, without needing a business plan first.',
        ] as $line) {
            $this->assertStringContainsString($line, $html);
        }
    }

    public function test_the_close_and_the_existing_guards_still_hold(): void
    {
        $html = $this->html();

        $this->assertStringContainsString("Whatever the honest answer is, you don't have to work on it alone.", $html);
        $this->assertStringNotContainsStringIgnoringCase('guarantee', $html);
        $this->assertStringNotContainsString('—', strip_tags($html));
    }
}
