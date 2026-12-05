<?php

namespace Tests\Feature\Knowledge;

use App\Models\ContentChange;
use App\Models\Questions;
use App\Services\Knowledge\AnswerService;
use App\Services\Knowledge\AuthorContent;
use App\Services\Knowledge\ModerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Knowledge\Concerns\MakesCommunity;
use Tests\TestCase;

/** R-79 INF-FUN-001: authors edit and withdraw their own content; InfoDot (moderators) has the last say. */
class AuthorContentTest extends TestCase
{
    use MakesCommunity;
    use RefreshDatabase;

    public function test_an_author_edits_a_question_and_the_old_text_is_kept_for_moderators(): void
    {
        $author = $this->person();
        $q = $this->question($author);

        $this->actingAs($author)->put(route('content.update', ['kind' => 'question', 'id' => $q->id]), [
            'question' => 'How do I register a clothing brand in South Africa?', 'description' => 'I want the order of steps, and the costs.',
        ])->assertRedirect(route('questions.view', ['qid' => $q->id]));

        $q->refresh();
        $this->assertSame('How do I register a clothing brand in South Africa?', $q->question);
        $this->assertNotNull($q->edited_at);
        $change = ContentChange::first();
        $this->assertSame('edited', $change->action);
        $this->assertSame('How do I register a clothing brand?', $change->before['question']);
        $this->actingAs($this->moderator())->get(route('questions.view', ['qid' => $q->id]))->assertSee('Author changes (1)', false)->assertSee('How do I register a clothing brand?', false);
    }

    public function test_only_the_author_can_edit_or_withdraw(): void
    {
        $q = $this->question($this->person());
        $other = $this->person('Other');

        $this->actingAs($other)->put(route('content.update', ['kind' => 'question', 'id' => $q->id]), ['question' => 'Hijacked title here', 'description' => 'Changed by someone else.'])->assertSessionHasErrors('content');
        $this->actingAs($other)->post(route('content.withdraw', ['kind' => 'question', 'id' => $q->id]))->assertSessionHasErrors('content');
        $this->assertNull($q->fresh()->withdrawn_at);
        $this->assertSame('How do I register a clothing brand?', $q->fresh()->question);
    }

    public function test_a_withdrawn_question_leaves_public_view_but_the_author_and_moderators_still_see_it_and_it_can_come_back(): void
    {
        $author = $this->person();
        $q = $this->question($author);

        $this->actingAs($author)->post(route('content.withdraw', ['kind' => 'question', 'id' => $q->id]))->assertRedirect();
        $this->assertNotNull($q->fresh()->withdrawn_at);

        $this->assertSame(0, $this->asUser($this->person('Reader'), fn () => Questions::count()));
        $this->assertSame(1, $this->asUser($author, fn () => Questions::count()));
        $this->assertSame(1, $this->asUser($this->moderator(), fn () => Questions::count()));

        $this->actingAs($author)->post(route('content.reinstate', ['kind' => 'question', 'id' => $q->id]))->assertRedirect();
        $this->assertNull($q->fresh()->withdrawn_at);
        $this->assertSame(['withdrawn', 'reinstated'], ContentChange::orderBy('id')->pluck('action')->all());
    }

    public function test_a_moderators_hide_has_the_last_say_over_the_author(): void
    {
        $author = $this->person();
        $mod = $this->moderator();
        $q = $this->question($author);
        $svc = app(AuthorContent::class);

        app(ModerationService::class)->hide($q, $mod, 'This breaks the community rules.');
        $q->refresh();

        foreach (['edit', 'withdraw', 'reinstate'] as $action) {
            $this->assertStringContainsString('moderator has hidden', (string) $svc->refusal($q, $author, $action));
        }
        $this->actingAs($author)->put(route('content.update', ['kind' => 'question', 'id' => $q->id]), ['question' => 'Trying to edit it', 'description' => 'Still trying to change it.'])->assertSessionHasErrors('content');
    }

