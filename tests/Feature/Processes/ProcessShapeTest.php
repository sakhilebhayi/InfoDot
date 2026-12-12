<?php

namespace Tests\Feature\Processes;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessVersion;
use App\Models\ProcessRun;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

/**
 * Business journey, Phase A acceptance: every process and template carries the full shape (the brief's 17 fields), each step belongs to a
 * level (Essential, Structured or Advanced) and a process shows and runs only the steps up to the level the business chose. Moving to
 * another level is a new draft, never an edit of an approved version. Adopting a template copies every section. Templates carry a
 * lifecycle stage (Start, Manage, Grow).
 */
class ProcessShapeTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private User $owner;

    private User $manager;

    private User $moderator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        $this->manager = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($this->manager, ['role' => 'manager']);

        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        $this->moderator = User::factory()->create();
        $this->moderator->forceFill(['is_moderator' => true, 'two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();
    }

    /** @return array<string, mixed> */
    private function form(array $over = []): array
    {
        return array_merge([
            'name' => 'Paying suppliers',
            'purpose' => 'So suppliers are paid on time and only for what arrived.',
            'expected_outcome' => 'Every approved invoice paid by its due date.',
            'trigger' => 'A supplier invoice arrives',
            'prerequisites' => 'A business bank account with online banking.',
            'required_information' => 'The invoice, the order it belongs to, the delivery note.',
            'resources' => 'Online banking, the order file.',
            'involved' => 'Whoever orders, the owner who pays.',
            'documents' => 'Order form, proof of payment.',
            'duration' => 'About a week from invoice to payment',
            'measures' => 'Invoices paid late each month.',
            'common_mistakes' => 'Paying an invoice twice.',
            'completion_criteria' => 'The payment shows on the bank statement and the invoice is filed.',
            'platforms' => ['finance', 'files'],
            'level' => 'essential',
            'steps' => [
                ['title' => 'Match the invoice to the order', 'role' => 'member', 'level' => 'essential', 'approval' => '0'],
                ['title' => 'Check the delivery note', 'role' => 'member', 'level' => 'structured', 'approval' => '0'],
                ['title' => 'Second person signs off large payments', 'role' => 'admin', 'level' => 'advanced', 'approval' => '1'],
                ['title' => 'Pay and file the proof', 'role' => 'owner', 'level' => 'essential', 'approval' => '0'],
            ],
        ], $over);
    }

    private function approved(array $over = []): BusinessProcess
    {
        $this->actingAs($this->manager)->post(route('business.processes.store', $this->team), $this->form($over))->assertRedirect();
        $process = BusinessProcess::latest('id')->firstOrFail();
        $this->actingAs($this->owner)->post(route('business.processes.draft.approve', [$this->team, $process]))->assertRedirect();

        return $process->fresh();
    }

    public function test_every_section_is_saved_and_shown_on_the_process(): void
    {
        $version = $this->approved()->currentVersion;

        foreach (['prerequisites', 'required_information', 'resources', 'involved', 'documents', 'duration', 'common_mistakes', 'completion_criteria'] as $field) {
            $this->assertSame($this->form()[$field], $version->{$field}, $field);
        }
        $this->assertSame(['files', 'finance'], $version->platforms, 'kept in the registry order');

        $this->actingAs($this->owner)->get(route('business.processes.show', [$this->team, $version->process]))
            ->assertOk()
            ->assertSee('Before you start')->assertSee('A business bank account with online banking.')
            ->assertSee('Common mistakes')->assertSee('Paying an invoice twice.')
            ->assertSee('When it is complete')->assertSee('About a week from invoice to payment')
            ->assertSee('Dot.Finance');
    }

    public function test_a_platform_that_is_not_in_the_registry_is_refused(): void
    {
        $this->actingAs($this->manager)->post(route('business.processes.store', $this->team), $this->form(['platforms' => ['not-a-platform']]))
            ->assertSessionHasErrors('platforms.0');
    }

    public function test_the_process_shows_and_runs_only_the_steps_up_to_its_level(): void
    {
        $process = $this->approved();
        $this->assertSame(['Match the invoice to the order', 'Pay and file the proof'], array_column($process->currentVersion->stepsForLevel(), 'title'));

        $this->actingAs($this->owner)->get(route('business.processes.show', [$this->team, $process]))
            ->assertOk()->assertSee('2 steps')->assertDontSee('Check the delivery note');

        $this->actingAs($this->owner)->post(route('business.processes.runs.start', [$this->team, $process]), ['assignees' => [1 => $this->owner->id]])->assertRedirect();
        $run = ProcessRun::firstOrFail();
        $this->assertSame(['Match the invoice to the order', 'Pay and file the proof'], $run->steps()->orderBy('position')->pluck('title')->all());
        $this->assertSame($this->owner->id, $run->steps()->where('position', 2)->value('assignee_id'));
    }

    public function test_moving_up_a_level_is_a_new_draft_and_the_approved_version_never_changes(): void
    {
        $process = $this->approved();
        $first = $process->currentVersion;

        $this->actingAs($this->owner)->post(route('business.processes.draft.start', [$this->team, $process]))->assertRedirect();
        $draft = BusinessProcessVersion::draftOf($process);
        $this->assertSame('essential', $draft->level);
        $this->assertSame($first->prerequisites, $draft->prerequisites, 'a new version starts as a copy of every section');

        $this->actingAs($this->owner)->post(route('business.processes.draft.save', [$this->team, $process]), $this->form(['level' => 'advanced']))->assertRedirect();
        $this->actingAs($this->owner)->post(route('business.processes.draft.approve', [$this->team, $process]))->assertRedirect();

        $this->assertCount(4, $process->fresh()->currentVersion->stepsForLevel());
        $this->assertSame('essential', $first->fresh()->level);

        $this->expectException(LogicException::class);
        $first->fresh()->update(['common_mistakes' => 'Rewritten after approval']);
    }

    public function test_a_step_without_a_level_counts_as_essential(): void
    {
        $version = new BusinessProcessVersion(['level' => 'essential', 'steps' => [['title' => 'Old step', 'approval' => false]]]);

        $this->assertSame(['Old step'], array_column($version->stepsForLevel(), 'title'));
    }

    public function test_adopting_a_template_copies_every_section_and_the_chosen_level(): void
    {
        foreach ((array) glob(database_path('processes/templates_batch1_*.php')) as $path) {
            TemplateDrafts::load((string) $path);
        }
        $template = ProcessTemplate::where('slug', 'invoicing-and-following-up')->firstOrFail();
        $this->actingAs($this->moderator)->post(route('process-templates.review.publish', $template))->assertRedirect();
        $template->refresh();

        $this->actingAs($this->manager)->post(route('business.processes.template.use', [$this->team, $template]), ['level' => 'structured'])->assertRedirect();
        $version = BusinessProcess::firstOrFail()->versions()->firstOrFail();

        $this->assertSame('structured', $version->level);
        foreach (['purpose', 'trigger', 'prerequisites', 'required_information', 'resources', 'involved', 'documents', 'duration', 'measures', 'common_mistakes', 'completion_criteria', 'expected_outcome'] as $field) {
            $this->assertNotNull($template->{$field}, "the template fills $field");
            $this->assertSame($template->{$field}, $version->{$field}, $field);
        }
        $this->assertSame($template->platforms, $version->platforms);
        $this->assertSame(array_column($template->steps, 'level'), array_column($version->steps, 'level'));
    }

    public function test_every_template_in_the_first_batch_has_the_full_shape_a_stage_and_levelled_steps(): void
    {
        foreach ((array) glob(database_path('processes/templates_batch1_*.php')) as $path) {
            TemplateDrafts::load((string) $path);
        }

        $this->assertSame(12, ProcessTemplate::count());
        foreach (ProcessTemplate::all() as $t) {
            $this->assertContains($t->stage, array_keys(ProcessTemplate::STAGES), $t->slug);
            foreach (['prerequisites', 'required_information', 'duration', 'common_mistakes', 'completion_criteria'] as $field) {
                $this->assertNotEmpty($t->{$field}, "$t->slug: $field");
            }
            $this->assertNotEmpty($t->platforms, "$t->slug: platforms");
            $levels = array_column($t->steps, 'level');
            $this->assertCount(count($t->steps), $levels, "$t->slug: every step has a level");
            $this->assertContains('essential', $levels, "$t->slug: at least one essential step");
        }
    }

    public function test_filling_the_shape_touches_only_first_drafts_and_only_their_empty_sections(): void
    {
        $files = (array) glob(database_path('processes/templates_batch1_*.php'));
        foreach ($files as $path) {
            TemplateDrafts::load((string) $path);
        }

        // As a template loaded before Phase A: no shape, steps without levels.
        $bare = fn () => ['stage' => null, 'prerequisites' => null, 'common_mistakes' => null, 'platforms' => null, 'indicators' => null];
        ProcessTemplate::query()->each(fn (ProcessTemplate $t) => $t->forceFill([...$bare(), 'steps' => array_map(fn ($s) => array_diff_key($s, ['level' => 1]), $t->steps)])->save());
        $draft = ProcessTemplate::where('slug', 'invoicing-and-following-up')->firstOrFail();
        $draft->forceFill(['common_mistakes' => 'Written by a person before the fill.'])->save();
        $reviewed = ProcessTemplate::where('slug', 'monthly-stock-count')->firstOrFail();
        $reviewed->forceFill(['status' => ProcessTemplate::PUBLISHED, 'reviewed_at' => now()])->save();

        $filled = 0;
        foreach ($files as $path) {
            $filled += TemplateDrafts::fill((string) $path);
        }

        $this->assertSame(11, $filled);
        $draft->refresh();
        $this->assertNotNull($draft->prerequisites);
        $this->assertSame('Written by a person before the fill.', $draft->common_mistakes, 'a section already written is kept');
        $this->assertSame('s', substr((string) $draft->steps[0]['level'], 0, 1));
        $this->assertSame('start', $draft->stage);

        $reviewed->refresh();
        $this->assertNull($reviewed->prerequisites, 'a reviewed template is left exactly as it is');
        $this->assertArrayNotHasKey('level', $reviewed->steps[0]);
    }

    public function test_the_library_filters_by_lifecycle_stage(): void
    {
        foreach ((array) glob(database_path('processes/templates_batch1_*.php')) as $path) {
            TemplateDrafts::load((string) $path);
        }
        ProcessTemplate::query()->update(['status' => ProcessTemplate::PUBLISHED]);
        $start = ProcessTemplate::where('stage', 'start')->firstOrFail();
        $manage = ProcessTemplate::where('stage', 'manage')->firstOrFail();

        $this->actingAs($this->owner)->get(route('business.processes.templates', $this->team).'?stage=start')
            ->assertOk()->assertSee($start->title)->assertDontSee($manage->title);
    }

    public function test_a_moderator_edits_the_new_sections_and_step_levels(): void
    {
        foreach ((array) glob(database_path('processes/templates_batch1_*.php')) as $path) {
            TemplateDrafts::load((string) $path);
        }
        $template = ProcessTemplate::where('slug', 'invoicing-and-following-up')->firstOrFail();

        $this->actingAs($this->moderator)->get(route('process-templates.review.edit', $template))->assertOk()->assertSee('Common mistakes');

        $data = array_merge($template->only(['title', 'function', 'summary', 'purpose', 'trigger', 'involved', 'resources', 'documents', 'dot_tools', 'expected_outcome', 'measures', 'sources', 'review_months', 'prerequisites', 'required_information', 'duration', 'completion_criteria']), [
            'stage' => 'manage',
            'common_mistakes' => 'Sending the invoice without an order number.',
            'platforms' => ['finance'],
            'steps' => array_map(fn ($s) => [...$s, 'level' => 'structured', 'approval' => $s['approval'] ? '1' : '0'], $template->steps),
        ]);
        $data['steps'][0]['level'] = 'essential';

        $this->actingAs($this->moderator)->post(route('process-templates.review.update', $template), $data)->assertRedirect();
        $template->refresh();

        $this->assertSame('Sending the invoice without an order number.', $template->common_mistakes);
        $this->assertSame('manage', $template->stage);
        $this->assertSame(['finance'], $template->platforms);
        $this->assertSame('essential', $template->steps[0]['level']);
        $this->assertSame('structured', $template->steps[1]['level']);
    }
}
