<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\HomepageSource;
use Tests\Support\InfodotCss;
use Tests\TestCase;

/**
 * R-57: the public inner pages open on a plate, a heading and a photograph, and stay complete without the motion script.
 * What these tests protect: every lane on Contact points at a real destination, every photograph says who took it, and
 * categories with nobody listed no longer fill the directory.
 */
class PublicDesignR57Test extends TestCase
{
    use RefreshDatabase;

    public function test_contact_is_a_split_page_with_the_form_and_a_way_to_every_kind_of_help(): void
    {
        $html = $this->get('/contact')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringContainsString('class="ix-cs"', $html);
        foreach ([route('help'), route('faqs'), route('status'), route('business-tools'), route('security')] as $href) {
            $this->assertStringContainsString('href="'.$href.'"', $html);
        }
        $this->assertStringNotContainsString('Photograph by', $html, 'credits live on the Photo credits section of the About page, not on the picture');
        $this->assertStringContainsString('Please do not write passwords', $html);
    }

    public function test_the_contact_form_is_always_there_with_its_hidden_trap_for_bots(): void
    {
        config(['mail.contact_to' => null, 'support.general_to' => null]);
        $this->get('/contact')->assertOk()->assertSee('name="website"', false)->assertSee('Send message');
    }

    public function test_every_unsplash_photograph_on_the_pages_is_credited_on_the_about_page(): void
    {
        $about = $this->get('/about')->assertOk()->getContent();

        foreach (['Vije Vijendranath', 'Simon Hurry', 'Mario Scheibl', 'Amy Harrison', 'Clodagh Da Paixao', 'Nigel SB Photography', 'FitNish Media'] as $author) {
            $this->assertStringContainsString($author, $about, "{$author} is credited");
        }
        $this->assertStringContainsString('unsplash.com/license', $about);
    }

    public function test_the_reading_pages_open_on_a_plate_and_a_photograph(): void
    {
        foreach (['/about', '/features', '/faqs'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();
            $this->assertStringContainsString('class="pg-plate"', $html, $path);
            $this->assertStringContainsString('class="pg-strip"', $html, $path);
            $this->assertStringContainsString('has-motion', $html, $path);
            $this->assertStringContainsString('__motionFailsafe', $html, "{$path}: the layout shows the page if the motion script is late");
        }
    }

    public function test_the_directory_puts_empty_categories_behind_one_disclosure(): void
    {
        $html = $this->get('/businesses')->assertOk()->getContent();

        $this->assertStringContainsString('ix-dir__more-cats', $html);
        $this->assertStringContainsString('more categor', $html);
        $this->assertStringNotContainsString('Photograph by', $html);
    }

    public function test_motion_for_these_pages_only_hides_things_while_the_motion_flag_is_set(): void
    {
        $css = InfodotCss::source();
        preg_match_all('/([^{}]*\[data-pg-(?:in|reveal)\][^{}]*)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);
        $this->assertNotEmpty($rules);
        foreach ($rules as [, $selector, $body]) {
            if (str_contains($body, 'opacity: 0;')) {
                $this->assertStringContainsString('.has-motion', $selector, 'content may only start hidden while the motion script is running');
            }
        }

        $js = (string) file_get_contents(resource_path('js/pages.js'));
        // The reduced-motion check moved into the shared motion module (R-64 phase 2); this page still asks it before doing anything.
        $this->assertStringContainsString('reducedMotion()', $js);
        $this->assertStringContainsString('prefers-reduced-motion: reduce', (string) file_get_contents(resource_path('js/motion.js')));
        $this->assertStringContainsString('motion-failsafe', $js);
        $this->assertStringNotContainsString("addEventListener('scroll'", $js);
    }

    public function test_the_home_hero_has_one_heading_one_search_and_nine_questions_with_a_pause_button(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'id="hero-title"'), 'the words appear once, not once per scene');
        $this->assertSame(1, substr_count($html, 'class="lp-search"'), 'one search box');
        // Owner, 2026-12-11: the questions stand beside what InfoDot is, without photographs; a signed-in person gets one photograph.
        $this->assertSame(0, substr_count($html, 'data-hq-photo'));
        $this->assertSame(5, substr_count($html, 'data-hq-slide '));
        $this->assertStringContainsString('data-hq-pause', $html, 'the changing questions can always be paused');
        $this->assertStringContainsString('aria-label="Pause the changing questions"', $html);
        $this->assertStringNotContainsString('Photograph by', $html, 'credits live on the About page');

        $js = (string) file_get_contents(resource_path('js/landing.js'));
        $this->assertStringContainsString('userPaused = reduce', $js, 'nothing changes by itself when motion is reduced');
    }

    public function test_no_photograph_is_used_in_two_places(): void
    {
        $files = array_merge(
            glob(resource_path('views/*.blade.php')) ?: [],
            glob(resource_path('views/partials/home-hero*.blade.php')) ?: [],
            glob(resource_path('views/businesses/index.blade.php')) ?: [],
        );
        $uses = [];
        foreach ($files as $file) {
            // The homepage's sections are partials since refactoring 4m: read the page with them in place, as one file.
            $source = basename($file) === 'welcome.blade.php' ? HomepageSource::source() : (string) file_get_contents($file);
            preg_match_all('#resources/img/(?:pages|landing)/([a-z0-9-]+?)(?:-\d+)?\.jpg#', $source, $m);
            // Some pages name their photographs through a small helper, $img('name-1600'); count those too.
            preg_match_all('#\$img\(\'([a-z0-9-]+?)(?:-\d+)?\'\)#', $source, $helper);
            // R-80: the hero lists its photographs by name, one for each question.
            preg_match_all("#'photo' => '([a-z0-9-]+)'#", $source, $listed);
            foreach (array_unique(array_merge($m[1], $helper[1], $listed[1])) as $name) {
                $uses[$name][] = basename($file);
            }
        }
        foreach ($uses as $name => $where) {
            $this->assertCount(1, array_unique($where), "the photograph {$name} appears in more than one place: ".implode(', ', array_unique($where)));
        }
        // Owner, 2026-12-11: the homepage carries fewer photographs (the hero questions and the dream section had five of their own).
        $this->assertGreaterThanOrEqual(8, count($uses), 'the pages use a spread of different photographs');
    }
}
