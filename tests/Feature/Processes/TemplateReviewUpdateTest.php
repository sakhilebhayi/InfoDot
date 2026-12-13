<?php

namespace Tests\Feature\Processes;

use App\Models\ProcessTemplate;
use App\Models\User;
use App\Support\Processes\ProcessShape;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Refactoring Phase 4c: what a reviewer's save of a process template does, pinned before TemplateReviewController::update()
 * is broken into steps. Which steps are kept, how each field is cleaned, and the words shown after the save.
 */
class TemplateReviewUpdateTest extends TestCase
{
    use RefreshDatabase;

    private User $moderator;

    private ProcessTemplate $template;

    protected function setUp(): void
    {
        parent::setUp();
        $library = User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        $this->moderator = User::factory()->create();
        $this->moderator->forceFill(['is_moderator' => true, 'two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();

        foreach ((array) glob(database_path('processes/templates_batch1_*.php')) as $path) {
            TemplateDrafts::load((string) $path);
        }
        $this->template = ProcessTemplate::where('status', ProcessTemplate::IN_REVIEW)->orderBy('id')->firstOrFail();
        $this->template->forceFill(['drafted_by_user_id' => $library->id])->save();
    }

    /** @return array<string, mixed> */
    private function form(): array
    {
        $form = $this->template->fresh()->only(['title', 'function', 'stage', 'summary', 'review_months', 'steps', 'platforms', 'indicators', 'dot_tools', 'sources', ...array_keys(ProcessTemplate::SECTIONS)]);
        $form['journey_level'] = $this->template->fresh()->journey_level;

        return $form;
    }

    /** @param array<string, mixed> $form */
    private function save(array $form): TestResponse
    {
        return $this->actingAs($this->moderator)->post(route('process-templates.review.update', $this->template), $form);
    }

    public function test_an_unchanged_form_says_no_changes_and_a_real_edit_names_the_new_version(): void
    {
        $this->save($this->form())->assertRedirect(route('process-templates.review.edit', $this->template))->assertSessionHas('status', 'No changes.');
        $this->assertSame(1, $this->template->fresh()->version);

        $form = $this->form();
        $form['title'] = 'Invoicing and chasing payment';
        $this->save($form)->assertSessionHas('status', 'Saved as version 2. It is waiting for review.');
    }

    public function test_a_level_change_alone_says_moved_and_with_an_edit_says_saved(): void
    {
        $levels = array_keys(ProcessShape::JOURNEY_LEVELS);
        $current = $this->template->journey_level;
        $other = collect($levels)->first(fn ($l) => $l !== $current);

        $form = $this->form();
        $form['journey_level'] = $other;
        $this->save($form)->assertSessionHas('status', 'Moved to level '.$this->template->fresh()->journeyLevelName().'.');
        $this->assertSame(1, $this->template->fresh()->version);

        $form = $this->form();
        $form['journey_level'] = $current ?? $levels[0];
        $form['summary'] = 'A changed summary.';
        $this->save($form)->assertSessionHas('status', 'Saved as version 2. It is waiting for review.');
    }

    public function test_removed_and_empty_steps_are_dropped_and_each_step_is_cleaned(): void
    {
        $form = $this->form();
        $form['steps'] = [
            ['title' => '  Send the invoice  ', 'instructions' => '   ', 'needs' => ' The quote ', 'role' => 'manager', 'due_days' => '', 'approval' => '1'],
            ['title' => 'Removed step', 'instructions' => 'x', 'remove' => '1'],
            ['title' => '  ', 'instructions' => ''],
            ['title' => 'Chase payment', 'instructions' => ' Call them. ', 'role' => '', 'due_days' => '7'],
        ];
        $form['dot_tools'] = '   ';

        $this->save($form)->assertSessionHasNoErrors();
        $template = $this->template->fresh();

        $this->assertCount(2, $template->steps);
        $this->assertSame('Send the invoice', $template->steps[0]['title']);
        $this->assertNull($template->steps[0]['instructions']);
        $this->assertSame('The quote', $template->steps[0]['needs']);
        $this->assertSame('manager', $template->steps[0]['role']);
        $this->assertNull($template->steps[0]['due_days']);
        $this->assertTrue($template->steps[0]['approval']);
        $this->assertSame('Chase payment', $template->steps[1]['title']);
        $this->assertSame('Call them.', $template->steps[1]['instructions']);
        $this->assertNull($template->steps[1]['role']);
        $this->assertSame(7, $template->steps[1]['due_days']);
        $this->assertFalse($template->steps[1]['approval']);
        $this->assertNull($template->dot_tools);
    }

    public function test_a_step_with_instructions_but_no_title_is_kept_and_refused(): void
    {
        $form = $this->form();
        $form['steps'] = [['title' => '', 'instructions' => 'Something to do']];

        $this->save($form)->assertSessionHasErrors(['steps.0.title' => 'Every step needs a title.']);
    }

    public function test_an_unknown_role_is_refused(): void
    {
        $form = $this->form();
        $form['steps'] = [['title' => 'Send the invoice', 'role' => 'nobody-role']];

        $this->save($form)->assertSessionHasErrors('steps.0.role');
        $this->assertSame(1, $this->template->fresh()->version);
    }

    public function test_all_blank_steps_mean_no_steps(): void
    {
        $form = $this->form();
        $form['steps'] = [['title' => ' ', 'instructions' => ' '], ['title' => 'x', 'remove' => '1']];

        $this->save($form)->assertSessionHasErrors(['steps' => 'A template needs at least one step.']);
        $this->assertSame(1, $this->template->fresh()->version);
    }

    public function test_the_older_maturity_follows_the_stage_and_blank_sections_are_null(): void
    {
        $shape = ProcessShape::class;
        $stage = collect(array_keys($shape::STAGES))->first(fn ($s) => $s !== $this->template->stage);
        $section = array_keys(ProcessTemplate::SECTIONS)[0];

        $form = $this->form();
        $form['stage'] = $stage;
        $form[$section] = '   ';
        $this->save($form)->assertSessionHasNoErrors();

        $template = $this->template->fresh();
        $this->assertSame((string) array_search($stage, $shape::STAGE_OF_MATURITY, true), $template->maturity);
        $this->assertNull($template->{$section});
    }

    public function test_someone_who_is_not_a_reviewer_gets_a_404_before_anything_is_checked(): void
    {
        $this->actingAs(User::factory()->create())->post(route('process-templates.review.update', $this->template), ['steps' => []])->assertNotFound();
    }

    /** Owner decision 2026-12-12: publish, publish all and withdraw answer a non-reviewer with "not found" before reading the form. */
    public function test_publish_publish_all_and_withdraw_check_the_reviewer_before_the_form(): void
    {
        $plain = User::factory()->create();

        $this->actingAs($plain)->post(route('process-templates.review.publish', $this->template), ['note' => str_repeat('a', 1001)])->assertNotFound();
        $this->actingAs($plain)->post(route('process-templates.review.withdraw', $this->template), ['note' => 'ab'])->assertNotFound();
        $this->actingAs($plain)->post(route('process-templates.review.publish-all'), [])->assertNotFound();
        $this->assertSame(ProcessTemplate::IN_REVIEW, $this->template->fresh()->status);
    }
}
