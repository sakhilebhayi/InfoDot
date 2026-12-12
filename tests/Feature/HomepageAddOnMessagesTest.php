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

    public function test_what_infodot_is_is_said_once_in_the_hero(): void
    {
        $html = $this->html();

        // Owner, 2026-12-11: the hero says what InfoDot is; the promise band and its "one account" line made way for "How InfoDot works".
        $this->assertSame(1, substr_count(strip_tags($html), 'InfoDot helps businesses start, run and grow.'));
        $this->assertStringNotContainsString('A better and connected way to build business.', $html);
        $this->assertStringNotContainsString("It's one account", $html);
    }

    public function test_someone_who_does_not_know_where_to_start_has_a_path(): void
    {
        $html = $this->html();

        $this->assertStringContainsString('Still an idea', $html);
        $this->assertStringContainsString('Read the first steps.', $html);
        $this->assertStringContainsString("You don't have to learn the whole ecosystem first.", $html);
    }

    public function test_the_close_and_the_existing_guards_still_hold(): void
    {
        $html = $this->html();

        $this->assertStringContainsString("There's a place for your business here.", $html);
        $this->assertStringNotContainsStringIgnoringCase('guarantee', $html);
        $this->assertStringNotContainsString('—', strip_tags($html));
    }
}
