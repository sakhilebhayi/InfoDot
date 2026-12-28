<?php

namespace Tests\Feature\Knowledge;

use App\Http\Controllers\TopicsController;
use App\Models\ProcessTemplate;
use App\Models\Topic;
use App\Models\User;
use App\Services\Demo\DemoRegistry;
use App\Support\Knowledge\PublicTopics;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Knowledge\Concerns\MakesCommunity;
use Tests\Feature\Knowledge\Concerns\MakesTopics;
use Tests\TestCase;

/**
 * Owner, 2026-12-15 ("build topic pages"): the topic pages are open to everyone, list only work shared with everyone,
 * page by page, carry the markup search engines read, and the public question page links back into them.
 */
class PublicTopicPagesTest extends TestCase
{
    use MakesCommunity;
    use MakesTopics;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.dopemine.secret' => null]);
        Cache::forget('sitemap.xml');
    }

    private function library(string $slug, string $name): Topic
    {
        return Topic::create(['slug' => $slug, 'name' => $name, 'description' => null, 'active' => true, 'sort_order' => 500]);
    }

    private function main(string $html): string
    {
        return (string) strstr($html, '<main');
    }

    public function test_a_visitor_sees_only_topics_and_counts_of_work_shared_with_everyone(): void
    {
        $asker = $this->person();
        $pricing = $this->library('pricing', 'Pricing');
        $this->file($this->question($asker, 'public', 'How do I price a lunch plate?'), 'pricing');
        $this->file($this->question($asker, 'company', 'What do we charge Acme?'), 'pricing');
        $hidden = $this->file($this->question($asker, 'public', 'A hidden one'), 'pricing');
        $hidden->forceFill(['hidden_at' => now()])->save();
        $withdrawn = $this->file($this->question($asker, 'public', 'A withdrawn one'), 'pricing');
        $withdrawn->forceFill(['withdrawn_at' => now()])->save();
        $this->file($this->question($asker, 'company', 'Only company work here'), 'tasks');

        $html = $this->get('/topics')->assertOk()->getContent();

        $this->assertStringContainsString('href="'.$pricing->url().'"', $html);
        $this->assertStringContainsString('1 question', $html);
        $this->assertStringContainsString('Working out what to charge', $html); // the library summary while it has none of its own
        $this->assertStringNotContainsString('href="'.url('/topics/tasks').'"', $html);

        $page = $this->get('/topics/pricing')->assertOk()->getContent();
        $this->assertStringContainsString('How do I price a lunch plate?', $page);
        $this->assertStringNotContainsString('What do we charge Acme?', $page);
        $this->assertStringNotContainsString('A hidden one', $page);
        $this->assertStringNotContainsString('A withdrawn one', $page);

        // A topic with only company work is not a page for a visitor.
        $this->get('/topics/tasks')->assertNotFound();
    }

    public function test_a_topic_page_carries_its_title_canonical_breadcrumbs_and_list_markup(): void
    {
        $this->library('pricing', 'Pricing');
        $question = $this->file($this->question($this->person(), 'public', 'How do I price a lunch plate?'), 'pricing');

        $html = $this->get('/topics/pricing')->assertOk()->getContent();

        $this->assertStringContainsString('<title>Pricing · InfoDot</title>', $html);
        $this->assertStringContainsString('<link rel="canonical" href="'.url('/topics/pricing').'">', $html);
        $this->assertStringContainsString('"@type":"CollectionPage"', $html);
        $this->assertStringContainsString('"@type":"BreadcrumbList"', $html);
        $this->assertStringContainsString('"url":"'.route('questions.view', ['qid' => $question->id]).'"', $html);
        $this->assertStringContainsString('href="'.route('topics').'">Topics</a>', $html);
    }

    public function test_a_long_topic_is_split_into_numbered_pages_that_each_name_their_own_address(): void
    {
        $asker = $this->person();
        $this->library('pricing', 'Pricing');
        for ($i = 1; $i <= TopicsController::PUBLIC_PAGE_SIZE + 1; $i++) {
            $this->file($this->question($asker, 'public', sprintf('Pricing question %03d', $i)), 'pricing');
        }

        $first = $this->get('/topics/pricing')->assertOk()->getContent();
        $list = Str::after($first, '<main'); // the search box above it suggests recent questions of its own
        $this->assertStringContainsString('Pricing question 040', $list);
        $this->assertStringNotContainsString('Pricing question 041', $list);
        $this->assertStringContainsString('<link rel="next" href="'.url('/topics/pricing').'?page=2">', $first);

        $second = $this->get('/topics/pricing?page=2')->assertOk()->getContent();
        $this->assertStringContainsString('Pricing question 041', $second);
        $this->assertStringContainsString('<link rel="canonical" href="'.url('/topics/pricing').'?page=2">', $second);
        $this->assertStringContainsString('<link rel="prev" href="'.url('/topics/pricing').'">', $second);
        $this->assertStringContainsString('<title>Pricing, page 2 · InfoDot</title>', $second);

        $this->get('/topics/pricing?page=3')->assertNotFound();
    }

    public function test_a_long_topic_shows_the_first_last_and_nearby_page_numbers_only(): void
    {
        $asker = $this->person();
        $this->library('pricing', 'Pricing');
        for ($i = 1; $i <= TopicsController::PUBLIC_PAGE_SIZE * 9; $i++) {
            $this->file($this->question($asker, 'public', sprintf('Pricing question %03d', $i)), 'pricing');
        }

        $html = $this->get('/topics/pricing?page=5')->assertOk()->getContent();

        foreach ([1, 3, 4, 6, 7, 9] as $n) {
            $this->assertStringContainsString('aria-label="Page '.$n.'"', $html);
        }
        $this->assertStringContainsString('<span class="tp-pages__here" aria-current="page">5</span>', $html);
        $this->assertStringNotContainsString('aria-label="Page 2"', $html);
        $this->assertStringNotContainsString('aria-label="Page 8"', $html);
        $this->assertSame(2, substr_count($html, 'tp-pages__gap'));
    }

    public function test_a_signed_in_member_keeps_the_member_pages_and_an_unconfirmed_person_sees_the_public_ones(): void
    {
        $this->library('pricing', 'Pricing');
        $this->file($this->question($this->person(), 'public', 'How do I price a lunch plate?'), 'pricing');

        $this->actingAs($this->person('Member'))->get('/topics')->assertOk()->assertSee('Older work stays untagged');
        $this->actingAs($this->person('Member'))->get('/topics/pricing')->assertOk()->assertSee('Public questions');

        $unconfirmed = User::factory()->unverified()->create();
        $this->actingAs($unconfirmed)->get('/topics')->assertOk()->assertSee('Business questions by topic');
    }

    public function test_a_public_question_links_to_its_topic_and_to_what_the_library_names_beside_it(): void
    {
        $asker = $this->person();
        $pricing = $this->library('pricing', 'Pricing');
        $related = $this->file($this->question($asker, 'public', 'Should I charge VAT on lunch plates?'), 'pricing');
        $related->forceFill(['seed_key' => 'vat-on-plates'])->save();
        $private = $this->file($this->question($asker, 'company', 'Our own margins'), 'pricing');
        $private->forceFill(['seed_key' => 'our-margins'])->save();
        $solution = $this->solution($asker, 'public', 'Price from a real cost floor');
        $solution->forceFill(['seed_key' => 'cost-floor'])->save();

        $question = $this->file($this->question($asker, 'public', 'How do I price a lunch plate?'), 'pricing');
        $question->forceFill(['seed_key' => 'price-a-plate', 'library' => ['related' => ['vat-on-plates', 'our-margins'], 'solutions' => ['cost-floor']]])->save();

        $html = $this->get('/question/view/'.$question->id)->assertOk()->getContent();

        $this->assertStringContainsString('href="'.$pricing->url().'"', $html);
        $this->assertStringContainsString('Read next', $html);
        $this->assertStringContainsString('href="'.route('questions.view', ['qid' => $related->id]).'"', $html);
        $this->assertStringContainsString('href="'.route('solutions.view', ['id' => $solution->id]).'"', $html);
        $this->assertStringNotContainsString('Our own margins', $html);
        $this->assertStringContainsString('"@type":"BreadcrumbList"', $html);
    }

    public function test_read_next_links_only_the_published_business_processes_the_library_names(): void
    {
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        foreach ((array) glob(database_path('processes/templates_batch1_*.php')) as $path) {
            TemplateDrafts::load((string) $path);
        }
        ProcessTemplate::query()->where('slug', 'registering-the-business')->update(['status' => ProcessTemplate::PUBLISHED]);
        $inReview = ProcessTemplate::query()->where('status', '!=', ProcessTemplate::PUBLISHED)->firstOrFail();

        $this->library('pricing', 'Pricing');
        $question = $this->file($this->question($this->person(), 'public', 'How do I register my business?'), 'pricing');
        $question->forceFill(['library' => ['processes' => ['registering-the-business', $inReview->slug]]])->save();

        $html = $this->main($this->get('/question/view/'.$question->id)->assertOk()->getContent());

        $this->assertStringContainsString('href="'.route('process-library.show', 'registering-the-business').'"', $html);
        $this->assertStringNotContainsString(route('process-library.show', $inReview->slug).'"', $html);
    }

    public function test_demonstration_items_are_never_counted_listed_suggested_or_put_in_the_sitemap(): void
    {
        $asker = $this->person();
        $pricing = $this->library('pricing', 'Pricing');
        $real = $this->file($this->question($asker, 'public', 'How do I price a lunch plate?'), 'pricing');
        $demo = app(DemoRegistry::class)->recording(fn () => $this->file($this->question($asker, 'public', 'A demonstration question about pricing'), 'pricing'));
        $demo->forceFill(['seed_key' => 'demo-pricing'])->save();
        $real->forceFill(['library' => ['related' => ['demo-pricing']]])->save();
        $this->library('demo-only', 'Demo only');
        app(DemoRegistry::class)->recording(fn () => $this->file($this->question($asker, 'public', 'Only demonstration work here'), 'demo-only'));
        app(DemoRegistry::class)->flush();

        $index = $this->get('/topics')->assertOk()->getContent();
        $this->assertStringContainsString('1 question<', $index);
        $this->assertStringNotContainsString('href="'.url('/topics/demo-only').'"', $index);

        // The page's own content only: the header's search box is not part of this change.
        $this->assertStringNotContainsString('A demonstration question', $this->main($this->get('/topics/pricing')->assertOk()->getContent()));
        $this->get('/topics/demo-only')->assertNotFound();
        $this->assertStringNotContainsString('A demonstration question', $this->main($this->get('/question/view/'.$real->id)->assertOk()->getContent()));

        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('<loc>'.$pricing->url().'</loc>', $xml);
        $this->assertStringNotContainsString('demo-only', $xml);
    }

    public function test_a_retired_topic_is_not_listed_but_its_page_still_opens(): void
    {
        $retired = $this->library('pricing', 'Pricing');
        $retired->forceFill(['active' => false])->save();
        $this->file($this->question($this->person(), 'public', 'How do I price a lunch plate?'), 'pricing');

        $this->assertStringNotContainsString('href="'.$retired->url().'"', $this->get('/topics')->assertOk()->getContent());
        $this->assertStringNotContainsString('<loc>'.$retired->url().'</loc>', $this->get('/sitemap.xml')->getContent());
        // Question chips still link to it, so the page itself keeps working.
        $this->get('/topics/pricing')->assertOk()->assertSee('How do I price a lunch plate?');
    }

    public function test_the_library_summary_replaces_a_seeded_label_but_never_a_moderators_description(): void
    {
        $seeded = Topic::firstOrCreate(['slug' => 'registering-and-complying'], ['name' => 'Registering and complying', 'active' => true, 'sort_order' => 500]);
        $seeded->forceFill(['description' => config('journey.knowledge.registering-and-complying.about')])->save();
        $written = $this->library('pricing', 'Pricing');
        $written->forceFill(['description' => 'Our moderators wrote this.'])->save();

        $this->assertStringStartsWith('Registering with CIPC, SARS', PublicTopics::summary($seeded));
        $this->assertSame('Our moderators wrote this.', PublicTopics::summary($written));
    }

    public function test_every_link_listed_on_a_topic_page_opens_for_a_visitor(): void
    {
        $asker = $this->person();
        $this->library('pricing', 'Pricing');
        $this->file($this->question($asker, 'public', 'How do I price a lunch plate?'), 'pricing');
        $this->file($this->solution($asker, 'public', 'Price from a real cost floor'), 'pricing');
        $this->file($this->question($asker, 'company', 'Our own margins'), 'pricing');

        $html = $this->get('/topics/pricing')->assertOk()->getContent();
        preg_match_all('#href="(http://localhost/(?:question|solution)/view/\d+)"#', $html, $links);

        $this->assertCount(2, array_unique($links[1]));
        foreach (array_unique($links[1]) as $link) {
            $this->get($link)->assertOk();
        }
    }

    public function test_the_sitemap_lists_the_topic_index_and_every_numbered_page(): void
    {
        $asker = $this->person();
        $this->library('pricing', 'Pricing');
        for ($i = 1; $i <= TopicsController::PUBLIC_PAGE_SIZE + 1; $i++) {
            $this->file($this->question($asker, 'public', sprintf('Pricing question %03d', $i)), 'pricing');
        }
        $this->file($this->question($asker, 'company', 'Only company work here'), 'tasks');

        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();

        $this->assertStringContainsString('<loc>'.url('/topics').'</loc>', $xml);
        $this->assertStringContainsString('<loc>'.url('/topics/pricing').'</loc>', $xml);
        $this->assertStringContainsString('<loc>'.url('/topics/pricing').'?page=2</loc>', $xml);
        $this->assertStringNotContainsString('<loc>'.url('/topics/tasks').'</loc>', $xml);
    }
}
