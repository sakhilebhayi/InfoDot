<?php

namespace Tests\Feature\Processes;

use App\Models\PlatformFeature;
use App\Models\ProcessTemplate;
use App\Models\Questions;
use App\Models\Solutions;
use App\Models\User;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

/** "What do you know how to do?" (owner brief 2026-12-26): from a skill to a business, and only to what a visitor can open. */
class SkillsPageTest extends TestCase
{
    use RefreshDatabase;

    private User $official;

    protected function setUp(): void
    {
        parent::setUp();
        $this->official = User::factory()->create(['email' => (string) config('knowledge.official.email')]);
    }

    private function load(string $file): void
    {
        TemplateDrafts::load(database_path('processes/'.$file.'.php'));
    }

    private function publish(string ...$slugs): void
    {
        $this->assertSame(count($slugs), ProcessTemplate::query()->whereIn('slug', $slugs)->update(['status' => ProcessTemplate::PUBLISHED]));
    }

    private function guide(string $key, string $tags, string $visibility = Solutions::VISIBILITY_PUBLIC): Solutions
    {
        $guide = new Solutions;
        $guide->forceFill(['user_id' => $this->official->id, 'solution_title' => 'Guide '.$key, 'solution_description' => 'About it.', 'tags' => $tags, 'duration' => 2,
            'duration_type' => 'months', 'steps' => 1, 'visibility' => $visibility, 'seed_key' => $key])->save();

        return $guide;
    }

    private function question(string $text, string $visibility = Questions::VISIBILITY_PUBLIC): Questions
    {
        $question = new Questions;
        $question->forceFill(['user_id' => $this->official->id, 'question' => $text, 'description' => 'More about it.', 'visibility' => $visibility])->save();

        return $question;
    }

    private function page(string $words = ''): string
    {
        $html = (string) $this->get(route('skills', $words === '' ? [] : ['q' => $words]))->assertOk()->getContent();

        // The top bar has its own list of questions: only the page itself is read.
        return html_entity_decode(Str::before(Str::after($html, '<main'), '</main>'), ENT_QUOTES | ENT_HTML5);
    }

    public function test_a_skill_finds_the_trade_with_its_steps_guide_and_what_the_law_asks(): void
    {
        $this->load('industry_trade_cctv');
        $this->publish('starting-a-cctv-and-access-control-business', 'running-cctv-and-access-control-jobs');
        $guide = $this->guide('starting-a-cctv-and-access-control-business', 'CCTV');

        $html = $this->page('I know how to install CCTV cameras');

        $this->assertStringContainsString('1 business for “I know how to install CCTV cameras”', $html);
        $this->assertStringContainsString('href="'.route('process-library.show', 'starting-a-cctv-and-access-control-business').'"', $html);
        $this->assertStringContainsString('href="'.route('process-library.show', 'running-cctv-and-access-control-jobs').'"', $html);
        $this->assertStringContainsString('href="'.route('solutions.view', ['id' => $guide->id]).'"', $html);
        $law = strpos($html, 'must be registered with PSIRA');
        $this->assertIsInt($law);
        $this->assertLessThan(strpos($html, 'Steps to start:'), $law, 'the registration comes before the links');
        // A tool or a problem finds it too.
        $this->assertStringContainsString('CCTV and access control', $this->page('crimping tool'));
        $this->assertStringContainsString('CCTV and access control', $this->page('false alarms'));
    }

    public function test_a_business_still_being_checked_is_nowhere_on_the_page(): void
    {
        $this->load('industry_trade_cctv');
        $this->load('industry_creative_podcasting');
        $this->publish('starting-a-podcast-business');
        $this->guide('starting-a-podcast-business', 'podcast, audio');

        $hidden = function (): void {
            foreach (['', 'I know how to install CCTV cameras'] as $words) {
                $html = $this->page($words);
                $this->assertStringNotContainsString('CCTV and access control', $html);
                $this->assertStringNotContainsString('PSIRA', $html);
                $this->assertStringNotContainsString('Security systems', $html);
            }
        };

        $hidden(); // neither the process nor the guide
        $guide = $this->guide('starting-a-cctv-and-access-control-business', 'CCTV');
        $hidden(); // the guide only
        $this->publish('starting-a-cctv-and-access-control-business');
        $guide->update(['visibility' => Solutions::VISIBILITY_COMPANY]);
        $hidden(); // the process only
        $guide->update(['visibility' => Solutions::VISIBILITY_PUBLIC]);
        $html = $this->page('CCTV');
        $this->assertStringContainsString('CCTV and access control', $html);
        $this->assertStringNotContainsString('Steps to run it', $html, 'the running process is still in review');
    }

    public function test_a_creative_business_is_found_by_the_tags_of_its_guide(): void
    {
        $this->load('industry_creative_podcasting');
        $this->publish('starting-a-podcast-business');
        $this->guide('starting-a-podcast-business', 'podcast, podcast editing, audio, creative industries, entertainment');

        $this->assertStringContainsString('1 business for', $this->page('I edit podcasts'));
        $this->assertStringContainsString('1 business for', $this->page('audio'));
        $this->assertStringContainsString('Podcasting and online radio', $this->page());
        $this->assertStringContainsString('No full path for “creative”', $this->page('creative'), 'a tag every guide carries says nothing');
    }

