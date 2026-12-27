<?php

namespace Tests\Feature;

use App\Http\Controllers\HomepageEventController;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\TeamProfile;
use App\Models\User;
use App\Support\HomeLibrary;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ShowsTheOfficeHomepage;
use Tests\TestCase;

/**
 * The repositioned homepage (owner, 2026-12-12, INFODOT_STRATEGIC_REPOSITIONING): InfoDot as the digital office for building, managing and
 * growing a business, with the process library at the centre and the Business Network as one supporting line. The merged design the owner
 * chose: the question hero with an example office beside it, the know-to-improve chain, where the business is today, the library, one process
 * opened, the platforms by the day they fix, the office on a Monday, what makes InfoDot different, and the close. Every number is read from the
 * published library, never written by hand, and the page keeps its old guards: no price talk, no promises, no invented proof.
 */
class HomepageStoryTest extends TestCase
{
    use RefreshDatabase;
    use ShowsTheOfficeHomepage;

    private function html(): string
    {
        return html_entity_decode((string) $this->get('/')->assertOk()->getContent(), ENT_QUOTES | ENT_HTML5);
    }

    private function text(): string
    {
        return (string) preg_replace('/\s+/', ' ', strip_tags($this->html()));
    }

    /** Loads the first batch of library templates and publishes all of them. */
    private function publishLibrary(): void
    {
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        foreach ((array) glob(database_path('processes/templates_batch1_*.php')) as $path) {
            TemplateDrafts::load((string) $path);
        }
        ProcessTemplate::query()->update(['status' => ProcessTemplate::PUBLISHED]);
    }

    public function test_the_hero_gives_the_business_an_office_and_asks_how_business_is_going_inside_it(): void
    {
        $this->publishLibrary();
        $html = $this->html();
        $text = (string) preg_replace('/\s+/', ' ', strip_tags($html));

        // Owner, 2026-12-12: hero option 3, the office is the hero.
        $this->assertSame(1, substr_count($html, '<h1'), 'one main heading');
        $this->assertMatchesRegularExpression('#<h1[^>]*>Your business gets an office\.</h1>#', $html);
        $this->assertStringContainsString('Somewhere to work, something to work towards, and the tools to make progress.', $text);
        $this->assertMatchesRegularExpression('#<a href="'.preg_quote(route('register', ['from' => 'hero']), '#').'"[^>]*>Set up your office</a>#', $html);
        $this->assertMatchesRegularExpression('#<a href="\#where"[^>]*data-hp-event="hero_explore"[^>]*>See how it works</a>#', $html);
        // Inside the example office: the greeting, what needs you, the journey, and the library with its own search.
        $this->assertStringContainsString("Good morning. How's business going? Really.", $text);
        $this->assertStringContainsString('Needs you today', $text);
        $this->assertStringContainsString('Your journey', $text);
        $this->assertStringContainsString('The library', $text);
        $this->assertSame(2, substr_count($html, 'data-ho-find-input'), 'a process search in the hero and one in the library');
        // The old hero is gone: its sentence and the changing questions.
        $this->assertStringNotContainsString('InfoDot helps businesses start, run and grow.', $text);
        $this->assertStringNotContainsString('data-hq-slide', $html);
    }

    public function test_the_page_runs_in_the_owners_order(): void
    {
        $this->publishLibrary();
        $text = $this->text();

        $order = [
            'Your business gets an office.',
            "How's business going? Really.",
            'Know what to do', 'Learn how', 'Get the tools', 'Do the work', 'Track progress', 'Improve',
            'Where is your business today?',
            'How to do the things every business has to do.',
            'Written for the rules you actually deal with.',
            'Open one and it reads like a plan.',
            "Every Dot platform fixes a day you've had.",
            'A reason to open it on Monday.',
            'What makes InfoDot different.',
            'Looking for a supplier, a customer or a partner?',
            'Can I trust it?',
            'You started a business to build something.',
        ];
        $at = -1;
        foreach ($order as $line) {
            $found = strpos($text, $line);
            $this->assertNotFalse($found, $line);
            $this->assertGreaterThan($at, $found, 'out of order: '.$line);
            $at = $found;
        }

        // The directory is one supporting line now, not the story.
        foreach (['Most days look more like this.', 'Is this for a business like mine?', "There's a place for your business here.", 'one account', 'One account'] as $gone) {
            $this->assertStringNotContainsString($gone, $text, $gone);
        }
    }

