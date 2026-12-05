<?php

namespace Tests\Feature;

use App\Mail\Support\EnquiryConfirmation;
use App\Mail\Support\EnquiryReceived;
use App\Models\SupportEnquiry;
use App\Support\BusinessTools;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The pages a visitor can open: what InfoDot is today, said plainly, and a contact form that never accepts a message it cannot deliver. */
class PublicPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_landing_page_says_what_infodot_is_and_what_it_does_today(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        // R-80: the hero opens on a question; the owner's proposition is the turn of the story.
        $this->assertStringContainsString('A better and connected way to build business.', $html);
        $this->assertStringContainsString('role="search"', $html);
        $this->assertStringContainsString('name="search"', $html);
        $this->assertStringContainsString('has-motion', $html);
        // R-49: the timer that shows the page lives in the layout, so a slow or failed motion script cannot leave it blank.
        $this->assertStringContainsString('__motionFailsafe', $html);
        $this->assertStringContainsString("classList.add('motion-failsafe')", $html);
        $this->assertStringContainsString('prefers-reduced-motion', $html);
        // R-80 (owner brief 2026-12-05): the story sells the dream, names the day, turns, then answers. HomepageStoryTest holds the order.
        foreach ([
            "How's business going?", 'Picture the business you had in mind.', 'Most days look more like this.',
            "What if you didn't have to work it all out alone?", "Here's how InfoDot and the Dot platforms get you there.",
            'One connected ecosystem. Different tools for the different things your business needs.', 'Is this for a business like mine?',
            'What happens when I join?', 'Can I trust it?', "That business you've been dreaming about? Let's give it somewhere to grow.",
            "Let's move your business forward", 'Start building with InfoDot', 'Explore the Dot.Ecosystem', 'Creating an account is free.',
            'Our aim is to help one million businesses every year reach the goals they set for themselves.'] as $words) {
            $this->assertStringContainsString($words, preg_replace('/\s+/', ' ', strip_tags(str_replace('&#039;', "'", $html))), $words);
        }
        foreach (['>Discover</span>', '>Manage</span>', '>Grow</span>', 'Discover, Manage and Grow'] as $old) {
            $this->assertStringNotContainsString($old, $html, $old);
        }
        // The old frame and the sections it replaced are gone, so the page does not say the same thing twice.
        foreach (['Most small businesses run on memory and chat.', "You don't have to figure it all out yourself.", 'Getting started with InfoDot is simple.', 'Your business journey starts here.', 'Learn what works',
            // R-73: the R-67 reality heading is replaced, and the ambition section is not said twice.
            "most businesses don't really know what they're doing", 'InfoDot is here to change that.', "Wherever you are, there's a next step.", 'See how it works',
            // The owner's tagline replaced the dream question and the line that followed it.
            'InfoDot brings business knowledge, tools and other businesses together in one free account.',
            // R-73 phase 2: the pillar cards, the five-day week and the logo wall are replaced by the support and the journey.
            'Four things every business needs. One place to find them.', 'What a week with InfoDot can look like.', 'Your business. Your tools. One connected ecosystem.',
            // R-73 phase 3: the separate join section and the old close are folded into the final call.
            'Build your business with InfoDot in your corner.', 'Creating an InfoDot account is free.',
            // R-80: the R-73 story and the R-75 add-ons made way for the question-led page.
            'A better, more connected way to build your business.', 'Every business starts with someone who decided to try.', 'Behind every business is a dream. Behind every growing business is the right support.',
            'An ordinary week can look like this.', 'When something comes up, check InfoDot first.', 'Join InfoDot for free'] as $old) {
            $this->assertStringNotContainsString($old, strip_tags(str_replace('&#039;', "'", $html)), $old);
        }
        $this->assertStringContainsString(route('register'), $html);
        $this->assertStringContainsString(route('solution_search_results'), $html);
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringContainsString('<title>InfoDot: free business answers and connected tools</title>', $html);
        $this->assertStringContainsString('<meta name="description"', $html);
    }

    public function test_the_landing_page_keeps_its_search_bar_and_every_anchor_it_links_to(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        // R-80: the question has the hero to itself; the search sits where the story answers "look it up", inside the solution.
        $this->assertMatchesRegularExpression('/class="hq".*class="hq__actions".*class="hs-solve".*role="search"/s', $html);
        // Every in-page link has somewhere to land (a link left pointing at a removed section would go nowhere).
        preg_match_all('/href="#([a-z0-9-]+)"/', $html, $links);
        $this->assertNotEmpty($links[1]);
        foreach (array_unique($links[1]) as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html, "the page links to #{$id} but has no such section");
        }
        $this->assertStringContainsString('href="#ecosystem"', $html, 'the close offers a way to explore the ecosystem');
        $this->assertStringContainsString('href="#support"', $html, 'the hero offers a way to see what InfoDot can do');
        $this->assertSame(1, substr_count($html, '<h1'));
    }

    public function test_every_hero_part_the_opening_hides_is_brought_back_if_the_motion_stalls(): void
    {
        // R-80: landing.js hides the hero's parts to bring them in. If that motion is late or stalls, the stylesheet's failsafe must show
        // every one of them, or the first screen stays empty (it did, in a throttled tab, until this rule).
        $timeline = (string) file_get_contents(resource_path('js/landing.js'));
        $css = (string) file_get_contents(resource_path('css/infodot.css'));

        foreach (['.hq__slide.is-on > *', '.hq__what', '.hq__actions', '.hq__photo.is-on'] as $part) {
            $this->assertStringContainsString($part, $timeline, "the opening no longer animates {$part}");
            $this->assertStringContainsString('.has-motion.motion-failsafe '.$part, $css, "the failsafe does not bring back {$part}");
        }
    }

    public function test_the_journey_shows_only_live_platforms_with_their_problem_value_and_limits(): void
    {
        // R-73 phase 2: Start, Manage, Connect, Grow, from the same verified data as the Business Tools page.
        $html = $this->get('/')->assertOk()->getContent();
        $journey = BusinessTools::journey();

        // R-74: five journeys, Special Platforms last, in the owner's exact order.
        $this->assertSame(['start', 'manage', 'connect', 'grow', 'special'], array_column($journey, 'key'));
        $order = collect($journey)->mapWithKeys(fn (array $s) => [$s['key'] => array_column($s['tools'], 'key')]);
        $this->assertSame([], $order['start'], 'Start begins with InfoDot itself, not another platform');
        $this->assertSame(['finance', 'hr', 'projects', 'files', 'tasks', 'assets', 'docs', 'press', 'sheet'], $order['manage']);
        $this->assertSame(['pulse', 'engage', 'notify'], $order['connect']);
        $this->assertSame(['analytics', 'forms'], $order['grow']);
        $this->assertSame(['mines', 'tutor', 'design', 'auction', 'emall', 'ehail', 'charts'], $order['special']);
        $this->assertSame('Not every opportunity starts with a business idea.', $journey[4]['heading']);
        $this->assertStringContainsString('not a promise of income, work or customers', $html, 'Special Platforms promises no earnings');
        $this->assertNotNull($journey[0]['lead']);
        $this->assertStringContainsString('Where your business starts', $html);
        foreach ($journey as $stage) {
            $this->assertStringContainsString('id="stage-'.$stage['key'].'"', $html);
            foreach ($stage['tools'] as $tool) {
                $this->assertTrue(BusinessTools::shown($tool['key']), $tool['key'].' is shown only when it is live and public');
                $this->assertStringContainsString(e($tool['problem']), $html, $tool['key'].' says the problem it addresses');
                $value = $stage['key'] === 'special' ? $tool['opportunity'] : $tool['outcome'];
                $this->assertStringContainsString(e($value), $html, $tool['key'].' says the value it offers');
                $this->assertStringContainsString(route('business-tools').'#tool-'.$tool['key'], $html, $tool['key'].' links to its own entry');
                if (filled($tool['note'] ?? null)) {
                    $this->assertStringContainsString(e($tool['note']), $html, $tool['key'].' shows its limit before anyone signs up');
                }
            }
        }
        // Retired platforms are never shown, and nothing implies every tool is in every account.
        foreach (['Dot.Billing', 'Dot.Farms', 'Dot.Plug'] as $retired) {
            $this->assertStringNotContainsString($retired, $html, $retired);
        }
        $this->assertStringContainsString('depends on your business and how access is arranged', $html);
        // No platform count is written into the page.
        $this->assertDoesNotMatchRegularExpression('/\b\d+ (Dot )?(platforms|tools)\b/i', strip_tags($html));
    }

    public function test_without_javascript_every_stage_is_on_the_page_and_the_tabs_are_hidden_until_the_script_runs(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/role="tablist"[^>]*data-journey-tabs hidden/', $html, 'the tab row only appears once the script turns the stages into tabs');
        preg_match_all('/<section class="hp-stage[^"]*"[^>]*>/', $html, $panels);
        $this->assertCount(5, $panels[0]);
        foreach ($panels[0] as $panel) {
            $this->assertStringNotContainsString(' hidden', $panel, 'no stage is hidden in the page as sent');
        }
        // Each platform is a native disclosure: it opens from the keyboard without any script.
        $this->assertStringContainsString('<details class="hp-tool">', $html);
    }

    public function test_the_page_keeps_community_answers_accepted_solutions_and_verified_information_apart(): void
    {
        $text = strip_tags($this->get('/')->assertOk()->getContent());

        // R-80: said in one paragraph under "Can I trust it?".
        $this->assertStringContainsString('Every solution shows whether it is a community answer, an accepted solution or one a moderator has checked.', $text);
        $this->assertStringContainsString('Nothing is marked verified unless someone other than the writer checked it.', $text);
    }

    public function test_the_other_public_pages_carry_the_same_message_as_the_landing_page(): void
    {
        $about = strip_tags($this->get('/about')->assertOk()->getContent());
        $features = strip_tags($this->get('/features')->assertOk()->getContent());
        $faqs = strip_tags(str_replace('&#039;', "'", $this->get('/faqs')->assertOk()->getContent()));

        // R-67: Knowledge, Tools, Connections and Progress are the frame everywhere, and nobody is told they need a company or experience to join.
        foreach (['Knowledge.', 'Tools.', 'Connections.', 'Progress.', 'You do not need a company, a plan or any experience to join.', 'None of this is a lack of ambition. It is a lack of access', 'Most businesses are figuring it out as they go.'] as $words) {
            $this->assertStringContainsString($words, $about, $words);
        }
        foreach (['Knowledge: stop figuring it out alone', 'Tools: stop juggling disconnected apps', "Connections: stop missing what you can't see", 'Progress: turn what you learn into what you do', 'Company first, public by choice', 'not every tool comes with every account'] as $words) {
            $this->assertStringContainsString($words, $features, $words);
        }
        foreach (['What can I do with InfoDot?', 'Which business tools can I use?', 'What does it cost to join?', 'Creating an account is free.', 'writes down how it works'] as $words) {
            $this->assertStringContainsString($words, $faqs, $words);
        }
        foreach ([$about, $features] as $page) {
            foreach (['Discover: learn what works', 'Grow: build your future', 'Discover. Find practical answers'] as $old) {
                $this->assertStringNotContainsString($old, $page, $old);
            }
        }
        // The old positioning (a question-and-answer knowledge base with a list of platforms) is gone from all three.
        foreach ([$about, $features, $faqs] as $page) {
            foreach (['knowledge base', 'collective human experience', 'business intelligence', 'Dot.Eco-system'] as $old) {
                $this->assertStringNotContainsStringIgnoringCase($old, $page, $old);
            }
        }
    }

    public function test_a_public_page_with_no_description_of_its_own_gets_the_new_one(): void
    {
        $layout = (string) file_get_contents(resource_path('views/components/public-layout.blade.php'));

        $this->assertStringContainsString('InfoDot brings together practical business knowledge, people who share what works', $layout);
        $this->assertStringNotContainsString('follow verified solutions, and open every Dot platform', $layout);
    }

    public function test_the_landing_page_makes_no_claim_that_is_not_true(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        foreach (['PostgreSQL', 'shared database', 'likes on', 'Associates', 'guarantee', 'testimonial', 'compliant', 'certified', 'trusted by', 'our customers', 'founder'] as $claim) {
            $this->assertStringNotContainsStringIgnoringCase($claim, strip_tags($html), "the page must not say: {$claim}");
        }
    }

    public function test_the_other_public_pages_have_real_content_a_heading_and_a_title(): void
    {
        $pages = [
            '/about' => ['About InfoDot', 'Where things stand'],
            '/features' => ['What InfoDot does', 'Company first, public by choice'],
            '/faqs' => ['Questions people ask', 'Who can see my question?'],
            '/complains' => ['How to complain', 'Information Regulator'],
            '/contact' => ['Tell us how we can help.', 'Who would you like to contact?'],
        ];

        foreach ($pages as $path => [$heading, $text]) {
            $html = $this->get($path)->assertOk()->getContent();

            $this->assertSame(1, substr_count($html, '<h1'), $path);
            $this->assertStringContainsString($heading, $html, $path);
            $this->assertStringContainsString($text, $html, $path);
            $this->assertStringContainsString('ix-header--public', $html, $path);
        }
    }

    public function test_no_public_page_names_a_person(): void
    {
        foreach (['/', '/about', '/features', '/faqs', '/complains', '/contact'] as $path) {
            // Random per-request tokens (CSP nonce, CSRF token, asset ids) are taken out first: a
            // random "…ZNbhAyi…" once failed a deploy without any page naming anyone.
            $text = preg_replace('/(nonce|data-csrf|content|value|id)="[A-Za-z0-9+\/=_-]{16,}"|\?id=[a-f0-9]+/', '', $this->get($path)->getContent());

            $this->assertDoesNotMatchRegularExpression('/\b(sakhile|bhayi)/i', (string) $text, $path);
        }
    }

    public function test_the_photographs_are_credited_on_the_about_page_and_linked_from_the_footer(): void
    {
        $about = $this->get('/about')->assertOk()->getContent();

        foreach (['Vije Vijendranath', 'Simon Hurry', 'Matti Blume', 'CC BY-SA 4.0', 'Unsplash licence'] as $credit) {
            $this->assertStringContainsString($credit, $about);
        }
        $this->assertStringContainsString('id="photo-credits"', $about);
        $this->assertStringContainsString('/about#photo-credits', $this->get('/')->getContent());
    }

    public function test_the_public_pages_use_no_pronoun_for_the_founder(): void
    {
        foreach (['/', '/about'] as $path) {
            $text = strip_tags($this->get($path)->getContent());
            $this->assertDoesNotMatchRegularExpression('/\b(he|his|him|she|her)\b/i', $text, $path);
        }
    }

    public function test_the_contact_form_is_always_offered_and_a_message_is_saved_even_with_no_mailbox_set(): void
    {
        config(['mail.contact_to' => null, 'support.general_to' => null, 'support.limits.min_fill_seconds' => 0]);
        Mail::fake();

        $this->get('/contact')->assertOk()->assertSee('Send message');

        $this->post('/contact-send', $this->contactForm())->assertRedirect()->assertSessionHasNoErrors();

        $enquiry = SupportEnquiry::sole();
        $this->assertSame('unrouted', $enquiry->department_mail, 'nobody to email yet, so it waits in the staff desk');
        Mail::assertSent(EnquiryConfirmation::class);
    }

    public function test_with_a_mailbox_a_message_is_delivered_with_the_sender_as_reply_to(): void
    {
        config(['support.general_to' => 'inbox@example.test', 'support.limits.min_fill_seconds' => 0]);
        Mail::fake();

        $this->post('/contact-send', $this->contactForm())->assertRedirect();

        Mail::assertSent(EnquiryReceived::class, fn ($m) => $m->hasTo('inbox@example.test') && $m->hasReplyTo('t@example.test'));
    }

    public function test_the_contact_form_checks_its_input_and_ignores_bots(): void
    {
        config(['support.general_to' => 'inbox@example.test', 'support.limits.min_fill_seconds' => 0]);
        Mail::fake();

        $this->post('/contact-send', ['name' => '', 'email' => 'nope', 'message' => 'short'] + $this->contactForm())->assertSessionHasErrors(['name', 'email', 'message']);
        $this->post('/contact-send', $this->contactForm(['website' => 'http://spam.test']))->assertSessionHasErrors('website');

        Mail::assertNothingSent();
    }

    public function test_a_failed_send_never_loses_the_message_and_the_person_is_not_told_it_failed(): void
    {
        config(['support.general_to' => 'inbox@example.test', 'support.limits.min_fill_seconds' => 0]);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));

        $this->post('/contact-send', $this->contactForm())->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('failed', SupportEnquiry::sole()->department_mail);
    }

    /** @return array<string, string> */
    private function contactForm(array $over = []): array
    {
        return $over + [
            'name' => 'Thandi', 'email' => 't@example.test', 'department' => 'general', 'message' => 'Hello, can you help me?',
            'submission_token' => (string) Str::uuid(), 'started' => Crypt::encryptString((string) now()->subMinute()->timestamp),
        ];
    }

    public function test_every_search_button_is_the_arrow_from_the_infodot_logo(): void
    {
        $landing = $this->get('/')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/class="lp-search__go"[^>]*aria-label="Search"[^>]*><span class="ix-arrow"/', $landing);

        $results = $this->get('/solution-results?search=register')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/class="ix-btn ix-btn--arrow"[^>]*aria-label="Search"[^>]*><span class="ix-arrow"/', $results);
        $this->assertMatchesRegularExpression('/class="dsr-go" aria-label="Search questions and solutions[^"]*"><span class="dsr-arrow"/', $results, 'the top-bar search');
        $this->assertStringContainsString('--ix-arrow-url', $results);
        $this->assertFileExists(resource_path('img/arrow-mask.png'));
    }

    public function test_platform_logos_beside_their_names_are_decorative(): void
    {
        // R-73: the name is written beside each logo, so the logo itself is empty alt text (a screen reader hears the name once).
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsString('class="lp-logos"', $html, 'the logo wall is gone');
        $this->assertMatchesRegularExpression('/<summary>\s*<img [^>]*alt=""[^>]*>\s*<span class="hp-tool__name">Dot\.Finance/', $html);
    }

    public function test_the_visitor_tab_row_has_the_search_links_the_directory_and_the_business_tools_page_and_nothing_else(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        preg_match('/<nav class="dh-nav" aria-label="About InfoDot" data-dh-nav>(.*?)<\/nav>/s', $html, $m);

        $this->assertStringContainsString('Questions people ask', $m[1]);
        $this->assertStringContainsString('Browse public answers', $m[1]);
        // The directory is public too (R-33); without a tab the landing family of pages had no way to reach it.
        $this->assertStringContainsString('>Businesses</a>', $m[1]);
        // R-56: the Business Tools page is a public place of its own.
        $this->assertStringContainsString('>Business tools</a>', $m[1]);
        $this->assertSame(4, substr_count($m[1], '<a '), 'four places, no more');
        $this->assertStringNotContainsString('What it does', $m[1]);
        $this->assertStringNotContainsString('>About<', $m[1]);
        $this->assertStringContainsString('>About</a>', $html, 'About is still in the footer');
    }

    public function test_the_legal_pages_use_the_site_shell_with_a_contents_list_and_keep_their_words(): void
    {
        foreach (['/policy' => ['Privacy Policy', 'Who we are', 'BluePin Inc'], '/terms' => ['Terms &amp; Conditions', 'Your account', 'BluePin'], '/cookies' => ['Cookie Policy', 'Cookies we set', 'infodot_session']] as $path => [$title, $heading, $text]) {
            $html = $this->get($path)->assertOk()->getContent();

            $this->assertStringContainsString('ix-header--public', $html, $path);
            $this->assertStringContainsString('class="ix-legal"', $html, $path);
            $this->assertStringContainsString('aria-label="On this page"', $html, $path);
            $this->assertSame(1, substr_count($html, '<h1'), $path);
            $this->assertStringContainsString($title, $html, $path);
            $this->assertMatchesRegularExpression('/<h2 id="[a-z0-9-]+">[^<]*'.preg_quote($heading, '/').'/', $html, $path);
            $this->assertStringContainsString($text, $html, $path);
            $this->assertStringContainsString('Last updated', $html, $path);
        }
        $this->assertStringContainsString('class="ix-tablewrap"', $this->get('/cookies')->getContent(), 'the cookie table scrolls inside itself on a phone');
    }

    public function test_every_contents_link_points_at_a_heading_that_exists(): void
    {
        $html = $this->get('/policy')->assertOk()->getContent();
        preg_match_all('/<a href="#([a-z0-9-]+)">/', $html, $links);

        $this->assertNotEmpty($links[1]);
        foreach ($links[1] as $id) {
            $this->assertStringContainsString('<h2 id="'.$id.'">', $html);
        }
    }

    public function test_the_landing_images_and_the_arrow_are_in_the_files_the_build_picks_up(): void
    {
        // Only public/build is copied to the document root on deploy, and the build takes images from the globs in resources/js/app.js.
        // An image kept anywhere else in public/ would be a 404 on the live site. (The committed manifest is stale by design, so the
        // source of the build is checked rather than the manifest.)
        $app = (string) file_get_contents(resource_path('js/app.js'));
        foreach (['../img/landing/*.jpg', '../img/pages/*.jpg', '../img/landing/platforms/*.png', '../img/arrow-mask.png'] as $glob) {
            $this->assertStringContainsString($glob, $app, $glob.' is not globbed into the build');
        }

        foreach (['arrow-mask.png', 'landing/market.jpg', 'landing/platforms/files.png', 'pages/jhb-skyline-1920.jpg', 'pages/rosebank-1600.jpg', 'pages/market-vegetables-1200.jpg', 'pages/market-door-1600.jpg', 'pages/bokaap-mural-1600.jpg', 'pages/jhb-city-1600.jpg', 'pages/camps-bay-cafe-1600.jpg'] as $file) {
            $this->assertFileExists(resource_path('img/'.$file));
        }
        $this->assertDirectoryDoesNotExist(public_path('img/landing'), 'landing images belong in resources/img so they ship with the build');
        $this->assertFileDoesNotExist(public_path('img/arrow-mask.png'));
    }
}
