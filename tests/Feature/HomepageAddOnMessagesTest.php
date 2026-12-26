<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ShowsTheOfficeHomepage;
use Tests\TestCase;

/**
 * R-75 phase 1, carried through each homepage since: what InfoDot is is said once, someone who does not know where to start has a path, and
 * the close keeps the guards. Since the repositioned homepage (owner, 2026-12-12) the path is "Where is your business today?".
 */
class HomepageAddOnMessagesTest extends TestCase
{
    use RefreshDatabase;
    use ShowsTheOfficeHomepage;

    private function html(): string
    {
        return html_entity_decode((string) $this->get('/')->assertOk()->getContent(), ENT_QUOTES | ENT_HTML5);
    }

    public function test_what_infodot_is_is_said_once_in_the_hero(): void
    {
        $html = $this->html();

        $this->assertSame(1, substr_count(strip_tags($html), 'Somewhere to work, something to work towards, and the tools to make progress'));
        $this->assertStringNotContainsString('A better and connected way to build business.', $html);
        $this->assertStringNotContainsString("It's one account", $html);
    }

    public function test_the_owners_line_is_said_once(): void
    {
        $html = $this->html();

        $this->assertSame(1, substr_count(strip_tags($html), 'A better, more connected way to build business.'));
    }

    public function test_someone_who_does_not_know_where_to_start_has_a_path(): void
    {
        $html = $this->html();

        $this->assertStringContainsString('Where is your business today?', $html);
        $this->assertStringContainsString('I have an idea', $html);
        $this->assertStringContainsString('Pick the one that sounds most like you.', $html);
    }

    public function test_the_close_and_the_existing_guards_still_hold(): void
    {
        $html = $this->html();

        $this->assertStringContainsString('You started a business to build something.', $html);
        $this->assertStringNotContainsStringIgnoringCase('guarantee', $html);
        $this->assertStringNotContainsString('—', strip_tags($html));
    }
}