    public function test_the_library_numbers_are_read_from_the_published_processes(): void
    {
        $this->publishLibrary();
        $inReview = ProcessTemplate::query()->orderBy('id')->first();
        $inReview?->update(['status' => ProcessTemplate::IN_REVIEW]);

        $templates = ProcessTemplate::published()->get();
        $steps = $templates->sum(fn (ProcessTemplate $template): int => count($template->steps));
        $areas = $templates->pluck('function')->unique()->count();
        $text = $this->text();

        $this->assertMatchesRegularExpression('/\b'.$templates->count().'\s*processes in '.$areas.' areas/', $text);
        $this->assertMatchesRegularExpression('/\b'.preg_quote(number_format($steps), '/').'\s*Steps, each with a person and a timing/', $text);
        $this->assertMatchesRegularExpression('/\b'.$areas.'\s*Business areas/', $text);
        $this->assertNotNull($inReview);
        $this->assertStringNotContainsString('<li>'.$inReview->title.'</li>', $this->html(), 'a template still in review is not listed');
        $this->assertStringContainsString('href="'.route('process-library').'"', $this->html());
    }

    public function test_where_your_business_is_lists_the_real_processes_at_each_level(): void
    {
        $this->publishLibrary();
        $html = $this->html();

        $library = HomeLibrary::get();
        $this->assertSame([1, 2, 3, 4, 5, 6], array_keys($library['levels']));
        foreach ($library['levels'] as $level => $titles) {
            $this->assertStringContainsString('data-level="'.$level.'"', $html);
            foreach (array_slice($titles, 0, 3) as $title) {
                $this->assertStringContainsString($title, $html);
            }
        }
        // Without the script every level is shown in turn, so nothing depends on it.
        $this->assertStringContainsString('Business foundations', $html);
        $this->assertStringContainsString('Expansion and long-term growth', $html);
    }

    public function test_the_rules_the_processes_name_are_counted_not_written(): void
    {
        $this->publishLibrary();

        $laws = HomeLibrary::get()['laws'];
        $sars = ProcessTemplate::published()->get()->filter(fn (ProcessTemplate $template): bool => str_contains(json_encode($template->toArray()) ?: '', 'SARS'))->count();

        $this->assertSame($sars, $laws['SARS']);
        $this->assertGreaterThan(0, $sars);
        $this->assertMatchesRegularExpression('#<span>SARS</span>.*?<span class="ho-bars__n">'.$sars.'</span>#s', $this->html());
    }

    public function test_one_process_is_opened_with_its_real_steps_and_the_rest_behind_an_account(): void
    {
        $this->publishLibrary();
        $process = ProcessTemplate::published()->where('slug', 'invoicing-and-following-up')->sole();
        $text = $this->text();

        $this->assertStringContainsString($process->title, $text);
        foreach ($process->steps as $step) {
            $this->assertStringContainsString($step['title'], $text);
        }
        $this->assertStringContainsString('The full instructions for each step, the documents to keep and the measures open with an InfoDot account.', $text);
        // The instructions themselves stay inside a business (owner, 2026-12-11).
        $this->assertStringNotContainsString($process->steps[0]['instructions'], $text);
    }

    /** Owner, 2026-12-13: every search box on the homepage is the same box; 2026-12-15: it is the top bar's pill, on every page. */
    public function test_every_search_box_on_the_homepage_is_the_same_search_box(): void
    {
        $this->publishLibrary();
        $html = $this->get('/')->assertOk()->getContent();

        preg_match_all('/<input[^>]*type="search"[^>]*>/', $html, $inputs);
        $this->assertGreaterThanOrEqual(3, count($inputs[0]), 'the hero finder, the library finder and the question search');
        foreach ($inputs[0] as $input) {
            $this->assertStringContainsString('class="dsr-input"', $input);
        }
        $this->assertSame(count($inputs[0]), substr_count($html, 'class="dsr-go"'), 'each box has the round arrow button');
        $inTopBar = substr_count($html, 'id="ix-search-input"');
        $this->assertSame(count($inputs[0]) - $inTopBar, substr_count($html, ' dsr--page"'), 'every box but the top bar sits in the page');
        $this->assertStringNotContainsString('lp-search', $html);
    }

