<?php

namespace Tests\Feature;

use App\Http\Controllers\HomepageEventController;
use App\Models\PlatformFeature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * R-80 (owner brief 2026-12-05): the homepage opens on a question, sells the dream, then answers it with InfoDot and the live Dot
 * platforms. The owner's wording is fixed here, with the guards the page has always had: no promises, no invented proof.
 */
class HomepageStoryTest extends TestCase
{
    use RefreshDatabase;

    private function html(): string
    {
        return html_entity_decode((string) $this->get('/')->assertOk()->getContent(), ENT_QUOTES | ENT_HTML5);
    }

    public function test_the_hero_opens_on_a_question_and_carries_five_of_them(): void
    {
        $html = $this->html();

        $this->assertSame(1, substr_count($html, '<h1'), 'one main heading');
        $this->assertMatchesRegularExpression('#<h1[^>]*>How\'s business going\? <span[^>]*>Really\.</span></h1>#', $html);
        // Owner, 2026-12-06: nine frustrations sit between the opening question and the four about what it is all for.
        $this->assertSame(14, substr_count($html, 'data-hq-slide '));
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);
        foreach (['Rent is due Friday. Why has the client who owes you gone quiet?', 'Three days, no customers. How long can you keep the doors open?', 'You shook hands and did the job. Now they say they never agreed?', 'Your supplier let you down. Now your customer thinks it was you?', 'They paid the deposit two weeks ago. Where is their order?', "Doors open at 8. It's 7:40 and you're the only one here?", 'You paid for a poster. The event is tomorrow. Where is it?', '2am, wide awake, doing the sums again. Who do you talk to?', 'When did you last take a day off without the phone ringing?'] as $frustration) {
            $this->assertGreaterThanOrEqual(2, substr_count($text, $frustration), 'asked in the hero and answered in the story: '.$frustration);
        }
        $this->assertLessThan(strpos($text, 'Who are you building this for?'), strpos($text, 'Rent is due Friday. Why has the client who owes you gone quiet?'));
        foreach (['Who are you building this for?', 'Remember the day you decided to start?', 'Who gets the first call when it goes well?', 'What will your name be on in five years?'] as $question) {
            $this->assertStringContainsString($question, $html);
        }
        $this->assertStringContainsString('InfoDot connects you to the knowledge, tools and business opportunities that help you start, manage and grow your business.', $html);
        $this->assertStringContainsString("Let's move your business forward", $html);
        $this->assertStringContainsString('Explore what InfoDot can do', $html);
    }

    public function test_the_earning_programmes_are_asked_about_and_answered_only_while_they_are_open(): void
    {
        $questions = ['The salary runs out before the month does. What could you start?', 'Everyone calls you for advice. When will you teach it to a room?', "You've said 'one day' for years. When is day one?"];

        // A test starts with every Earn part closed: the homepage says nothing about them.
        $closed = html_entity_decode(strip_tags($this->html()), ENT_QUOTES | ENT_HTML5);
        foreach ($questions as $question) {
            $this->assertStringNotContainsString($question, $closed);
        }
        $this->assertStringNotContainsString('If you need a way to earn', $closed);

        // Owner, 2026-12-06: the earning programmes are answers too, for the visitor who has no business yet.
        PlatformFeature::query()->where('platform_key', 'infodot')->whereIn('key', ['idea_finder', 'sell_what_you_know', 'first_income_challenge'])->update(['state' => PlatformFeature::AVAILABLE]);
        $html = $this->html();
        $open = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);

        $this->assertSame(17, substr_count($html, 'data-hq-slide '));
        foreach ($questions as $question) {
            $this->assertGreaterThanOrEqual(2, substr_count($open, $question), 'asked in the hero and answered in the story: '.$question);
        }
        $this->assertLessThan(strpos($open, 'Who are you building this for?'), strpos($open, $questions[0]));
        $this->assertStringContainsString('href="'.route('earn.sell').'"', $html);
        // Said only while true: charging is not open, and no business has shared how it started.
        $this->assertStringNotContainsString('When did anyone pay for it?', $open);
        $this->assertStringContainsString('Charging for a seminar is not open yet.', $open);
        $this->assertStringNotContainsString('read how verified businesses started', $open);
        config(['seminars.paid.enabled' => true]);
        $paid = html_entity_decode(strip_tags($this->html()), ENT_QUOTES | ENT_HTML5);
        $this->assertGreaterThanOrEqual(2, substr_count($paid, 'Everyone calls you for advice. When did anyone pay for it?'));
        $this->assertStringNotContainsString('not open yet', $paid);
        // The Earn page's own caution travels with them.
        $this->assertStringContainsString('nothing here promises income', $open);
        $this->post(route('home.track', 'hero_cta_q17'), [], ['User-Agent' => 'Mozilla/5.0 (Macintosh) Safari/605.1.15'])->assertNoContent();
    }

    public function test_the_story_sells_the_dream_then_answers_each_line_of_it(): void
    {
        $text = preg_replace('/\s+/', ' ', strip_tags($this->html()));

        $order = [
            "Picture what it's all for.",
            'Most days look more like this.',
            "What if you didn't have to work it all out alone?",
            'A better and connected way to build business.',
            'Try it before you join.',
            "Here's how InfoDot and the Dot platforms get you there.",
            'One connected ecosystem. Different tools for the different things your business needs.',
            'Is this for a business like mine?',
            'What happens when I join?',
            'Can I trust it?',
            "That business you've been dreaming about? Let's give it somewhere to grow.",
        ];
        $at = -1;
        foreach ($order as $line) {
            $found = strpos($text, $line);
            $this->assertNotFalse($found, $line);
            $this->assertGreaterThan($at, $found, 'out of order: '.$line);
            $at = $found;
        }

        // Owner's choice 2026-12-06 (Idea A): each dream line is said once, then answered under a shorter form of itself.
        foreach ([
            'Your mother telling people what you do.' => 'People telling others what you do',
            'School fees paid without checking the balance twice.' => 'School fees paid without checking twice',
            'Paying someone their first salary.' => 'Paying someone their first salary',
            'Your name on something that outlasts this month.' => 'Something that outlasts this month',
        ] as $dream => $want) {
            $this->assertStringContainsString($dream, $text);
            $this->assertGreaterThan(strpos($text, $dream), strrpos($text, $want), 'the dream line is answered: '.$want);
        }
    }

    public function test_the_close_returns_to_the_question_with_the_owners_buttons(): void
    {
        $html = $this->html();

        $this->assertStringContainsString('They believed in it before it made sense.', $html);
        $this->assertStringContainsString('href="'.route('register', ['from' => 'close']).'"', $html);
        $this->assertStringContainsString('Start building with InfoDot', $html);
        $this->assertStringContainsString('Explore the Dot.Ecosystem', $html);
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

        foreach ([route('businesses.index'), route('business-tools'), route('solution_search_results'), route('policy'), route('terms'), route('about'), route('faqs')] as $url) {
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
    }

    public function test_homepage_events_are_counted_by_day_with_nothing_about_the_visitor(): void
    {
        $agent = ['User-Agent' => 'Mozilla/5.0 (Macintosh) Safari/605.1.15'];

        $this->post(route('home.track', 'hero_cta_q2'), [], $agent)->assertNoContent();
        $this->post(route('home.track', 'hero_cta_q2'), [], $agent)->assertNoContent();
        $this->post(route('home.track', 'reach_solve'), [], $agent)->assertNoContent();

        $this->assertSame(2, (int) DB::table('homepage_events')->where('event', 'hero_cta_q2')->value('count'));
        $this->assertSame(['id', 'day', 'event', 'count'], array_keys((array) DB::table('homepage_events')->first()));

        $totals = collect(HomepageEventController::totals())->pluck('count', 'event');
        $this->assertSame(2, $totals['hero_cta_q2']);
        $this->assertSame(1, $totals['reach_solve']);
        $this->assertSame(0, $totals['close_cta']);
    }

    public function test_the_growth_centre_shows_the_homepage_counts_in_plain_words(): void
    {
        $this->post(route('home.track', 'hero_cta_q3'), [], ['User-Agent' => 'Mozilla/5.0 (Macintosh) Safari/605.1.15'])->assertNoContent();
        $admin = User::factory()->create(['is_platform_admin' => true, 'two_factor_secret' => encrypt('test-secret'), 'two_factor_confirmed_at' => now(), 'email_verified_at' => now()]);

        $this->actingAs($admin)->get('/admin/growth/funnel')->assertOk()
            ->assertSee('Homepage activity')
            ->assertSee('Hero button pressed under question 3')
            ->assertSee('Read as far as: dream')
            ->assertSee('Closing button pressed');
    }

    public function test_crawlers_and_unknown_events_are_not_counted(): void
    {
        $this->post(route('home.track', 'reach_dream'), [], ['User-Agent' => 'Googlebot/2.1'])->assertNoContent();
        $this->assertSame(0, DB::table('homepage_events')->count());

        $this->post('/home/track/anything_else')->assertNotFound();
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

        // The join extras (owner 2026-12-06): things to try without an account, the plain facts about joining, and answers to three doubts.
        $this->assertStringContainsString('Try it before you join.', $html);
        $this->assertStringContainsString('href="'.route('businesses.index').'"', $html);
        $this->assertStringContainsString('Free. No card. Start with one question.', $html);
        foreach (['Do I need a registered company?', 'Who sees what I ask?', 'What if I only want answers?'] as $doubt) {
            $this->assertStringContainsString($doubt, $html);
        }
        $this->assertStringContainsString('data-hs-bar', $html);
        // Nothing here is written for the founder until he has written it himself.
        $this->assertStringNotContainsString('Why I built InfoDot', $html);

        $member = (string) $this->actingAs(User::factory()->create(['email_verified_at' => now()]))->get('/')->getContent();
        $this->assertStringNotContainsString('data-hs-bar', $member);
        $this->assertStringNotContainsString('Free. No card.', $member);
    }

    public function test_the_story_carries_two_photographs_no_other_page_uses(): void
    {
        $source = (string) file_get_contents(resource_path('views/welcome.blade.php'));

        // Owner, 2026-12-06: more photographs that match the story. Each is licensed, credited on the About page and offered as WebP first.
        foreach (['kalkbay-sign-800', 'houtbay-street-800'] as $name) {
            $this->assertStringContainsString("resources/img/pages/{$name}.webp", $source);
            $this->assertStringContainsString("resources/img/pages/{$name}.jpg", $source);
            $this->assertFileExists(resource_path("img/pages/{$name}.webp"));
        }
        $this->assertMatchesRegularExpression('#kalkbay-sign-800\.jpg[^>]+alt="[^"]{10,}"#', $source);
        $this->assertMatchesRegularExpression('#houtbay-street-800\.jpg[^>]+alt="[^"]{10,}"#', $source);
    }
}
