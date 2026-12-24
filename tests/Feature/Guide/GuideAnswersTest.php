<?php

namespace Tests\Feature\Guide;

use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Guide\GuideAnswers;
use App\Services\Platforms\PlatformAccess;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Business Guide G1: questions from the owner's brief find the right page, platform, help article or process, and nothing is invented. */
class GuideAnswersTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private User $owner;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('platform_features')->where('platform_key', 'infodot')->update(['state' => 'available']);
        $this->owner = User::factory()->create(['email_verified_at' => now()]);
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        $this->member = User::factory()->create(['email_verified_at' => now(), 'current_team_id' => $this->team->id]);
        $this->team->users()->attach($this->member, ['role' => 'member']);

        // The process library, as ProcessLibraryPageTest loads it: every template in review until published.
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        foreach ((array) glob(database_path('processes/templates_batch1_*.php')) as $path) {
            TemplateDrafts::load((string) $path);
        }
    }

    /** @return array<string, mixed> */
    private function ask(string $question, ?User $who = null, ?string $here = null): array
    {
        return app(GuideAnswers::class)->answer($who ?? $this->owner, $this->team, $question, $here);
    }

    private function first(array $answer): array
    {
        $this->assertTrue($answer['found'], 'Nothing was found.');

        return $answer['results'][0];
    }

    public function test_invoices_lead_to_dot_finance_with_the_door_the_access_check_gives(): void
    {
        $top = $this->first($this->ask('Where do I create an invoice?'));

        $this->assertSame('platform', $top['kind']);
        $this->assertSame('Dot.Finance', $top['title']);
        $open = app(PlatformAccess::class)->decideFor($this->owner, $this->team, 'finance')->allowed;
        $this->assertSame($open ? route('platform.launch', ['platform' => 'finance']) : route('platforms.show', ['platform' => 'finance']), $top['url']);
        $this->assertSame($open ? 'Open Dot.Finance' : 'See how to get Dot.Finance', $top['action']);
    }

    public function test_a_person_outside_the_business_is_sent_to_the_platform_page_not_into_the_platform(): void
    {
        $outsider = User::factory()->create(['email_verified_at' => now()]);
        $answer = app(GuideAnswers::class)->answer($outsider, $this->team, 'Where do I create an invoice?');
        $finance = collect($answer['results'])->firstWhere('title', 'Dot.Finance');

        $this->assertNotNull($finance);
        $this->assertFalse(app(PlatformAccess::class)->decideFor($outsider, $this->team, 'finance')->allowed);
        $this->assertSame(route('platforms.show', ['platform' => 'finance']), $finance['url']);
    }

    public function test_adding_an_employee_leads_to_company_settings(): void
    {
        $titles = array_column($this->ask('How do I add another employee?')['results'], 'title');

        $this->assertContains('Company settings', $titles);
    }

    public function test_updating_the_business_profile_is_offered_to_the_owner_and_not_to_a_plain_member(): void
    {
        $this->assertSame('Business page', $this->first($this->ask('How do I update my business profile?'))['title']);

        $memberTitles = array_column($this->ask('How do I update my business profile?', $this->member)['results'], 'title');
        $this->assertNotContains('Business page', $memberTitles);
    }

    public function test_outstanding_tasks_lead_to_my_steps(): void
    {
        $titles = array_column($this->ask('Where can I view my outstanding tasks?', $this->member)['results'], 'title');

        $this->assertContains('My steps', $titles);
    }

    public function test_sign_in_trouble_finds_the_help_article(): void
    {
        $results = $this->ask('I cannot sign in')['results'];
        $help = array_values(array_filter($results, fn (array $r): bool => $r['kind'] === 'help'));

        $this->assertNotEmpty($help);
        $this->assertSame('I cannot sign in', $help[0]['title']);
        $this->get($help[0]['url'])->assertOk()->assertSee('I cannot sign in');
    }

    public function test_a_published_process_is_offered_for_adoption_to_a_member(): void
    {
        $template = ProcessTemplate::query()->firstOrFail();
        $template->forceFill(['status' => ProcessTemplate::PUBLISHED])->save();

        $results = $this->ask($template->title)['results'];
        $process = array_values(array_filter($results, fn (array $r): bool => $r['kind'] === 'process'));

        $this->assertNotEmpty($process);
        $this->assertSame($template->title, $process[0]['title']);
        $this->assertSame(route('business.processes.template', [$this->team, $template]), $process[0]['url']);
    }

    public function test_a_process_still_in_review_is_never_offered(): void
    {
        $template = ProcessTemplate::query()->where('status', '!=', ProcessTemplate::PUBLISHED)->firstOrFail();

        $titles = array_column($this->ask($template->title)['results'], 'title');

        $this->assertNotContains($template->title, $titles);
    }

    public function test_the_page_the_person_is_on_is_marked_and_not_explained_as_a_journey(): void
    {
        $here = route('business.processes.mine', $this->team);
        $top = collect($this->ask('my steps', $this->member, $here)['results'])->firstWhere('title', 'My steps');

        $this->assertNotNull($top);
        $this->assertTrue($top['here']);
        $this->assertSame('You are on this page', $top['action']);
    }

    public function test_something_infodot_does_not_have_finds_nothing_and_offers_the_help_centre(): void
    {
        $answer = $this->ask('teleport my warehouse to the moon');

        $this->assertFalse($answer['found']);
        $this->assertSame([], $answer['results']);
        $this->assertSame(route('help'), $answer['help']['centre']);
    }

    public function test_every_link_it_gives_is_an_address_inside_infodot(): void
    {
        foreach (['invoice', 'employee', 'profile', 'sign in', 'tasks', 'documents', 'notifications', 'points'] as $question) {
            foreach ($this->ask($question)['results'] as $result) {
                $this->assertStringStartsWith(rtrim((string) config('app.url'), '/'), $result['url'], "{$question}: {$result['url']}");
            }
        }
    }
}