    public function test_the_number_of_processes_is_said_twice_at_most(): void
    {
        $this->publishLibrary();
        $count = ProcessTemplate::published()->count();
        $html = $this->html();
        $text = $this->text();

        // Owner, 2026-12-12: the count was on almost every part of the page. It stays in the hero's library and on the library itself.
        $this->assertSame(1, preg_match_all('/\b'.$count.'\s*processes in \d+ areas/', $text), 'once in the hero');
        $this->assertSame(1, preg_match_all('#class="ho-stencil[^"]*"[^>]*>'.$count.'<#', $html), 'once on the library');
        $this->assertSame(0, preg_match_all('/<dt>'.$count.'<\/dt>/', $html), 'not again in the library figures');
        // A platform named by every process may still say so ("Named in N processes"): that is a different fact.
        $this->assertDoesNotMatchRegularExpression('/(?<!Named in )\b'.$count.'\s+(step-by-step |business )?processes\b(?! in \d+ areas)/i', $text);
        $this->assertStringNotContainsString('Business processes, all published', $text);
        $this->assertDoesNotMatchRegularExpression('/of the '.$count.' processes/', $text);
        $this->assertDoesNotMatchRegularExpression('/Browse the '.$count.' processes/', $text);
    }

    public function test_without_a_library_the_parts_that_need_one_are_left_out(): void
    {
        $text = $this->text();

        $this->assertStringNotContainsString('Open one and it reads like a plan.', $text);
        $this->assertStringNotContainsString('Written for the rules you actually deal with.', $text);
        $this->assertStringNotContainsString('processes in', $text);
        $this->assertStringContainsString('Your business gets an office.', $text);
    }

    public function test_platforms_are_shown_by_the_job_they_do_and_only_while_live(): void
    {
        $this->publishLibrary();
        $text = $this->text();

        foreach (['Dot.Tasks', 'Dot.Files', 'Dot.Finance'] as $platform) {
            $this->assertStringContainsString($platform, $text);
        }
        $this->assertMatchesRegularExpression('/Named in \d+ processes/', $text);

        config(['ecosystem.platforms.tasks.active' => false]);
        $this->assertStringNotContainsString('Everyone thought someone else was doing it.', $this->text());
    }

    public function test_the_office_examples_are_marked_as_examples(): void
    {
        $this->publishLibrary();
        $html = $this->html();

        $this->assertSame(2, substr_count($html, 'Example office'));
        $this->assertStringContainsString('No streaks and no points for opening the page.', $html);
    }

    public function test_the_close_says_why_with_the_owners_buttons(): void
    {
        $html = $this->html();

        $this->assertStringContainsString('You started a business to build something.', $html);
        $this->assertStringContainsString('href="'.route('register', ['from' => 'close']).'"', $html);
        $this->assertStringContainsString('>Join InfoDot</a>', $html);
        foreach (['Do I need a registered company?', 'Who sees what I ask?', 'What if I only want answers?'] as $doubt) {
            $this->assertStringContainsString($doubt, $html);
        }
        $this->assertStringContainsString('Anyone can', $html);
        $this->assertStringContainsString('With an InfoDot account', $html);
    }

    public function test_the_page_makes_no_promises_names_no_competitor_and_invents_no_proof(): void
    {
        $this->publishLibrary();
        $text = strip_tags($this->html());

        foreach (['guarantee', 'our customers', 'trusted by', 'testimonial', 'Zoho', 'Odoo', 'Sage', 'Yoco', 'Process Street', '—', '–'] as $banned) {
            $this->assertStringNotContainsStringIgnoringCase($banned, $text);
        }
        foreach (['/\\bfree\\b/i', '/paid plans/i', '/costs nothing/i', '/No card/i', '/\\bteam\\b/i'] as $pattern) {
            $this->assertDoesNotMatchRegularExpression($pattern, html_entity_decode($text, ENT_QUOTES | ENT_HTML5), $pattern);
        }
    }

