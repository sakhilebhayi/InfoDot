<?php

namespace Tests\Feature\Processes;

use App\Actions\Fortify\CreateNewUser;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Support\Processes\ProcessShape;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The public list of process templates (owner, 2026-12-11), by stage, and each published template's own public page (owner, 2026-12-15).
 * Making one a process of a business still happens inside the business.
 */
class ProcessLibraryPageTest extends TestCase
{
    use RefreshDatabase;

    private function loadAndPublish(array $slugs): void
    {
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        foreach ((array) glob(database_path('processes/templates_batch1_*.php')) as $path) {
            TemplateDrafts::load((string) $path);
        }
        ProcessTemplate::query()->whereIn('slug', $slugs)->update(['status' => ProcessTemplate::PUBLISHED]);
    }

    public function test_a_visitor_sees_the_published_titles_by_stage_and_nothing_else(): void
    {
        $this->loadAndPublish(['registering-the-business', 'invoicing-and-following-up']);
        $published = ProcessTemplate::published()->get();
        $inReview = ProcessTemplate::query()->where('status', ProcessTemplate::IN_REVIEW)->first();
        $this->assertCount(2, $published);
        $this->assertNotNull($inReview);

        $html = html_entity_decode((string) $this->get(route('process-library'))->assertOk()->getContent(), ENT_QUOTES | ENT_HTML5);

        $this->assertStringContainsString('<h1', $html);
        $this->assertStringContainsString('2 ready-made processes, grouped by where your business is.', $html);
        foreach ($published as $template) {
            $this->assertStringContainsString($template->title, $html);
            $this->assertStringContainsString($template->functionName(), $html);
            // The list holds titles; each opens its own page.
            $this->assertStringContainsString('href="'.route('process-library.show', $template).'"', $html);
        }
        $this->assertStringNotContainsString($inReview->title, $html, 'a template still in review is not listed');
        $this->assertStringContainsString('href="'.route('register', ['from' => 'processes']).'"', $html);
        $this->assertStringContainsString('href="'.route('login').'"', $html);
    }

    public function test_the_creative_processes_are_listed_by_industry_and_kept_out_of_the_stages(): void
    {
        $this->loadAndPublish(['registering-the-business']);
        $this->get(route('process-library'))->assertOk()->assertDontSee('Entertainment and creative industries');

        TemplateDrafts::load(database_path('processes/industry_creative_podcasting.php'));
        $podcast = ProcessTemplate::query()->where('slug', 'starting-a-podcast-business')->firstOrFail();
        $podcast->update(['status' => ProcessTemplate::PUBLISHED]);

        $html = html_entity_decode((string) $this->get(route('process-library'))->assertOk()->getContent(), ENT_QUOTES | ENT_HTML5);
        $this->assertStringContainsString('2 ready-made processes', $html);
        $this->assertStringContainsString('href="#creative"', $html);
        $this->assertSame(1, substr_count($html, 'href="'.route('process-library.show', $podcast).'"'), 'listed once, by industry');
        $creative = Str::after($html, 'id="creative"');
        $this->assertStringContainsString('Podcasting and online radio', $creative);
        $this->assertStringContainsString($podcast->title, $creative);

        $this->get(route('process-library.show', $podcast))->assertOk()->assertSee('Entertainment and creative industries');
        $this->get('/about')->assertOk()->assertSee('building a creative business');
    }

