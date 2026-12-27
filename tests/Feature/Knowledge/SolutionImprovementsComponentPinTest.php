<?php

namespace Tests\Feature\Knowledge;

use App\Livewire\SolutionImprovements;
use App\Models\SolutionImprovement;
use App\Models\Solutions;
use App\Models\SolutionVersion;
use App\Models\Steps;
use App\Models\User;
use App\Services\Knowledge\ImprovementService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Refactoring Phase 4i: pins the SolutionImprovements Livewire component as it behaves today (render scoping, propose
 * validation and reset, approve, reject, clarify, revise, and the solution-scoped lookup), so that folding the empty
 * form array into one constant cannot change anything a person sees or sends.
 */
class SolutionImprovementsComponentPinTest extends TestCase
{
    use RefreshDatabase;

    private const EMPTY_FORM = ['target' => 'description', 'step_id' => '', 'heading' => '', 'body' => '', 'rationale' => ''];

    private User $author;

    private Solutions $solution;

    private Steps $firstStep;

    private Steps $secondStep;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Mail::fake();

        $this->author = User::factory()->withPersonalTeam()->create();
        $this->solution = $this->makeSolution($this->author, Solutions::VISIBILITY_PUBLIC);

        $this->firstStep = $this->makeStep($this->solution, 'Open the statement', 'Download last week.');
        $this->secondStep = $this->makeStep($this->solution, 'Tick the lines', 'Match each line to a receipt.');
    }

    private function makeSolution(User $owner, string $visibility): Solutions
    {
        $solution = new Solutions;
        $solution->forceFill([
            'user_id' => $owner->id, 'team_id' => $owner->current_team_id, 'visibility' => $visibility,
            'solution_title' => 'Reconcile the bank weekly', 'solution_description' => 'Do it every Monday morning.',
            'tags' => 'money', 'duration' => 1, 'duration_type' => 'hours', 'steps' => 2,
        ])->save();

        return $solution;
    }

    private function makeStep(Solutions $solution, string $heading, string $body): Steps
    {
        $step = new Steps;
        $step->forceFill(['user_id' => $solution->user_id, 'solution_id' => $solution->id,
            'solution_heading' => $heading, 'solution_body' => $body])->save();

        return $step;
    }

    private function member(): User
    {
        return User::factory()->withPersonalTeam()->create();
    }

    /** A proposal written straight to the table, so the hourly limit never interferes and created_at is chosen. */
    private function makeProposal(User $proposer, ?Solutions $solution = null, array $overrides = []): SolutionImprovement
    {
        $solution ??= $this->solution;
        $improvement = new SolutionImprovement;
        $improvement->forceFill($overrides + [
            'solution_id' => $solution->id,
            'proposer_id' => $proposer->id,
            'target_kind' => 'description',
            'step_id' => null,
            'proposed_heading' => null,
            'proposed_body' => 'Do it every Monday morning, before the post arrives, using the bank export.',
            'rationale' => 'The export removes typing errors and takes half the time.',
            'base_version' => (int) ($solution->version ?? 1),
            'status' => SolutionImprovement::PENDING,
        ])->save();

        return $improvement;
    }

    private function mountFor(User $user)
    {
        return Livewire::actingAs($user)->test(SolutionImprovements::class, ['solutionId' => $this->solution->id]);
    }

    // render

    public function test_a_guest_gets_404(): void
    {
        Livewire::test(SolutionImprovements::class, ['solutionId' => $this->solution->id])->assertStatus(404);
    }

    public function test_a_person_who_cannot_see_a_company_solution_gets_404(): void
    {
        $this->solution->forceFill(['visibility' => Solutions::VISIBILITY_COMPANY])->save();

        $this->mountFor($this->member())->assertStatus(404);
    }

    public function test_the_author_sees_every_proposal_newest_first_capped_at_20(): void
    {
        $proposer = $this->member();
        $other = $this->member();
        $ids = [];
        for ($i = 0; $i < 21; $i++) {
            $ids[] = $this->makeProposal($i % 2 ? $proposer : $other, null, ['created_at' => now()->subMinutes(100 - $i)])->id;
        }

        $proposals = $this->mountFor($this->author)->assertOk()->viewData('proposals');

        $this->assertTrue($this->mountFor($this->author)->viewData('isAuthor'));
        $this->assertSame(array_slice(array_reverse($ids), 0, 20), $proposals->pluck('id')->all());
    }

    public function test_another_signed_in_person_sees_only_their_own_proposals(): void
    {
        $mine = $this->member();
        $theirs = $this->member();
        $a = $this->makeProposal($mine, null, ['created_at' => now()->subMinutes(5)]);
        $this->makeProposal($theirs, null, ['created_at' => now()->subMinutes(4)]);
        $b = $this->makeProposal($mine, null, ['created_at' => now()->subMinutes(3)]);

        $component = $this->mountFor($mine);

        $this->assertFalse($component->viewData('isAuthor'));
        $this->assertSame([$b->id, $a->id], $component->viewData('proposals')->pluck('id')->all());
    }

    public function test_steps_in_id_order_and_versions_newest_first_reach_the_view(): void
    {
        foreach ([1, 3, 2] as $version) {
            SolutionVersion::create([
                'solution_id' => $this->solution->id, 'version' => $version, 'solution_title' => 'T',
                'solution_description' => 'D'.$version, 'steps' => [], 'author_id' => $this->author->id, 'created_at' => now(),
            ]);
        }

        $component = $this->mountFor($this->author);

        $this->assertSame([$this->firstStep->id, $this->secondStep->id], $component->viewData('steps')->pluck('id')->all());
        $this->assertSame([3, 2, 1], $component->viewData('versions')->pluck('version')->map(fn ($v) => (int) $v)->all());
        $this->assertSame($this->solution->id, $component->viewData('solution')->id);
    }

    // propose

    public function test_propose_rejects_a_target_outside_the_list(): void
    {
        $component = $this->mountFor($this->member())
            ->set('form.target', 'title')->set('form.body', 'A long enough body.')->set('form.rationale', 'A long enough reason.')
            ->call('propose')
            ->assertHasErrors(['form.target' => 'in']);

        $this->assertSame(['The selected form.target is invalid.'], $component->errors()->get('form.target'));

        $this->assertSame(0, SolutionImprovement::count());
    }

    public function test_propose_needs_ten_characters_of_proposed_text_and_reason(): void
    {
        $component = $this->mountFor($this->member())
            ->set('proposing', true)
            ->set('form.body', 'short')->set('form.rationale', 'tiny')
            ->call('propose')
            ->assertHasErrors(['form.body' => 'min', 'form.rationale' => 'min']);

        $errors = $component->errors();
        $this->assertSame(['The proposed text must be at least 10 characters.'], $errors->get('form.body'));
        $this->assertSame(['The reason must be at least 10 characters.'], $errors->get('form.rationale'));
        $this->assertSame(0, SolutionImprovement::count());
    }

    public function test_propose_caps_the_heading_at_255(): void
    {
        $component = $this->mountFor($this->member())
            ->set('form.target', 'new-step')->set('form.heading', str_repeat('h', 256))
            ->set('form.body', 'A long enough body.')->set('form.rationale', 'A long enough reason.')
            ->call('propose')
            ->assertHasErrors(['form.heading' => 'max']);

        $this->assertSame(['The heading must not be greater than 255 characters.'], $component->errors()->get('form.heading'));
    }

    public function test_a_refusal_from_the_service_lands_on_form_body(): void
    {
        $this->mountFor($this->member())
            ->set('proposing', true)
            ->set('form.target', 'step')
            ->set('form.body', 'A long enough body.')->set('form.rationale', 'A long enough reason.')
            ->call('propose')
            ->assertHasErrors('form.body')
            ->assertSet('proposing', true)
            ->assertSet('form.body', 'A long enough body.')
            ->assertNotDispatched('improvement-attachments-clear');

        $this->assertSame(0, SolutionImprovement::count());
    }

    public function test_a_refusal_shows_only_the_first_message(): void
    {
        $component = $this->mountFor($this->member())
            ->set('form.target', 'step')
            ->set('form.body', 'A long enough body.')->set('form.rationale', 'A long enough reason.')
            ->call('propose');

        $this->assertSame(['Pick the step this improves.'], $component->errors()->get('form.body'));
    }

    public function test_a_successful_proposal_resets_the_form_and_flashes(): void
    {
        $helper = $this->member();

        $component = $this->mountFor($helper)
            ->set('proposing', true)
            ->set('form.target', 'step')->set('form.step_id', (string) $this->secondStep->id)
            ->set('form.heading', 'Tick and initial')
            ->set('form.body', 'Tick each line and initial the receipt.')
            ->set('form.rationale', 'Initials show who checked it.')
            ->call('propose')
            ->assertHasNoErrors()
            ->assertSet('proposing', false)
            ->assertSet('attachmentsPayload', '')
            ->assertDispatched('improvement-attachments-clear');

        $this->assertSame(self::EMPTY_FORM, $component->get('form'));
        $component->assertSee('Your improvement was sent to the author. Nothing changes unless they approve it.', false);

        $saved = SolutionImprovement::sole();
        $this->assertSame($helper->id, $saved->proposer_id);
        $this->assertSame('step', $saved->target_kind);
        $this->assertSame($this->secondStep->id, $saved->step_id);
        $this->assertSame('Tick and initial', $saved->proposed_heading);
        $this->assertSame('Tick each line and initial the receipt.', $saved->proposed_body);
        $this->assertSame('Initials show who checked it.', $saved->rationale);
    }

    public function test_propose_sends_an_empty_step_id_as_zero(): void
    {
        $helper = $this->member();
        $returned = $this->makeProposal($helper);
        $seen = null;

        $this->mock(ImprovementService::class, function ($mock) use (&$seen, $returned) {
            $mock->shouldReceive('propose')->once()->andReturnUsing(function ($solution, $user, $data) use (&$seen, $returned) {
                $seen = $data;

                return $returned;
            });
        });

        $this->mountFor($helper)
            ->set('form.body', 'A long enough body.')->set('form.rationale', 'A long enough reason.')
            ->call('propose')
            ->assertHasNoErrors();

        $this->assertSame([
            'target_kind' => 'description',
            'step_id' => 0,
            'proposed_heading' => '',
            'proposed_body' => 'A long enough body.',
            'rationale' => 'A long enough reason.',
        ], $seen);
    }

    // approve

    public function test_approve_flashes_on_success(): void
    {
        $proposal = $this->makeProposal($this->member());

        $component = $this->mountFor($this->author)->call('approve', $proposal->id)->assertHasNoErrors();

        $component->assertSee('Approved. The solution is now at a new version, credited to the contributor.', false);
        $this->assertSame(SolutionImprovement::APPROVED, $proposal->fresh()->status);
        $this->assertSame(2, (int) $this->solution->fresh()->version);
    }

    public function test_an_approve_refusal_lands_on_the_decision_key(): void
    {
        $proposal = $this->makeProposal($this->member());
        $this->solution->forceFill(['version' => 3])->save();

        $component = $this->mountFor($this->author)->call('approve', $proposal->id)->assertHasErrors('decision-'.$proposal->id);

        $this->assertSame(
            ['The solution has changed since this was proposed (it is written against version 1, the solution is at 3). Ask the proposer to re-check it, or read it against the current text before approving.'],
            $component->errors()->get('decision-'.$proposal->id),
        );
        $component->assertDontSee('role="status"', false);
        $this->assertSame(SolutionImprovement::PENDING, $proposal->fresh()->status);
    }

    public function test_an_approve_refusal_keeps_only_the_first_message(): void
    {
        $proposal = $this->makeProposal($this->member());
        $this->mock(ImprovementService::class, function ($mock) {
            $mock->shouldReceive('approve')->once()->andThrow(ValidationException::withMessages(['a' => ['First reason.', 'Second reason.'], 'b' => 'Third.']));
        });

        $component = $this->mountFor($this->author)->call('approve', $proposal->id);

        $this->assertSame(['First reason.'], $component->errors()->get('decision-'.$proposal->id));
    }

    public function test_approve_of_a_proposal_on_another_solution_is_not_found(): void
    {
        $elsewhere = $this->makeSolution($this->author, Solutions::VISIBILITY_PUBLIC);
        $foreign = $this->makeProposal($this->member(), $elsewhere);

        $this->expectException(ModelNotFoundException::class);

        $this->mountFor($this->author)->call('approve', $foreign->id);
    }

    // reject

    public function test_reject_passes_the_note_then_drops_it(): void
    {
        $proposal = $this->makeProposal($this->member());
        $keep = $this->makeProposal($this->member());

        $component = $this->mountFor($this->author)
            ->set('notes.'.$proposal->id, 'We standardised on OFX.')
            ->set('notes.'.$keep->id, 'Still thinking.')
            ->call('reject', $proposal->id)
            ->assertHasNoErrors()
            ->assertSet('notes', [$keep->id => 'Still thinking.']);

        $fresh = $proposal->fresh();
        $this->assertSame(SolutionImprovement::REJECTED, $fresh->status);
        $this->assertSame('We standardised on OFX.', $fresh->decision_note);
        $component->assertDontSee('role="status"', false);
    }

    public function test_reject_without_a_note_sends_an_empty_note(): void
    {
        $proposal = $this->makeProposal($this->member());
        $seen = 'unset';
        $this->mock(ImprovementService::class, function ($mock) use (&$seen) {
            $mock->shouldReceive('reject')->once()->andReturnUsing(function ($improvement, $user, $note) use (&$seen) {
                $seen = $note;
            });
        });

        $this->mountFor($this->author)->call('reject', $proposal->id);

        $this->assertSame('', $seen);
    }

    // clarify

    public function test_clarify_with_an_empty_note_is_refused_and_changes_nothing(): void
    {
        $proposal = $this->makeProposal($this->member());

        $component = $this->mountFor($this->author)->call('clarify', $proposal->id);

        $this->assertSame(['Write what you need clarified in the note, then send it.'], $component->errors()->get('decision-'.$proposal->id));
        $this->assertSame(SolutionImprovement::PENDING, $proposal->fresh()->status);
    }

    public function test_clarify_with_a_spaces_only_note_is_refused_and_keeps_the_note(): void
    {
        $proposal = $this->makeProposal($this->member());

        $component = $this->mountFor($this->author)
            ->set('notes.'.$proposal->id, '   ')
            ->call('clarify', $proposal->id)
            ->assertSet('notes', [$proposal->id => '   ']);

        $this->assertSame(['Write what you need clarified in the note, then send it.'], $component->errors()->get('decision-'.$proposal->id));
        $this->assertSame(SolutionImprovement::PENDING, $proposal->fresh()->status);
        $this->assertNull($proposal->fresh()->decision_note);
    }

    public function test_clarify_with_a_note_sends_it_and_drops_it(): void
    {
        $proposal = $this->makeProposal($this->member());

        $this->mountFor($this->author)
            ->set('notes.'.$proposal->id, 'Which export format?')
            ->call('clarify', $proposal->id)
            ->assertHasNoErrors()
            ->assertSet('notes', []);

        $fresh = $proposal->fresh();
        $this->assertSame(SolutionImprovement::CLARIFY, $fresh->status);
        $this->assertSame('Which export format?', $fresh->decision_note);
    }

    // startRevise and saveRevision

    public function test_start_revise_by_someone_other_than_the_proposer_is_403(): void
    {
        $proposal = $this->makeProposal($this->member());

        $this->mountFor($this->author)->call('startRevise', $proposal->id)->assertStatus(403);
    }

    public function test_start_revise_fills_the_revision_from_the_proposal(): void
    {
        $helper = $this->member();
        $proposal = $this->makeProposal($helper);

        $this->mountFor($helper)
            ->call('startRevise', $proposal->id)
            ->assertSet('revising', $proposal->id)
            ->assertSet('revision', [
                'body' => 'Do it every Monday morning, before the post arrives, using the bank export.',
                'rationale' => 'The export removes typing errors and takes half the time.',
            ]);
    }

    public function test_save_revision_without_revising_is_422(): void
    {
        $this->mountFor($this->member())->call('saveRevision')->assertStatus(422);
    }

    public function test_save_revision_validates_body_and_rationale(): void
    {
        $helper = $this->member();
        $proposal = $this->makeProposal($helper);

        $component = $this->mountFor($helper)
            ->call('startRevise', $proposal->id)
            ->set('revision.body', 'short')->set('revision.rationale', '')
            ->call('saveRevision')
            ->assertHasErrors(['revision.body' => 'min', 'revision.rationale' => 'required'])
            ->assertSet('revising', $proposal->id);

        $this->assertSame(['The revision.body must be at least 10 characters.'], $component->errors()->get('revision.body'));
        $this->assertSame(['The revision.rationale field is required.'], $component->errors()->get('revision.rationale'));
        $this->assertSame('Do it every Monday morning, before the post arrives, using the bank export.', $proposal->fresh()->proposed_body);
    }

    public function test_save_revision_sends_it_back_and_resets(): void
    {
        $helper = $this->member();
        $proposal = $this->makeProposal($helper, null, ['status' => SolutionImprovement::CLARIFY]);

        $component = $this->mountFor($helper)
            ->call('startRevise', $proposal->id)
            ->set('revision.body', 'Use the CSV export from the business banking portal.')
            ->set('revision.rationale', 'CSV opens in any spreadsheet.')
            ->call('saveRevision')
            ->assertHasNoErrors()
            ->assertSet('revising', null)
            ->assertSet('revision', ['body' => '', 'rationale' => '']);

        $component->assertSee('Your revised proposal went back to the author.', false);
        $fresh = $proposal->fresh();
        $this->assertSame(SolutionImprovement::PENDING, $fresh->status);
        $this->assertSame('Use the CSV export from the business banking portal.', $fresh->proposed_body);
        $this->assertSame('CSV opens in any spreadsheet.', $fresh->rationale);
    }
}
