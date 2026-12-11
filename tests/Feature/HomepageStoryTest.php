<?php

namespace Tests\Feature;

use App\Http\Controllers\HomepageEventController;
use App\Models\PlatformFeature;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\TeamProfile;
use App\Models\User;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The value-proposition homepage (owner, 2026-12-11): what InfoDot is comes first, then how it works in four points from the owner's
 * About us, each shown with real things from the site. The owner's wording is fixed here, with the guards the page has always had:
 * no promises, no invented proof.
 */
class HomepageStoryTest extends TestCase
{
    use RefreshDatabase;

    private function html(): string
    {
        return html_entity_decode((string) $this->get('/')->assertOk()->getContent(), ENT_QUOTES | ENT_HTML5);
    }

    private function text(): string
    {
        return (string) preg_replace('/\s+/', ' ', strip_tags($this->html()));
    }

    public function test_the_hero_says_what_infodot_is_and_asks_the_owners_questions_beside_it(): void
    {
        $html = $this->html();

        $this->assertSame(1, substr_count($html, '<h1'), 'one main heading');
        $this->assertMatchesRegularExpression('#<h1[^>]*>InfoDot helps businesses start, run and grow\.</h1>#', $html);
        $this->assertStringContainsString("The questions the books don't answer", $html);
        // Owner, 2026-12-11: six questions; the one about earning is asked only while the idea finder is open (it is closed in a test).
        $this->assertSame(5, substr_count($html, 'data-hq-slide '));
        foreach (["How's business going? Really.", 'Rent is due Friday. Why has the client who owes you gone quiet?', 'Three days, no customers. How long can you keep the doors open?',
            'You shook hands and did the job. Now they say they never agreed?', '2am, wide awake, doing the sums again. Who do you talk to?'] as $question) {
            $this->assertStringContainsString($question, preg_replace('/\s+/', ' ', strip_tags($html)));
        }
        foreach (['Who are you building this for?', 'They paid the deposit two weeks ago. Where is their order?', 'What will your name be on in five years?'] as $gone) {
            $this->assertStringNotContainsString($gone, $html);
        }
        $this->assertStringContainsString('Set up your business', $html);
        $this->assertStringContainsString('href="#how"', $html);
        $this->assertStringContainsString('Free for now. Paid plans are on the way, so set your business up while it costs nothing.', $html);
    }

    public function test_the_earning_question_is_asked_only_while_the_idea_finder_is_open(): void
    {
        $question = 'The salary runs out before the month does. What could you start?';
        $this->assertStringNotContainsString($question, $this->html());

        PlatformFeature::query()->where('platform_key', 'infodot')->where('key', 'idea_finder')->update(['state' => PlatformFeature::AVAILABLE]);
        $html = $this->html();

        $this->assertSame(6, substr_count($html, 'data-hq-slide '));
        $this->assertStringContainsString($question, $html);
        $this->post(route('home.track', 'hero_cta_q6'), [], ['User-Agent' => 'Mozilla/5.0 (Macintosh) Safari/605.1.15'])->assertNoContent();
        $this->post(route('home.track', 'hero_cta_q7'), [], ['User-Agent' => 'Mozilla/5.0 (Macintosh) Safari/605.1.15'])->assertNotFound();
    }

    public function test_the_page_runs_in_the_owners_order(): void
    {
        $text = $this->text();

        $order = [
            'InfoDot helps businesses start, run and grow.',
            // Owner, 2026-12-12: the four things InfoDot gives a business are named on the first screen, in the order of the points below.
            'Ask', 'Follow a process', 'Do the work', 'Get found',
            'Most days look more like this.',
            'How InfoDot works',
            "Every business owner has questions the books don't answer.",
            'When you know what to do, InfoDot helps you do it.',
            'The work happens where it belongs.',
            'Your business can have a profile in the InfoDot Business Network.',
            'Is this for a business like mine?',
            'Try it before you join.',
            'What happens when I join?',
            "One million businesses is where we're headed.",
            'Can I trust it?',
            "There's a place for your business here.",
        ];
        $at = -1;
        foreach ($order as $line) {
            $found = strpos($text, $line);
            $this->assertNotFalse($found, $line);
            $this->assertGreaterThan($at, $found, 'out of order: '.$line);
            $at = $found;
        }

        // The sections the four points replaced are gone, so the page explains InfoDot once.
        foreach (["Picture what it's all for.", "What if you didn't have to work it all out alone?", "Here's how InfoDot and the Dot platforms get you there.",
            'One connected ecosystem. Different tools for the different things your business needs.', 'one account', 'One account'] as $gone) {
            $this->assertStringNotContainsString($gone, $text, $gone);
        }
        $this->assertStringContainsString("The kids are asleep. You're still doing the books at the kitchen table.", $text);
        $this->assertStringContainsString('The steps in your process connect to the Dot ecosystem platforms.', $text);
    }

