<?php

namespace Tests\Feature\Processes;

use App\Actions\Fortify\CreateNewUser;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The public list of process templates (owner, 2026-12-11): anyone can see the titles, by stage. A template's steps, roles and sources
 * open only inside a business, so the page asks a visitor to create an account.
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
            // Titles only: no step and no source is shown before signing in.
            foreach ($template->steps as $step) {
                $this->assertStringNotContainsString($step['title'], $html);
            }
        }
        $this->assertStringNotContainsString($inReview->title, $html, 'a template still in review is not listed');
        $this->assertStringContainsString('href="'.route('register', ['from' => 'processes']).'"', $html);
        $this->assertStringContainsString('href="'.route('login').'"', $html);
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

    public function test_a_sign_up_from_the_page_is_counted_with_its_source(): void
    {
        $this->assertContains('processes', CreateNewUser::SIGNUP_SOURCES);
    }
}
