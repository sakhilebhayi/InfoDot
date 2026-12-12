<?php

namespace Tests\Feature\Phase5f;

use App\Models\Answer;
use App\Models\Comment;
use App\Models\Mention;
use App\Models\Questions;
use App\Models\Solutions;
use App\Models\Team;
use App\Models\TeamProfile;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Knowledge\InAppNotices;
use App\Services\Knowledge\MentionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Refactoring Phase 5f: pins MentionService as it is today, so record() and search() can be split safely: what the @
 * box offers and its limits, every payload parsePayload() accepts or refuses with its exact message, the three refusals
 * of record(), who is silently left out, the question or solution each kind of item links its notice to with the exact
 * reference, the cap on a business's representatives, and a notice failure that is reported, not thrown.
 */
class MentionServicePinTest extends TestCase
{
    use RefreshDatabase;

    private const UNREADABLE = 'The mentions could not be read. Remove them and pick the people again.';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    private function mentions(): MentionService
    {
        return app(MentionService::class);
    }

    private function person(string $name = 'Some Person'): User
    {
        return User::factory()->withPersonalTeam()->create(['name' => $name]);
    }

    private function question(User $asker): Questions
    {
        $question = new Questions;
        $question->forceFill([
            'user_id' => $asker->id, 'team_id' => $asker->current_team_id,
            'visibility' => Questions::VISIBILITY_PUBLIC, 'question' => 'How do I price a service?', 'description' => 'Details.',
        ])->save();

        return $question;
    }

    private function solution(User $author): Solutions
    {
        $solution = new Solutions;
        $solution->forceFill([
            'user_id' => $author->id, 'team_id' => $author->current_team_id, 'visibility' => Solutions::VISIBILITY_PUBLIC,
            'solution_title' => 'Price from a cost floor', 'solution_description' => 'How.', 'tags' => 'pricing', 'duration' => 1, 'duration_type' => 'hours', 'steps' => 0,
        ])->save();

        return $solution;
    }

    private function business(string $name, User $owner, bool $public = true, bool $publicContent = true): Team
    {
        $team = Team::forceCreate(['user_id' => $owner->id, 'name' => $name, 'personal_team' => false]);
        if ($public) {
            $team->profileOrNew()->forceFill(['visibility' => TeamProfile::PUBLIC])->save();
        }
        if ($publicContent) {
            $q = new Questions;
            $q->forceFill(['user_id' => $owner->id, 'team_id' => $team->id, 'visibility' => Questions::VISIBILITY_PUBLIC, 'question' => 'q?', 'description' => 'd'])->save();
        }

        return $team;
    }

    private function noticeFor(User $user): ?UserNotice
    {
        return UserNotice::where('user_id', $user->id)->where('kind', UserNotice::MENTIONED)->first();
    }

    private function refusal(callable $action): string
    {
        try {
            $action();
        } catch (ValidationException $e) {
            return (string) collect($e->errors())->flatten()->first().'|'.implode(',', array_keys($e->errors()));
        }

        return 'no refusal';
    }

    public function test_the_limits_are_five_per_item_and_twenty_an_hour(): void
    {
        $this->assertSame([5, 20], [MentionService::MAX_PER_ITEM, MentionService::PER_HOUR]);
    }

    public function test_search_needs_two_characters_after_trimming(): void
    {
        $me = $this->person('Viewer');
        $this->person('Ab Person');

        $this->assertSame([], $this->mentions()->search($me, ''));
        $this->assertSame([], $this->mentions()->search($me, '  A  '));
        $this->assertNotSame([], $this->mentions()->search($me, ' Ab '));
    }

    public function test_search_returns_at_most_five_people_by_name_marked_official_or_member(): void
    {
        config(['knowledge.official.email' => 'official@example.test']);
        $me = $this->person('Viewer');
        foreach (['Zane Match', 'Bea Match', 'Ann Match', 'Cal Match', 'Dee Match', 'Eve Match'] as $name) {
            $this->person($name);
        }
        $official = User::factory()->withPersonalTeam()->create(['name' => 'Aaron Match', 'email' => 'OFFICIAL@example.test']);

        $results = $this->mentions()->search($me, 'Match');

        $this->assertSame(['Aaron Match', 'Ann Match', 'Bea Match', 'Cal Match', 'Dee Match'], array_column($results, 'name'));
        $this->assertSame(['type' => 'user', 'id' => $official->id, 'name' => 'Aaron Match', 'detail' => 'Official'], $results[0]);
        $this->assertSame(['user', 'Member'], [$results[1]['type'], $results[1]['detail']]);
    }