    public function test_each_point_shows_real_things_from_the_site(): void
    {
        $owner = User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        foreach ((array) glob(database_path('processes/templates_batch1_*.php')) as $path) {
            TemplateDrafts::load((string) $path);
        }
        ProcessTemplate::query()->whereIn('slug', ['registering-the-business', 'hiring-and-onboarding-an-employee', 'invoicing-and-following-up'])->update(['status' => ProcessTemplate::PUBLISHED]);
        $inReview = ProcessTemplate::query()->where('status', ProcessTemplate::IN_REVIEW)->value('title');
        $team = Team::factory()->create(['user_id' => $owner->id, 'name' => 'InfoDot', 'personal_team' => false]);
        $team->profile()->create(['visibility' => TeamProfile::PUBLIC, 'description' => 'Business answers and processes.', 'location' => 'Pretoria']);

        $html = $this->html();
        $text = (string) preg_replace('/\s+/', ' ', strip_tags($html));

        $this->assertStringContainsString('Choose from 3 ready-to-use business process templates', $text, 'the count is the published templates, read from the database');
        // In the owner's order: start a business, take someone on, get paid.
        $this->assertMatchesRegularExpression('/Registering the business.*Hiring and onboarding an employee.*Invoicing and following up on payment/s', $text);
        $this->assertNotNull($inReview);
        $this->assertStringNotContainsString((string) $inReview, $text, 'a template still in review is not shown');
        $this->assertStringContainsString('href="'.route('process-library').'"', $html);
        // The platforms a step can go to are named only while they are live.
        foreach (['Dot.Tasks', 'Dot.HR', 'Dot.Finance', 'Dot.Forms'] as $platform) {
            $this->assertStringContainsString($platform, $text);
        }
        // InfoDot's own listing stands for "a profile"; no other business is put on the homepage.
        $this->assertStringContainsString('href="'.route('business.show', $team).'"', $html);
        $this->assertStringContainsString('Pretoria', $text);
    }

    public function test_a_point_without_anything_real_to_show_shows_no_example(): void
    {
        $text = $this->text();

        $this->assertStringNotContainsString('From the template library', $text);
        $this->assertStringNotContainsString('A profile on the Business Network', $text);
        $this->assertStringContainsString('Choose from ready-to-use business process templates', $text);
    }

    public function test_the_close_says_where_the_business_belongs_with_the_owners_buttons(): void
    {
        $html = $this->html();

        $this->assertStringContainsString("There's a place for your business here.", $html);
        $this->assertStringContainsString('Bring your questions, set up your first process, and run your business with clearer steps.', $html);
        $this->assertStringContainsString('href="'.route('register', ['from' => 'close']).'"', $html);
        $this->assertStringContainsString('>Join InfoDot</a>', $html);
        foreach (['Start building with InfoDot', 'Explore the Dot.Ecosystem', "Let's move your business forward", 'They believed in it before it made sense.'] as $old) {
            $this->assertStringNotContainsString($old, $html, $old);
        }
    }

    public function test_the_page_makes_no_promises_and_invents_no_proof(): void
    {
        $text = strip_tags($this->html());

        foreach (['guarantee', 'our customers', 'trusted by', 'testimonial', '—', '–'] as $banned) {
            $this->assertStringNotContainsStringIgnoringCase($banned, $text);
        }
    }

    public function test_every_link_in_the_story_is_a_real_page(): void
    {
        $html = $this->html();

        foreach ([route('process-library'), route('businesses.index'), route('business-tools'), route('solution_search_results'), route('policy'), route('terms'), route('about'), route('faqs')] as $url) {
            $this->assertStringContainsString('href="'.$url.'"', $html);
            $this->get($url)->assertOk();
        }
    }

    public function test_a_signed_in_person_is_greeted_instead_of_asked(): void
    {
        $user = User::factory()->create(['name' => 'Thandi Mokoena']);

        $html = html_entity_decode((string) $this->actingAs($user)->get('/')->assertOk()->getContent(), ENT_QUOTES | ENT_HTML5);

        $this->assertStringContainsString('Welcome back, Thandi.', $html);
        $this->assertStringNotContainsString('data-hq-slide', $html);
        $this->assertSame(1, substr_count($html, '<h1'));
    }

