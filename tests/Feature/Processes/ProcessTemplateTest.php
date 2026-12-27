<?php

namespace Tests\Feature\Processes;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessVersion;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Knowledge to execution, Phase 2 acceptance: templates arrive unpublished and nobody sees one before a reviewer other than its drafter
 * publishes it; every published template names its sources; using a template copies it into a draft the business owns, and editing and
 * approving that copy never changes the template (nor does correcting the template change the copy).
 */
class ProcessTemplateTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private User $owner;

    private User $manager;

    private User $member;

    private User $library;

    private User $moderator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);

        foreach (['manager', 'member'] as $role) {
            $this->{$role} = User::factory()->create(['current_team_id' => $this->team->id]);
            $this->team->users()->attach($this->{$role}, ['role' => $role]);
        }

        $this->library = User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        $this->moderator = User::factory()->create();
        $this->moderator->forceFill(['is_moderator' => true, 'two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();
    }

    private function loadBatchOne(): int
    {
        $added = 0;
        foreach ((array) glob(database_path('processes/templates_batch1_*.php')) as $path) {
            $added += TemplateDrafts::load((string) $path);
        }

        return $added;
    }

    private function template(string $slug = 'invoicing-and-following-up'): ProcessTemplate
    {
        $this->loadBatchOne();

        return ProcessTemplate::where('slug', $slug)->firstOrFail();
    }

    private function published(string $slug = 'invoicing-and-following-up'): ProcessTemplate
    {
        $template = $this->template($slug);
        $this->actingAs($this->moderator)->post(route('process-templates.review.publish', $template))->assertRedirect(route('process-templates.review'));

        return $template->fresh();
    }

    public function test_the_first_batch_loads_into_the_review_queue_once_and_never_overwrites_a_correction(): void
    {
        $this->assertSame(12, $this->loadBatchOne());
        $this->assertSame(12, ProcessTemplate::where('status', ProcessTemplate::IN_REVIEW)->where('drafted_by_user_id', $this->library->id)->count());

        $template = ProcessTemplate::where('slug', 'monthly-stock-count')->firstOrFail();
        $template->forceFill(['title' => 'Corrected by a reviewer'])->save();

        $this->assertSame(0, $this->loadBatchOne());
        $this->assertSame('Corrected by a reviewer', $template->fresh()->title);
    }

    /** The drafts are held to what the review queue and the process editor accept, and to the house writing rules. */
    public function test_every_drafted_template_fits_the_rules(): void
    {
        $this->loadBatchOne();
        $tools = ['Dot.Tasks', 'Dot.Files', 'Dot.Finance', 'Dot.HR', 'Dot.Forms', 'Dot.Sheet'];

        foreach (ProcessTemplate::all() as $t) {
            $this->assertArrayHasKey($t->function, ProcessTemplate::FUNCTIONS, $t->slug);
            $this->assertArrayHasKey($t->maturity, ProcessTemplate::MATURITY, $t->slug);
            $this->assertContains($t->review_months, [3, 6, 12, 24], $t->slug);
            $this->assertLessThanOrEqual(400, mb_strlen($t->summary), $t->slug);
            $this->assertNotEmpty(collect($t->sourceLinks())->whereNotNull('url'), $t->slug.' has no source address');
            $this->assertGreaterThanOrEqual(4, count($t->steps), $t->slug);
            $this->assertLessThanOrEqual(10, count($t->steps), $t->slug);

            foreach ($t->steps as $s) {
                $this->assertLessThanOrEqual(160, mb_strlen($s['title']), $t->slug);
                $this->assertLessThanOrEqual(2000, mb_strlen((string) $s['instructions']), $t->slug);
                $this->assertLessThanOrEqual(500, mb_strlen((string) $s['needs']), $t->slug);
                $this->assertContains($s['role'], [null, 'owner', 'admin', 'manager', 'member'], $t->slug);
                $this->assertTrue($s['due_days'] === null || ($s['due_days'] >= 0 && $s['due_days'] <= 365), $t->slug);
            }

            preg_match_all('/Dot\.[A-Z][A-Za-z]+/', (string) $t->dot_tools, $named);
            $this->assertEmpty(array_diff($named[0], $tools), $t->slug.' names a platform outside the list');

            $words = json_encode($t->only(['title', 'summary', 'purpose', 'trigger', 'involved', 'resources', 'documents', 'dot_tools', 'expected_outcome', 'measures', 'steps']), JSON_UNESCAPED_UNICODE);
            $this->assertDoesNotMatchRegularExpression('/[\x{2013}\x{2014}]/u', $words, $t->slug.' has a dash');
            $this->assertDoesNotMatchRegularExpression('/\b(crucial|seamless|robust|leverage|streamline|empower|journey|unlock|delve)\b/i', $words, $t->slug);
            $this->assertDoesNotMatchRegularExpression('/\bautomatic(ally)?\b/i', (string) $t->dot_tools, $t->slug);
        }
    }

    public function test_an_unpublished_template_is_invisible_to_a_business(): void
    {
        $template = $this->template();

        $this->actingAs($this->owner)->get(route('business.processes.templates', $this->team))->assertOk()->assertDontSee($template->title)->assertSee('No templates yet');
        $this->actingAs($this->owner)->get(route('business.processes.template', [$this->team, $template]))->assertNotFound();
        $this->actingAs($this->owner)->post(route('business.processes.template.use', [$this->team, $template]))->assertNotFound();
        $this->assertSame(0, BusinessProcess::count());
    }

    public function test_only_a_reviewer_other_than_the_drafter_publishes_and_editing_takes_it_back_to_review(): void
    {
        $template = $this->template();

        $this->actingAs($this->owner)->get(route('process-templates.review'))->assertNotFound();
        $this->actingAs($this->owner)->post(route('process-templates.review.publish', $template))->assertNotFound();

        // A moderator never publishes a template they drafted themselves.
        $template->forceFill(['drafted_by_user_id' => $this->moderator->id])->save();
        $this->actingAs($this->moderator)->post(route('process-templates.review.publish', $template))->assertSessionHasErrors('template');
        $this->assertSame(ProcessTemplate::IN_REVIEW, $template->fresh()->status);
        $template->forceFill(['drafted_by_user_id' => $this->library->id])->save();

        $this->actingAs($this->moderator)->get(route('process-templates.review'))->assertOk()->assertSee($template->title);
        $this->actingAs($this->moderator)->get(route('process-templates.review.edit', $template))->assertOk();
        $this->actingAs($this->moderator)->post(route('process-templates.review.publish', $template), ['note' => 'Checked against the sources.'])->assertRedirect();
        $template->refresh();
        $this->assertSame(ProcessTemplate::PUBLISHED, $template->status);
        $this->assertSame($this->moderator->id, (int) $template->reviewed_by_user_id);

        $form = $template->only(['title', 'function', 'stage', 'summary', 'review_months', 'steps', 'platforms', 'indicators', ...array_keys(ProcessTemplate::SECTIONS)]);
        $form['title'] = 'Invoicing and chasing payment';
        $this->actingAs($this->moderator)->post(route('process-templates.review.update', $template), $form)->assertRedirect(route('process-templates.review.edit', $template));
        $template->refresh();
        $this->assertSame(ProcessTemplate::IN_REVIEW, $template->status);
        $this->assertSame(2, $template->version);
        $this->actingAs($this->owner)->get(route('business.processes.template', [$this->team, $template]))->assertNotFound();
    }

    public function test_publish_all_publishes_only_the_waiting_templates_on_the_page_under_the_same_rules(): void
    {
        $this->loadBatchOne();
        $waiting = ProcessTemplate::where('status', ProcessTemplate::IN_REVIEW)->orderBy('id')->get();
        $noSource = $waiting[0];
        $noSource->forceFill(['sources' => 'A book on the shelf'])->save();
        $lateArrival = $waiting[1];
        $ids = $waiting->except([$lateArrival->id])->pluck('id')->all();

        $this->actingAs($this->owner)->post(route('process-templates.review.publish-all'), ['ids' => $ids])->assertNotFound();
        $this->assertSame(12, ProcessTemplate::where('status', ProcessTemplate::IN_REVIEW)->count());

        $this->actingAs($this->moderator)->get(route('process-templates.review'))->assertOk()->assertSee('Publish all 12 waiting');
        $this->actingAs($this->moderator)->post(route('process-templates.review.publish-all'), ['ids' => $ids, 'note' => 'Published together.'])
            ->assertRedirect(route('process-templates.review'))
            ->assertSessionHas('status', fn (string $s) => str_starts_with($s, '10 templates are published.') && str_contains($s, $noSource->title));

        $this->assertSame(10, ProcessTemplate::where('status', ProcessTemplate::PUBLISHED)->where('reviewed_by_user_id', $this->moderator->id)->count());
        $this->assertSame(ProcessTemplate::IN_REVIEW, $noSource->fresh()->status);
        $this->assertSame(ProcessTemplate::IN_REVIEW, $lateArrival->fresh()->status);
        $this->actingAs($this->moderator)->get(route('process-templates.review'))->assertSee('Publish all 2 waiting');

        $lateArrival->forceFill(['drafted_by_user_id' => $this->moderator->id])->save();
        $this->actingAs($this->moderator)->post(route('process-templates.review.publish-all'), ['ids' => [$lateArrival->id]])->assertRedirect();
        $this->assertSame(ProcessTemplate::IN_REVIEW, $lateArrival->fresh()->status);
    }

    public function test_the_official_account_publishes_the_library_it_drafted(): void
    {
        $template = $this->template();
        $this->assertSame($this->library->id, (int) $template->drafted_by_user_id);

        // Without the moderator role and two-factor it reviews nothing, like anyone else.
        $this->actingAs($this->library)->post(route('process-templates.review.publish', $template))->assertNotFound();

        $this->library->forceFill(['is_moderator' => true, 'two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($this->library)->get(route('process-templates.review'))->assertOk()->assertSee('Templates without a source address stay here.');
        $this->actingAs($this->library)->post(route('process-templates.review.publish-all'), ['ids' => [$template->id]])->assertRedirect();
        $this->assertSame(ProcessTemplate::PUBLISHED, $template->fresh()->status);
        $this->assertSame($this->library->id, (int) $template->fresh()->reviewed_by_user_id);
    }

    public function test_a_template_without_a_source_address_is_never_published(): void
    {
        $template = $this->template();
        $template->forceFill(['sources' => 'A book on the shelf'])->save();

        $this->actingAs($this->moderator)->post(route('process-templates.review.publish', $template))->assertSessionHasErrors('template');
        $this->assertSame(ProcessTemplate::IN_REVIEW, $template->fresh()->status);
    }

    public function test_using_a_template_makes_a_draft_the_business_owns_and_never_changes_the_template(): void
    {
        $template = $this->published();
        $before = $template->only(['title', 'summary', 'steps', 'version', 'status']);

        $this->actingAs($this->member)->get(route('business.processes.template', [$this->team, $template]))->assertOk()->assertSee($template->title)->assertDontSee('Use this template');
        $this->actingAs($this->member)->post(route('business.processes.template.use', [$this->team, $template]))->assertForbidden();

        $this->actingAs($this->manager)->get(route('business.processes.templates', $this->team))->assertOk()->assertSee($template->title);
        $this->actingAs($this->manager)->get(route('business.processes.template', [$this->team, $template]))->assertOk()->assertSee('Use this template');
        $response = $this->actingAs($this->manager)->post(route('business.processes.template.use', [$this->team, $template]));

        $process = BusinessProcess::firstOrFail();
        $response->assertRedirect(route('business.processes.draft', [$this->team, $process]));
        $this->assertSame('template', $process->source);
        $this->assertSame($template->id, (int) $process->source_template_id);
        $this->assertSame(1, (int) $process->source_template_version);
        $this->assertSame(BusinessProcess::DRAFT, $process->status);
        $this->assertSame('Finance and accounting', $process->category);
        $this->assertSame(12, (int) $process->review_months);
        $draft = BusinessProcessVersion::draftOf($process);
        $this->assertSame($template->steps, $draft->steps);
        $this->assertDatabaseHas('business_process_events', ['process_id' => $process->id, 'action' => 'created_from_template']);

        // The business makes the copy its own and approves it.
        $steps = $draft->steps;
        $steps[0]['title'] = 'Check the customer the way we do it';
        array_pop($steps);
        $this->actingAs($this->manager)->post(route('business.processes.draft.save', [$this->team, $process]), ['name' => 'Our invoicing', 'steps' => $steps])->assertRedirect();
        $this->actingAs($this->owner)->post(route('business.processes.draft.approve', [$this->team, $process]))->assertRedirect();
        $this->assertSame(BusinessProcess::APPROVED, $process->fresh()->status);
        $this->actingAs($this->owner)->get(route('business.processes.show', [$this->team, $process]))->assertOk()->assertSee('Copied from the template');

        $this->assertSame($before, $template->fresh()->only(['title', 'summary', 'steps', 'version', 'status']));

        // A later correction to the template does not reach the business's process either.
        $template->forceFill(['steps' => [['title' => 'Something else', 'instructions' => null, 'needs' => null, 'role' => null, 'due_days' => null, 'approval' => false]]])->save();
        $this->assertSame('Check the customer the way we do it', $process->fresh()->currentVersion->steps[0]['title']);
    }

    public function test_outsiders_and_personal_workspaces_get_nothing(): void
    {
        $template = $this->published();
        $outsider = User::factory()->create();
        $personal = Team::factory()->create(['user_id' => $outsider->id, 'personal_team' => true]);

        $this->actingAs($outsider)->get(route('business.processes.templates', $this->team))->assertNotFound();
        $this->actingAs($outsider)->get(route('business.processes.template', [$this->team, $template]))->assertNotFound();
        $this->actingAs($outsider)->post(route('business.processes.template.use', [$this->team, $template]))->assertNotFound();
        $this->actingAs($outsider)->get(route('business.processes.templates', $personal))->assertNotFound();
        $this->assertSame(0, BusinessProcess::count());
    }

    public function test_the_library_filters_by_area_and_stage(): void
    {
        $this->published('invoicing-and-following-up');
        $this->published('monthly-stock-count');

        $this->actingAs($this->owner)->get(route('business.processes.templates', $this->team))
            ->assertOk()->assertSee('Where most businesses start')->assertSee('Invoicing and following up on payment')->assertSee('Monthly stock count');
        $this->actingAs($this->owner)->get(route('business.processes.templates', [$this->team, 'area' => 'inventory']))
            ->assertOk()->assertDontSee('Invoicing and following up on payment')->assertSee('Monthly stock count');
        $this->actingAs($this->owner)->get(route('business.processes.templates', [$this->team, 'area' => 'inventory', 'stage' => 'getting_started']))
            ->assertOk()->assertSee('No template matches both choices');
        $this->actingAs($this->owner)->get(route('business.processes.templates', [$this->team, 'area' => 'nonsense']))->assertSessionHasErrors('area');
    }
}