    public function test_search_offers_at_most_three_visible_businesses_after_the_people(): void
    {
        $me = $this->person('Viewer');
        $owner = $this->person('Owner');
        foreach (['Delta Works', 'Alpha Works', 'Charlie Works', 'Bravo Works'] as $name) {
            $this->business($name, $owner);
        }

        $results = $this->mentions()->search($me, 'Works');

        $this->assertSame([
            ['type' => 'business', 'id' => Team::where('name', 'Alpha Works')->value('id'), 'name' => 'Alpha Works', 'detail' => 'Business'],
            ['type' => 'business', 'id' => Team::where('name', 'Bravo Works')->value('id'), 'name' => 'Bravo Works', 'detail' => 'Business'],
            ['type' => 'business', 'id' => Team::where('name', 'Charlie Works')->value('id'), 'name' => 'Charlie Works', 'detail' => 'Business'],
        ], $results);
    }

    public function test_search_offers_a_business_with_a_public_solution_or_the_viewers_own_but_never_a_personal_team(): void
    {
        $owner = $this->person('Owner');
        $withSolution = $this->business('Solution Shop', $owner, true, false);
        $s = $this->solution($owner);
        $s->forceFill(['team_id' => $withSolution->id])->save();
        $quiet = $this->business('Quiet Shop', $owner, false, false);
        $owner->forceFill(['current_team_id' => $quiet->id])->save();
        Team::forceCreate(['user_id' => $owner->id, 'name' => 'Personal Shop', 'personal_team' => true]);
        $stranger = $this->person('Stranger');

        $this->assertSame(['Solution Shop'], array_column($this->mentions()->search($stranger, 'Shop'), 'name'));
        $this->assertSame(['Quiet Shop', 'Solution Shop'], array_column($this->mentions()->search($owner->fresh(), 'Shop'), 'name'));
    }

    public function test_parse_payload_reads_nothing_from_empty_input(): void
    {
        foreach ([null, '', '   ', '[]', ' [] ', '{}'] as $json) {
            $this->assertSame([], MentionService::parsePayload($json), var_export($json, true));
        }
    }

    public function test_parse_payload_keeps_type_and_integer_id_only(): void
    {
        $this->assertSame(
            [['type' => 'user', 'id' => 3], ['type' => 'business', 'id' => 9]],
            MentionService::parsePayload('[{"type":"user","id":"3","name":"x"},{"type":"business","id":9.7}]'),
        );
    }

    public function test_parse_payload_refuses_garbage_with_one_message(): void
    {
        $bad = [
            'not json',
            '"a string"',
            '42',
            '{"type":"user","id":1}',
            '[1]',
            '[{"type":"team","id":1}]',
            '[{"type":"user","id":0}]',
            '[{"type":"user"}]',
            '[{"id":1}]',
            '[{"type":"user","id":-4}]',
            json_encode(array_fill(0, 6, ['type' => 'user', 'id' => 1])),
        ];

        foreach ($bad as $json) {
            $this->assertSame(self::UNREADABLE.'|mentions', $this->refusal(fn () => MentionService::parsePayload($json)), $json);
        }

        $this->assertCount(5, MentionService::parsePayload(json_encode(array_fill(0, 5, ['type' => 'user', 'id' => 1]))));
    }

    public function test_record_with_nothing_does_nothing_and_uses_no_rate_limit(): void
    {
        $me = $this->person();

        $this->mentions()->record($this->question($me), $me, []);

        $this->assertSame(0, Mention::count());
        $this->assertSame(0, RateLimiter::attempts('mentions:'.$me->id));
    }