    public function test_withdrawing_does_not_undo_a_later_hide_and_the_author_cannot_bring_it_back_over_the_moderator(): void
    {
        $author = $this->person();
        $mod = $this->moderator();
        $q = $this->question($author);
        $svc = app(AuthorContent::class);

        $svc->withdraw($q, $author);
        app(ModerationService::class)->hide($q->fresh(), $mod, 'Hidden after it was withdrawn.');

        $this->assertNotNull($q->fresh()->hidden_at);
        $this->assertNotNull($q->fresh()->withdrawn_at);
        $this->assertNotNull($svc->refusal($q->fresh(), $author, 'reinstate'));
    }

    public function test_content_with_an_open_report_is_frozen_until_a_moderator_decides(): void
    {
        $author = $this->person();
        $q = $this->question($author);
        app(AnswerService::class)->report($q, $this->person('Reporter'), 'spam');

        $svc = app(AuthorContent::class);
        $this->assertStringContainsString('reported', (string) $svc->refusal($q->fresh(), $author, 'edit'));
        $this->assertStringContainsString('reported', (string) $svc->refusal($q->fresh(), $author, 'withdraw'));

        $this->expectException(ValidationException::class);
        $svc->withdraw($q->fresh(), $author);
    }

    public function test_a_verified_solution_and_an_accepted_answer_change_only_through_a_moderator(): void
    {
        $author = $this->person();
        $mod = $this->moderator();
        $svc = app(AuthorContent::class);

        $solution = $this->solution($author);
        $this->assertNull($svc->refusal($solution, $author, 'edit'));
        app(ModerationService::class)->verify($solution, $mod);
        $this->assertStringContainsString('verified', (string) $svc->refusal($solution->fresh(), $author, 'edit'));
        $this->assertStringContainsString('verified', (string) $svc->refusal($solution->fresh(), $author, 'withdraw'));

        $asker = $this->person('Asker');
        $answer = $this->answer($this->question($asker), $author);
        $this->assertNull($svc->refusal($answer, $author, 'edit'));
        app(AnswerService::class)->accept($answer, $asker);
        $this->assertStringContainsString('accepted', (string) $svc->refusal($answer->fresh(), $author, 'edit'));
    }

    public function test_an_answer_edit_refreshes_its_duplicate_hash_and_a_solution_edit_changes_only_its_text(): void
    {
        $author = $this->person();
        $svc = app(AuthorContent::class);

        $answer = $this->answer($this->question($this->person('Asker')), $author);
        $before = $answer->body_hash;
        $this->assertTrue($svc->edit($answer, $author, ['body' => 'Register with CIPC first, then open a business bank account, then agree supplier terms in writing.']));
        $this->assertNotSame($before, $answer->fresh()->body_hash);

        $solution = $this->solution($author);
        $svc->edit($solution, $author, ['solution_title' => 'Register a company with CIPC online', 'solution_description' => 'The order of the steps matters a great deal.', 'tags' => 'cipc']);
        $solution->refresh();
        $this->assertSame('Register a company with CIPC online', $solution->solution_title);
        $this->assertSame('days', $solution->duration_type);
    }

    public function test_saving_identical_text_changes_nothing_and_records_nothing(): void
    {
        $author = $this->person();
        $q = $this->question($author);

        $this->assertFalse(app(AuthorContent::class)->edit($q, $author, ['question' => $q->question, 'description' => $q->description]));
        $this->assertSame(0, ContentChange::count());
        $this->assertNull($q->fresh()->edited_at);
    }

    public function test_the_change_trail_cannot_be_edited_or_deleted(): void
    {
        $author = $this->person();
        app(AuthorContent::class)->withdraw($this->question($author), $author);
        $change = ContentChange::first();

        $this->expectException(\LogicException::class);
        $change->delete();
    }

    /** Run a callback as a signed-in person, so the visibility scopes see them. */
    private function asUser($user, callable $fn)
    {
        $this->actingAs($user);

        return $fn();
    }
}