    public function test_the_creative_processes_do_not_lead_a_business_to_start_with_them(): void
    {
        $this->loadAndPublish(['registering-the-business']);
        TemplateDrafts::load(database_path('processes/industry_creative_podcasting.php'));
        ProcessTemplate::query()->where('function', 'creative')->update(['status' => ProcessTemplate::PUBLISHED]);
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false]);

        $response = $this->actingAs($owner)->get(route('business.processes.templates', $team))->assertOk();
        $this->assertSame(['registering-the-business'], $response->viewData('startHere')->pluck('slug')->all());
        $this->actingAs($owner)->get(route('business.processes.templates', [$team, 'area' => 'creative']))->assertOk()->assertSee('Starting a podcast business');
    }

    public function test_the_trade_processes_are_listed_by_industry_and_not_offered_to_every_business(): void
    {
        $this->loadAndPublish(['registering-the-business']);
        TemplateDrafts::load(database_path('processes/industry_trade_electrical.php'));
        $this->get(route('process-library'))->assertOk()->assertDontSee('Trades and technical services');
        ProcessTemplate::query()->where('function', 'trade')->update(['status' => ProcessTemplate::PUBLISHED]);

        $html = html_entity_decode((string) $this->get(route('process-library'))->assertOk()->getContent(), ENT_QUOTES | ENT_HTML5);
        $this->assertStringContainsString('href="#trade"', $html);
        $this->assertStringNotContainsString('href="#creative"', $html);
        $trade = Str::after($html, 'id="trade"');
        $this->assertStringContainsString('Electrical', $trade);
        $start = strpos($trade, route('process-library.show', 'starting-an-electrical-contracting-business'));
        $run = strpos($trade, route('process-library.show', 'running-electrical-contracting-jobs'));
        $this->assertIsInt($start);
        $this->assertGreaterThan($start, $run, 'starting the business comes before running it');

        // Each of the two leads to the other, and to nothing general.
        $related = $this->get(route('process-library.show', 'starting-an-electrical-contracting-business'))->assertOk()->viewData('related');
        $this->assertSame(['running-electrical-contracting-jobs'], $related->pluck('slug')->all());

        $owner = User::factory()->create(['email_verified_at' => now()]);
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false]);
        $response = $this->actingAs($owner)->get(route('business.processes.templates', $team))->assertOk();
        $this->assertSame(['registering-the-business'], $response->viewData('startHere')->pluck('slug')->all());
    }

    public function test_with_nothing_published_the_page_says_so_without_a_count(): void
    {
        $html = (string) $this->get(route('process-library'))->assertOk()->getContent();

        $this->assertStringContainsString('The first ones are being checked before they are published.', $html);
        $this->assertDoesNotMatchRegularExpression('/\d+ ready-made processes/', $html);
    }

    public function test_a_member_of_a_business_is_sent_to_its_own_templates(): void
    {
        $this->loadAndPublish(['registering-the-business']);
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false, 'name' => 'Acme Bakery']);
        $owner->forceFill(['current_team_id' => $team->id])->save();

        $this->actingAs($owner)->get(route('process-library'))->assertOk()
            ->assertSee('href="'.route('business.processes.templates', $team).'"', false)
            ->assertSee('Open the templates for Acme Bakery')
            ->assertDontSee(route('register', ['from' => 'processes']), false);
    }

    public function test_a_visitor_reads_a_published_template_in_full(): void
    {
        $this->loadAndPublish(['invoicing-and-following-up', 'registering-the-business']);
        $template = ProcessTemplate::query()->where('slug', 'invoicing-and-following-up')->firstOrFail();

        $response = $this->get(route('process-library.show', $template))->assertOk();
        $html = html_entity_decode((string) $response->getContent(), ENT_QUOTES | ENT_HTML5);

        $this->assertStringContainsString($template->title, $html);
        $this->assertStringContainsString('<link rel="canonical" href="'.route('process-library.show', $template).'">', $html);
        foreach ($template->stepsForLevel('essential') as $step) {
            $this->assertStringContainsString($step['title'], $html);
        }
        foreach ($template->sourceLinks() as $source) {
            $this->assertStringContainsString($source['name'], $html);
        }
        $this->assertStringContainsString('href="'.route('register', ['from' => 'processes']).'"', $html);
        $this->assertStringContainsString('href="'.route('process-library.show', 'registering-the-business').'"', $html, 'other processes of the same stage are linked');
        $this->assertStringNotContainsString('name="robots" content="noindex', $html);
    }

    public function test_each_level_shows_its_own_steps_on_the_same_canonical_address(): void
    {
        $this->loadAndPublish(['invoicing-and-following-up']);
        $template = ProcessTemplate::query()->where('slug', 'invoicing-and-following-up')->firstOrFail();

        foreach (array_keys(ProcessShape::LEVELS) as $level) {
            $count = count($template->stepsForLevel($level));
            $this->get(route('process-library.show', [$template, 'level' => $level]))->assertOk()
                ->assertSee($count.' '.Str::plural('step', $count), false)
                ->assertSee('<link rel="canonical" href="'.route('process-library.show', $template).'">', false);
        }
    }

    public function test_a_template_that_is_not_published_is_not_found(): void
    {
        $this->loadAndPublish([]);
        $inReview = ProcessTemplate::query()->where('status', '!=', ProcessTemplate::PUBLISHED)->firstOrFail();

        $this->get(route('process-library.show', $inReview))->assertNotFound();
        $this->get('/business-processes/no-such-process')->assertNotFound();
    }

    public function test_a_member_is_offered_to_use_it_in_their_business(): void
    {
        $this->loadAndPublish(['registering-the-business']);
        $template = ProcessTemplate::query()->where('slug', 'registering-the-business')->firstOrFail();
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false, 'name' => 'Acme Bakery']);
        $owner->forceFill(['current_team_id' => $team->id])->save();

        $this->actingAs($owner)->get(route('process-library.show', $template))->assertOk()
            ->assertSee('Use it in Acme Bakery')
            ->assertSee('href="'.e(route('business.processes.template', [$team, $template, 'level' => 'essential'])).'"', false)
            ->assertDontSee(route('register', ['from' => 'processes']), false);
    }

    public function test_the_sitemap_lists_the_library_and_each_published_template_only(): void
    {
        $this->loadAndPublish(['registering-the-business']);
        $inReview = ProcessTemplate::query()->where('status', '!=', ProcessTemplate::PUBLISHED)->firstOrFail();

        $xml = (string) $this->get(route('sitemap'))->assertOk()->getContent();

        $this->assertStringContainsString('<loc>'.route('process-library').'</loc>', $xml);
        $this->assertStringContainsString('<loc>'.route('process-library.show', 'registering-the-business').'</loc>', $xml);
        $this->assertStringNotContainsString(route('process-library.show', $inReview), $xml);
    }

    public function test_a_sign_up_from_the_page_is_counted_with_its_source(): void
    {
        $this->assertContains('processes', CreateNewUser::SIGNUP_SOURCES);
    }
}