    public function test_everyday_words_do_not_reach_businesses_that_only_look_like_them(): void
    {
        $this->load('industry_creative_events');
        $this->load('industry_creative_photo_live');
        $this->publish('producing-exhibitions-and-trade-shows', 'starting-an-event-management-company');
        $this->guide('producing-exhibitions-and-trade-shows', 'exhibition organiser, technical production');
        $this->guide('starting-an-event-management-company', 'event management');

        foreach (['I sell fresh produce', 'I make beauty products', 'I am a manager'] as $words) {
            $this->assertStringContainsString('No full path for', $this->page($words), $words);
        }
        $events = $this->page('I organise events');
        $this->assertStringContainsString('Starting an event management company', $events);
        $this->assertStringContainsString('Read that part before you take paid work', $events);
    }

    public function test_words_that_fit_nothing_offer_answers_and_the_whole_list(): void
    {
        $this->load('industry_creative_podcasting');
        $this->publish('starting-a-podcast-business');
        $this->guide('starting-a-podcast-business', 'podcast');
        $cakes = $this->question('How do I price my cakes?');
        $start = $this->question('How do I start a cake business?');
        $this->question('Is my private cake secret?', Questions::VISIBILITY_COMPANY);
        $this->question('Do I need cakewalk software?');

        $html = $this->page('I bake cakes');

        $this->assertStringContainsString('No full path for “I bake cakes” yet', $html);
        $this->assertStringContainsString('Starting a podcast business', $html);
        $this->assertLessThan(strpos($html, route('questions.view', ['qid' => $cakes->id])), strpos($html, route('questions.view', ['qid' => $start->id])), 'starting comes first');
        $this->assertStringNotContainsString('private cake secret', $html);
        $this->assertStringNotContainsString('cakewalk', $html);
    }

    public function test_before_anything_is_published_the_page_says_so_and_nothing_points_to_it(): void
    {
        $this->load('industry_trade_cctv');

        $this->assertStringContainsString('The first businesses are being checked', $this->page());
        $this->assertStringContainsString('No full path for', $this->page('CCTV'));
        $this->get(route('process-library'))->assertOk()->assertDontSee(route('skills'));
        $this->get('/sitemap.xml')->assertOk()->assertDontSee(route('skills'));

        $this->publish('starting-a-cctv-and-access-control-business');
        $this->guide('starting-a-cctv-and-access-control-business', 'CCTV');
        Cache::flush();
        $this->get(route('process-library'))->assertOk()->assertSee(route('skills'));
        $this->get('/sitemap.xml')->assertOk()->assertSee(route('skills'));
    }

    public function test_the_word_that_names_the_work_decides_which_answers_are_shown(): void
    {
        $this->question('How do I start a hair salon?');
        $this->question('How do I start a sawmill that cuts logs?');
        $this->question('How do I start a day care centre?');
        $this->question('How do I start a used car dealership?');
        $this->question('How do I start a small construction business?');

        $hair = $this->page('I know how to cut hair');
        $this->assertStringContainsString('hair salon', $hair);
        $this->assertStringNotContainsString('sawmill', $hair);
        $cars = $this->page('I fix cars');
        $this->assertStringContainsString('used car', $cars);
        $this->assertStringNotContainsString('day care', $cars);
        $this->assertStringContainsString('small construction business', $this->page('I build houses'));
    }

    public function test_the_idea_finder_and_the_page_point_to_each_other(): void
    {
        PlatformFeature::query()->updateOrCreate(['platform_key' => 'infodot', 'key' => 'idea_finder'], ['name' => 'Idea finder', 'state' => PlatformFeature::AVAILABLE]);
        $this->get(route('earn.finder'))->assertOk()->assertDontSee(route('skills'));
        $this->assertStringContainsString(route('earn.finder'), $this->page());

        $this->load('industry_creative_podcasting');
        $this->publish('starting-a-podcast-business');
        $this->guide('starting-a-podcast-business', 'podcast');
        $this->get(route('earn.finder'))->assertOk()->assertSee(route('skills'));
    }

    public function test_what_is_typed_is_shown_safely_and_a_search_is_not_indexed(): void
    {
        $this->get(route('skills', ['q' => '<script>alert(1)</script>']))->assertOk()->assertDontSee('<script>alert(1)', false)->assertSee('<meta name="robots" content="noindex">', false)
            ->assertSee('<link rel="canonical" href="'.route('skills').'">', false);
        $this->get(route('skills'))->assertOk()->assertDontSee('noindex', false);
        $this->get(route('skills').'?q[]=cars')->assertOk();
        $this->get(route('skills', ['q' => str_repeat('camera ', 100)]))->assertOk();
        $this->get(route('skills').'?q=%ff%fe')->assertOk();
        $this->get(route('skills', ['q' => '%_%']))->assertOk();
    }
}
