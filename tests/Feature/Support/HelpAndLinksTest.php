<?php

namespace Tests\Feature\Support;

use App\Models\SupportEnquiry;
use App\Models\User;
use App\Services\Support\SupportRouting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The help centre, the status page, and the rule that no link on the contact or thank-you page is a dead end. */
class HelpAndLinksTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_help_centre_lists_every_article_and_each_one_opens_with_working_links(): void
    {
        $data = require base_path('database/data/help_articles.php');
        $this->get('/help')->assertOk()->assertSee('Help centre');

        foreach ($data['articles'] as $slug => $a) {
            $this->assertArrayHasKey($a['category'], $data['categories'], $slug);
            $this->assertNotEmpty($a['steps'], $slug);
            $this->assertTrue(app(SupportRouting::class)->isDepartment($a['about']), "$slug points at a real team");
            $this->get('/help/'.$slug)->assertOk()->assertSee($a['title'])->assertSee('Still stuck?');

            foreach ($a['links'] as [$label, $target]) {
                if (str_starts_with($target, '/')) {
                    $this->get($target)->assertOk();
                } else {
                    $this->assertTrue(Route::has($target), "$slug links to a route that exists: $target");
                }
            }
        }

        $this->get('/help/no-such-article')->assertNotFound();
    }

    public function test_the_help_text_follows_the_house_style(): void
    {
        $data = require base_path('database/data/help_articles.php');
        $banned = ['Dot.Central', 'Dot.Memory', 'Dot.Dopemine', 'Dot.Plug', 'Dot.Billing', 'Dot.Farms'];

        $text = json_encode($data, JSON_UNESCAPED_UNICODE);
        foreach ($banned as $word) {
            $this->assertStringNotContainsString($word, $text);
        }
        $this->assertStringNotContainsString('—', $text);
        $this->assertStringNotContainsString('–', $text);
    }

    public function test_help_search_finds_answers_and_says_so_when_it_finds_none(): void
    {
        $this->get('/help?q=password')->assertOk()->assertSee('Recovering a forgotten password');
        $this->get('/help?q=zzzznothing')->assertOk()->assertSee('No answer matched')->assertSee('Contact us');
    }

    public function test_the_status_page_lists_platforms_from_the_catalogue(): void
    {
        $this->get('/status')->assertOk()->assertSee('Platform status')->assertSee('InfoDot')->assertSee('Working');
    }

    public function test_the_contact_page_can_be_opened_for_a_chosen_team_and_platform(): void
    {
        $this->get('/contact?about=billing&platform=infodot')->assertOk()->assertSee('value="billing" selected', false)->assertSee('value="infodot" selected', false);
        $this->get('/contact?about=ceo@evil.example')->assertOk()->assertDontSee('ceo@evil.example');
    }

    public function test_every_link_on_the_contact_page_and_the_thank_you_page_leads_somewhere_that_exists(): void
    {
        Mail::fake();
        config(['support.limits.min_fill_seconds' => 0]);
        $post = $this->post('/contact-send', [
            'name' => 'Thandi Nkosi', 'email' => 'thandi@example.org', 'department' => 'technical', 'message' => 'The page shows a blank screen after I save.',
            'submission_token' => (string) Str::uuid(), 'started' => Crypt::encryptString((string) now()->subMinute()->timestamp),
        ]);

        $pages = ['/contact' => $this->get('/contact')->getContent(), 'thanks' => $this->get($post->headers->get('Location'))->getContent(), '/help' => $this->get('/help')->getContent(), '/status' => $this->get('/status')->getContent()];
        $this->assertSame(1, SupportEnquiry::count());

        $checked = 0;
        foreach ($pages as $name => $html) {
            preg_match_all('/<a\s[^>]*href="([^"#]+)"/i', $html, $m);

            foreach (array_unique($m[1]) as $href) {
                $href = html_entity_decode($href);
                if (str_starts_with($href, 'mailto:') || str_starts_with($href, 'tel:') || str_starts_with($href, 'javascript:')) {
                    continue;
                }
                $host = parse_url($href, PHP_URL_HOST);
                // Links to other Dot platforms point at their own sites: they must be real, https, and in the platform registry.
                if ($host !== null && $host !== parse_url(config('app.url'), PHP_URL_HOST) && $host !== 'localhost') {
                    $known = collect(config('ecosystem.platforms'))->pluck('url')->map(fn ($u) => parse_url((string) $u, PHP_URL_HOST))->all();
                    $this->assertContains($host, $known, "$name links to an unknown site: $href");
                    $this->assertStringStartsWith('https://', $href);

                    continue;
                }
                $status = $this->get($href)->getStatusCode();
                $this->assertNotContains($status, [404, 405, 500], "$name has a dead link: $href ($status)");
                $checked++;
            }
        }

        $this->assertGreaterThan(10, $checked);
    }

    public function test_a_signed_in_person_gets_a_link_to_their_enquiries(): void
    {
        $user = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);

        $this->actingAs($user)->get('/contact')->assertOk()->assertSee('Your earlier enquiries')->assertSee($user->email);
    }
}