    public function test_every_link_on_the_page_is_a_real_page(): void
    {
        $html = $this->html();

        foreach ([route('process-library'), route('businesses.index'), route('business-tools'), route('solution_search_results'), route('policy'), route('terms'), route('about'), route('faqs')] as $url) {
            $this->assertStringContainsString('href="'.$url.'"', $html);
            $this->get($url)->assertOk();
        }
    }

    public function test_the_business_network_shows_real_businesses_but_never_infodots_own(): void
    {
        $owner = User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        $team = Team::factory()->create(['user_id' => $owner->id, 'name' => 'InfoDot', 'personal_team' => false]);
        $team->profile()->create(['visibility' => TeamProfile::PUBLIC, 'description' => 'Business answers and processes.', 'location' => 'Pretoria']);

        $this->assertStringNotContainsString('href="'.route('business.show', $team).'"', $this->html());
    }

    public function test_a_signed_in_person_is_greeted_instead_of_asked(): void
    {
        $user = User::factory()->create(['name' => 'Thandi Mokoena']);

        $html = html_entity_decode((string) $this->actingAs($user)->get('/')->assertOk()->getContent(), ENT_QUOTES | ENT_HTML5);

        $this->assertStringContainsString('Welcome back, Thandi.', $html);
        $this->assertStringNotContainsString('Your business gets an office.', $html);
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringNotContainsString('data-hs-bar', $html);
    }

    public function test_homepage_events_are_counted_by_day_with_nothing_about_the_visitor(): void
    {
        $agent = ['User-Agent' => 'Mozilla/5.0 (Macintosh) Safari/605.1.15'];

        $this->post(route('home.track', 'hero_cta_q1'), [], $agent)->assertNoContent();
        $this->post(route('home.track', 'hero_cta_q1'), [], $agent)->assertNoContent();
        $this->post(route('home.track', 'reach_library'), [], $agent)->assertNoContent();

        $this->assertSame(2, (int) DB::table('homepage_events')->where('event', 'hero_cta_q1')->value('count'));
        $this->assertSame(['id', 'day', 'event', 'count'], array_keys((array) DB::table('homepage_events')->first()));

        $totals = collect(HomepageEventController::totals())->pluck('count', 'event');
        $this->assertSame(2, $totals['hero_cta_q1']);
        $this->assertSame(1, $totals['reach_library']);
        $this->assertSame(0, $totals['close_cta']);
    }

    public function test_the_growth_centre_shows_the_homepage_counts_in_plain_words(): void
    {
        $this->post(route('home.track', 'reach_platforms'), [], ['User-Agent' => 'Mozilla/5.0 (Macintosh) Safari/605.1.15'])->assertNoContent();
        $admin = User::factory()->create(['is_platform_admin' => true, 'two_factor_secret' => encrypt('test-secret'), 'two_factor_confirmed_at' => now(), 'email_verified_at' => now()]);

        $this->actingAs($admin)->get('/admin/growth/funnel')->assertOk()
            ->assertSee('Homepage activity')
            ->assertSee('Read as far as: platforms')
            ->assertSee('Closing button pressed');
    }

    public function test_crawlers_and_unknown_events_are_not_counted(): void
    {
        $this->post(route('home.track', 'reach_library'), [], ['User-Agent' => 'Googlebot/2.1'])->assertNoContent();
        $this->assertSame(0, DB::table('homepage_events')->count());

        $this->post('/home/track/anything_else')->assertNotFound();
        // The sections the page no longer has are not counted either.
        $this->post('/home/track/reach_day')->assertNotFound();
    }

    public function test_every_marked_button_and_section_reports_an_event_the_server_accepts(): void
    {
        $this->publishLibrary();
        $html = $this->html();

        preg_match_all('/data-hp-event="([a-z_]+)"/', $html, $buttons);
        preg_match_all('/data-hp-reach="([a-z]+)"/', $html, $sections);

        $this->assertSame(['hero_cta', 'hero_explore', 'close_cta', 'close_explore'], $buttons[1]);
        $this->assertSame(HomepageEventController::SECTIONS, $sections[1]);
    }
}