    public function test_homepage_events_are_counted_by_day_with_nothing_about_the_visitor(): void
    {
        $agent = ['User-Agent' => 'Mozilla/5.0 (Macintosh) Safari/605.1.15'];

        $this->post(route('home.track', 'hero_cta_q2'), [], $agent)->assertNoContent();
        $this->post(route('home.track', 'hero_cta_q2'), [], $agent)->assertNoContent();
        $this->post(route('home.track', 'reach_how'), [], $agent)->assertNoContent();

        $this->assertSame(2, (int) DB::table('homepage_events')->where('event', 'hero_cta_q2')->value('count'));
        $this->assertSame(['id', 'day', 'event', 'count'], array_keys((array) DB::table('homepage_events')->first()));

        $totals = collect(HomepageEventController::totals())->pluck('count', 'event');
        $this->assertSame(2, $totals['hero_cta_q2']);
        $this->assertSame(1, $totals['reach_how']);
        $this->assertSame(0, $totals['close_cta']);
    }

    public function test_the_growth_centre_shows_the_homepage_counts_in_plain_words(): void
    {
        $this->post(route('home.track', 'hero_cta_q3'), [], ['User-Agent' => 'Mozilla/5.0 (Macintosh) Safari/605.1.15'])->assertNoContent();
        $admin = User::factory()->create(['is_platform_admin' => true, 'two_factor_secret' => encrypt('test-secret'), 'two_factor_confirmed_at' => now(), 'email_verified_at' => now()]);

        $this->actingAs($admin)->get('/admin/growth/funnel')->assertOk()
            ->assertSee('Homepage activity')
            ->assertSee('Hero button pressed under question 3')
            ->assertSee('Read as far as: how')
            ->assertSee('Closing button pressed');
    }

    public function test_crawlers_and_unknown_events_are_not_counted(): void
    {
        $this->post(route('home.track', 'reach_how'), [], ['User-Agent' => 'Googlebot/2.1'])->assertNoContent();
        $this->assertSame(0, DB::table('homepage_events')->count());

        $this->post('/home/track/anything_else')->assertNotFound();
        // The sections the page no longer has are not counted either.
        $this->post('/home/track/reach_dream')->assertNotFound();
    }

    public function test_every_marked_button_and_section_reports_an_event_the_server_accepts(): void
    {
        $html = $this->html();

        preg_match_all('/data-hp-event="([a-z_]+)"/', $html, $buttons);
        preg_match_all('/data-hp-reach="([a-z]+)"/', $html, $sections);

        $this->assertSame(['hero_cta', 'hero_explore', 'close_cta', 'close_explore'], $buttons[1]);
        $this->assertSame(HomepageEventController::SECTIONS, $sections[1]);
    }

    public function test_a_visitor_is_told_what_joining_costs_and_can_try_things_first(): void
    {
        $html = $this->html();

        $this->assertStringContainsString('Try it before you join.', $html);
        $this->assertStringContainsString('Browse the Business Network', $html);
        // Owner, 2026-12-11: free for now, with paid plans on the way. Nothing promises it stays free, and nothing says "no card".
        $this->assertStringContainsString('Will it cost me anything?', $html);
        $this->assertStringContainsString('Everything is free for now, and paid plans are on the way.', $html);
        foreach (['No card', 'Creating an account is free', "It's free."] as $old) {
            $this->assertStringNotContainsString($old, $html, $old);
        }
        foreach (['Do I need a registered company?', 'Who sees what I ask?', 'What if I only want answers?'] as $doubt) {
            $this->assertStringContainsString($doubt, $html);
        }
        $this->assertStringContainsString('data-hs-bar', $html);
        $this->assertStringContainsString('Free for now</span>', $html);
        // Nothing here is written for the founder until he has written it himself.
        $this->assertStringNotContainsString('Why I built InfoDot', $html);

        $member = (string) $this->actingAs(User::factory()->create(['email_verified_at' => now()]))->get('/')->getContent();
        $this->assertStringNotContainsString('data-hs-bar', $member);
        $this->assertStringNotContainsString('Free for now', $member);
        $this->assertStringNotContainsString('Will it cost me anything?', $member);
    }

    public function test_the_story_carries_a_photograph_no_other_page_uses(): void
    {
        $source = (string) file_get_contents(resource_path('views/welcome.blade.php'));

        $this->assertStringContainsString('resources/img/pages/houtbay-street-800.webp', $source);
        $this->assertStringContainsString('resources/img/pages/houtbay-street-800.jpg', $source);
        $this->assertFileExists(resource_path('img/pages/houtbay-street-800.webp'));
        $this->assertMatchesRegularExpression('#houtbay-street-800\.jpg[^>]+alt="[^"]{10,}"#', $source);
    }
}