    public function test_record_refuses_more_than_five_items_before_counting_the_hour(): void
    {
        $me = $this->person();
        $items = array_fill(0, 6, ['type' => 'user', 'id' => 999]);

        $this->assertSame('Mention at most 5 people or businesses on one item.|mentions', $this->refusal(fn () => $this->mentions()->record($this->question($me), $me, $items)));
        $this->assertSame(0, RateLimiter::attempts('mentions:'.$me->id));
    }

    public function test_record_counts_calls_not_people_and_refuses_the_twenty_first_in_an_hour(): void
    {
        $me = $this->person();
        $question = $this->question($me);
        $other = $this->person('Other');

        for ($i = 0; $i < 20; $i++) {
            $this->mentions()->record($question, $me, [['type' => 'user', 'id' => $other->id]]);
        }

        $this->assertSame('You are mentioning a lot of people in a short time. Try again later.|mentions', $this->refusal(fn () => $this->mentions()->record($question, $me, [['type' => 'user', 'id' => $other->id]])));
        $this->assertSame(1, Mention::count(), 'a repeated person on the same item is one mention');
    }

    public function test_an_unknown_type_is_refused_after_the_items_before_it_were_kept(): void
    {
        $me = $this->person();
        $other = $this->person('Other');
        $question = $this->question($me);

        $refusal = $this->refusal(fn () => $this->mentions()->record($question, $me, [['type' => 'user', 'id' => $other->id], ['type' => 'group', 'id' => 1], ['id' => 2]]));

        $this->assertSame('A mention could not be read. Remove it and pick the person again.|mentions', $refusal);
        $this->assertSame([$other->id], Mention::pluck('mentioned_user_id')->all());
        $this->assertNotNull($this->noticeFor($other));
    }

    public function test_a_missing_type_is_refused_like_an_unknown_one(): void
    {
        $me = $this->person();

        $this->assertSame('A mention could not be read. Remove it and pick the person again.|mentions', $this->refusal(fn () => $this->mentions()->record($this->question($me), $me, [['id' => 2]])));
    }

    public function test_yourself_an_unknown_person_and_a_personal_team_are_left_out_silently(): void
    {
        $me = $this->person();
        $question = $this->question($me);
        $personal = Team::where('user_id', $this->person('Personal Owner')->id)->where('personal_team', true)->firstOrFail();

        $this->mentions()->record($question, $me, [
            ['type' => 'user', 'id' => $me->id],
            ['type' => 'user', 'id' => 999999],
            ['type' => 'business', 'id' => $personal->id],
            ['type' => 'business', 'id' => 999999],
        ]);

        $this->assertSame(0, Mention::count());
        $this->assertSame(0, UserNotice::count());
    }

    public function test_a_question_mention_stores_the_mentioner_and_links_the_notice_to_the_question(): void
    {
        $me = $this->person();
        $other = $this->person('Other');
        $question = $this->question($me);

        $this->mentions()->record($question, $me, [['type' => 'user', 'id' => $other->id]]);

        $mention = Mention::sole();
        $this->assertSame([$me->id, $other->id, null, $question->id], [(int) $mention->mentioner_id, (int) $mention->mentioned_user_id, $mention->mentioned_team_id, (int) $mention->mentionable_id]);
        $notice = $this->noticeFor($other);
        $this->assertSame(['question', $question->id, 'infodot:mention:questions:'.$question->id], [$notice->subject_type, (int) $notice->subject_id, $notice->ref]);
    }

    public function test_an_answer_mention_links_to_its_question(): void
    {
        $me = $this->person();
        $other = $this->person('Other');
        $question = $this->question($me);
        $answer = Answer::create(['question_id' => $question->id, 'user_id' => $me->id, 'body' => 'A long enough answer body for the rules here.', 'body_hash' => 'h1', 'status' => 'published']);

        $this->mentions()->record($answer, $me, [['type' => 'user', 'id' => $other->id]]);

        $notice = $this->noticeFor($other);
        $this->assertSame(['question', $question->id, 'infodot:mention:answer:'.$answer->id], [$notice->subject_type, (int) $notice->subject_id, $notice->ref]);
    }

