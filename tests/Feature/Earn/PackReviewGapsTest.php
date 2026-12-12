<?php

namespace Tests\Feature\Earn;

use App\Models\BusinessPack;
use App\Models\BusinessPackSuggestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Refactoring gaps: pins what PackReviewController does today on its less-travelled paths (edit, update, withdraw, suggestion). */
class PackReviewGapsTest extends TestCase
{
    use RefreshDatabase;

    private function makeReviewer(): User
    {
        $u = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $u->forceFill(['is_moderator' => true, 'two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();

        return $u;
    }

    private function makePlainUser(): User
    {
        return User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
    }

    private function tutorPack(): BusinessPack
    {
        return BusinessPack::where('slug', 'online-tutor')->firstOrFail();
    }

    /** @return array<string, mixed> the pack's own words, exactly as stored */
    private function wordsOf(BusinessPack $pack): array
    {
        return ['title' => $pack->title, 'offer' => $pack->offer]
            + collect(BusinessPack::SECTIONS)->keys()->mapWithKeys(fn ($k) => [$k => $pack->getAttribute($k)])->all();
    }

    private function makeSuggestion(): BusinessPackSuggestion
    {
        return BusinessPackSuggestion::create(['business_pack_id' => $this->tutorPack()->id, 'suggestion' => 'Add a note on pricing per hour.']);
    }

    public function test_edit_opens_for_a_reviewer_and_is_a_404_for_anyone_else(): void
    {
        $pack = $this->tutorPack();

        $this->actingAs($this->makePlainUser())->get(route('earn.review.edit', $pack))->assertNotFound();
        $this->actingAs($this->makeReviewer())->get(route('earn.review.edit', $pack))->assertOk()->assertSee($pack->title);
    }

    public function test_update_requires_title_offer_and_the_non_optional_sections_but_not_steps_or_sources(): void
    {
        $pack = $this->tutorPack();
        $words = ['title' => '', 'offer' => '', 'steps' => '', 'sources' => '', 'who_buys' => '', 'legal_tax' => str_repeat('a', 5001)];

        $this->actingAs($this->makeReviewer())->post(route('earn.review.update', $pack), $words)
            ->assertRedirect()
            ->assertSessionHasErrors(['title', 'offer', 'who_buys', 'price_note', 'needs', 'first_customer', 'templates', 'first_1000'])
            ->assertSessionHasErrors(['legal_tax' => 'The legal tax must not be greater than 5000 characters.'])
            ->assertSessionDoesntHaveErrors(['steps', 'sources']);
    }

    public function test_a_successful_save_flashes_saved_and_puts_the_pack_in_review_with_a_new_version(): void
    {
        $pack = $this->tutorPack();
        $pack->forceFill(['status' => BusinessPack::PUBLISHED])->save();
        $before = $pack->version;
        $words = ['offer' => 'You help learners with one subject, online.', 'steps' => '', 'sources' => ''] + $this->wordsOf($pack);

        $this->actingAs($this->makeReviewer())->post(route('earn.review.update', $pack), $words)
            ->assertRedirect(route('earn.review.edit', $pack))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Saved. The pack is waiting for review.');

        $pack->refresh();
        $this->assertSame(BusinessPack::IN_REVIEW, $pack->status);
        $this->assertSame($before + 1, $pack->version);
        $this->assertSame('You help learners with one subject, online.', $pack->offer);
    }

    public function test_a_pack_already_in_review_posted_back_unchanged_still_says_saved_not_no_changes(): void
    {
        // Today the flash depends only on the status after saving, so an unchanged pack that is already waiting for review reads "Saved…".
        $pack = $this->tutorPack();
        $this->assertSame(BusinessPack::IN_REVIEW, $pack->status);
        $before = $pack->version;

        $this->actingAs($this->makeReviewer())->post(route('earn.review.update', $pack), $this->wordsOf($pack))
            ->assertRedirect(route('earn.review.edit', $pack))
            ->assertSessionHas('status', 'Saved. The pack is waiting for review.');

        $this->assertSame($before, $pack->fresh()->version, 'nothing changed, so the version stays');
    }

    public function test_a_published_pack_posted_back_unchanged_says_no_changes_and_stays_published(): void
    {
        $pack = $this->tutorPack();
        $pack->forceFill(['status' => BusinessPack::PUBLISHED])->save();
        $before = $pack->version;

        $this->actingAs($this->makeReviewer())->post(route('earn.review.update', $pack), $this->wordsOf($pack))
            ->assertRedirect(route('earn.review.edit', $pack))
            ->assertSessionHas('status', 'No changes.');

        $pack->refresh();
        $this->assertSame(BusinessPack::PUBLISHED, $pack->status);
        $this->assertSame($before, $pack->version);
    }

    public function test_update_by_a_non_reviewer_is_a_404_whether_or_not_the_input_is_valid(): void
    {
        $pack = $this->tutorPack();
        $plain = $this->makePlainUser();

        $this->actingAs($plain)->post(route('earn.review.update', $pack), $this->wordsOf($pack))->assertNotFound();
        $this->actingAs($plain)->post(route('earn.review.update', $pack), ['title' => ''])->assertNotFound();
        $this->assertSame(BusinessPack::IN_REVIEW, $pack->fresh()->status);
    }

    public function test_withdraw_needs_a_note_of_at_least_five_characters(): void
    {
        $pack = $this->tutorPack();
        $reviewer = $this->makeReviewer();

        $this->actingAs($reviewer)->post(route('earn.review.withdraw', $pack), [])->assertRedirect()->assertSessionHasErrors('note');
        $this->actingAs($reviewer)->post(route('earn.review.withdraw', $pack), ['note' => 'abcd'])
            ->assertRedirect()->assertSessionHasErrors(['note' => 'The note must be at least 5 characters.']);
        $this->assertSame(BusinessPack::IN_REVIEW, $pack->fresh()->status);
    }

    public function test_withdraw_sets_the_status_and_flashes_the_pack_title(): void
    {
        $pack = $this->tutorPack();
        $reviewer = $this->makeReviewer();

        $this->actingAs($reviewer)->post(route('earn.review.withdraw', $pack), ['note' => 'Out of date prices.'])
            ->assertRedirect(route('earn.review'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', '“'.$pack->title.'” is withdrawn.');

        $pack->refresh();
        $this->assertSame(BusinessPack::WITHDRAWN, $pack->status);
        $this->assertSame($reviewer->id, $pack->reviewed_by_user_id);
        $this->assertSame('Out of date prices.', $pack->review_note);
        $this->assertNotNull($pack->reviewed_at);
    }

    public function test_withdraw_and_publish_check_the_reviewer_before_the_form(): void
    {
        // Owner decision 2026-12-12: someone who is not a reviewer gets "not found" whatever they send, as save and
        // suggestion already did. Form errors would show them the queue exists.
        $pack = $this->tutorPack();
        $plain = $this->makePlainUser();

        $this->actingAs($plain)->post(route('earn.review.withdraw', $pack), ['note' => 'Out of date prices.'])->assertNotFound();
        $this->actingAs($plain)->post(route('earn.review.withdraw', $pack), ['note' => 'ab'])->assertNotFound();

        $this->actingAs($plain)->post(route('earn.review.publish', $pack), ['note' => 'Fine.'])->assertNotFound();
        $this->actingAs($plain)->post(route('earn.review.publish', $pack), ['note' => str_repeat('a', 1001)])->assertNotFound();

        $this->assertSame(BusinessPack::IN_REVIEW, $pack->fresh()->status);
    }

    public function test_a_suggestion_can_be_marked_used_or_dismissed(): void
    {
        $reviewer = $this->makeReviewer();
        $used = $this->makeSuggestion();
        $dismissed = $this->makeSuggestion();

        $this->actingAs($reviewer)->post(route('earn.review.suggestion', $used), ['status' => 'used'])
            ->assertRedirect(route('earn.review'))->assertSessionHas('status', 'Suggestion marked used.');
        $this->actingAs($reviewer)->post(route('earn.review.suggestion', $dismissed), ['status' => 'dismissed'])
            ->assertRedirect(route('earn.review'))->assertSessionHas('status', 'Suggestion marked dismissed.');

        $this->assertSame('used', $used->fresh()->status);
        $this->assertSame('dismissed', $dismissed->fresh()->status);
    }

    public function test_a_suggestion_status_other_than_used_or_dismissed_is_refused(): void
    {
        $reviewer = $this->makeReviewer();
        $suggestion = $this->makeSuggestion();

        $this->actingAs($reviewer)->post(route('earn.review.suggestion', $suggestion), ['status' => 'open'])->assertRedirect()->assertSessionHasErrors('status');
        $this->actingAs($reviewer)->post(route('earn.review.suggestion', $suggestion), [])->assertRedirect()->assertSessionHasErrors('status');

        $this->assertSame('open', $suggestion->fresh()->status);
    }

    public function test_a_suggestion_is_a_404_for_a_non_reviewer_even_with_invalid_input(): void
    {
        $plain = $this->makePlainUser();
        $suggestion = $this->makeSuggestion();

        $this->actingAs($plain)->post(route('earn.review.suggestion', $suggestion), ['status' => 'used'])->assertNotFound();
        $this->actingAs($plain)->post(route('earn.review.suggestion', $suggestion), ['status' => 'bogus'])->assertNotFound();

        $this->assertSame('open', $suggestion->fresh()->status);
    }
}