    public function test_a_comment_mention_links_to_the_question_or_solution_it_hangs_on(): void
    {
        $me = $this->person();
        $first = $this->person('First');
        $second = $this->person('Second');
        $question = $this->question($me);
        $solution = $this->solution($me);
        $onQuestion = new Comment(['body' => 'On the question.']);
        $onQuestion->user_id = $me->id;
        $question->comments()->save($onQuestion);
        $onSolution = new Comment(['body' => 'On the solution.']);
        $onSolution->user_id = $me->id;
        $solution->comments()->save($onSolution);

        $this->mentions()->record($onQuestion, $me, [['type' => 'user', 'id' => $first->id]]);
        $this->mentions()->record($onSolution, $me, [['type' => 'user', 'id' => $second->id]]);

        $a = $this->noticeFor($first);
        $b = $this->noticeFor($second);
        $this->assertSame(['question', $question->id, 'infodot:mention:comment:'.$onQuestion->id], [$a->subject_type, (int) $a->subject_id, $a->ref]);
        $this->assertSame(['solution', $solution->id, 'infodot:mention:comment:'.$onSolution->id], [$b->subject_type, (int) $b->subject_id, $b->ref]);
    }

    public function test_a_solution_mention_links_to_the_solution(): void
    {
        $me = $this->person();
        $other = $this->person('Other');
        $solution = $this->solution($me);

        $this->mentions()->record($solution, $me, [['type' => 'user', 'id' => $other->id]]);

        $notice = $this->noticeFor($other);
        $this->assertSame(['solution', $solution->id, 'infodot:mention:solutions:'.$solution->id], [$notice->subject_type, (int) $notice->subject_id, $notice->ref]);
    }

    public function test_a_mention_on_any_other_kind_of_item_is_stored_but_nobody_is_told(): void
    {
        $me = $this->person();
        $other = $this->person('Other');
        $item = $this->person('Item');

        $this->mentions()->record($item, $me, [['type' => 'user', 'id' => $other->id]]);

        $this->assertSame(1, Mention::where('mentionable_id', $item->id)->count());
        $this->assertNull($this->noticeFor($other));
    }

    public function test_a_business_mention_tells_the_owner_and_at_most_four_admins_never_members(): void
    {
        $me = $this->person();
        $owner = $this->person('Owner');
        $business = $this->business('Big Works', $owner);
        $admins = collect(range(1, 6))->map(fn ($i) => tap($this->person('Admin '.$i), fn ($u) => $business->users()->attach($u, ['role' => 'admin'])));
        $member = tap($this->person('Member'), fn ($u) => $business->users()->attach($u, ['role' => 'member']));

        $this->mentions()->record($this->question($me), $me, [['type' => 'business', 'id' => $business->id], ['type' => 'business', 'id' => $business->id]]);

        $this->assertSame(1, Mention::where('mentioned_team_id', $business->id)->count());
        $this->assertNotNull($this->noticeFor($owner));
        $this->assertSame(5, UserNotice::where('kind', UserNotice::MENTIONED)->count(), 'the owner and four admins');
        $this->assertSame(4, UserNotice::whereIn('user_id', $admins->pluck('id'))->count());
        $this->assertNull($this->noticeFor($member));
    }

    public function test_the_mentioner_who_is_a_representative_is_not_told_about_their_own_mention(): void
    {
        $owner = $this->person('Owner');
        $business = $this->business('Own Works', $owner);
        $admin = tap($this->person('Admin'), fn ($u) => $business->users()->attach($u, ['role' => 'admin']));

        $this->mentions()->record($this->question($owner), $owner, [['type' => 'business', 'id' => $business->id]]);

        $this->assertNull($this->noticeFor($owner));
        $this->assertNotNull($this->noticeFor($admin));
    }

    public function test_a_notice_that_fails_is_reported_and_the_mention_is_kept(): void
    {
        Exceptions::fake();
        $this->mock(InAppNotices::class, fn ($mock) => $mock->shouldReceive('record')->andThrow(new \RuntimeException('notice store down')));
        $me = $this->person();
        $other = $this->person('Other');
        $third = $this->person('Third');

        $this->mentions()->record($this->question($me), $me, [['type' => 'user', 'id' => $other->id], ['type' => 'user', 'id' => $third->id]]);

        $this->assertSame(2, Mention::count());
        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'notice store down');
    }
}
