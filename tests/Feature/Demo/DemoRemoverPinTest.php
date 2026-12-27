<?php

namespace Tests\Feature\Demo;

use App\Models\DemoRecord;
use App\Models\Questions;
use App\Models\Solutions;
use App\Models\Team;
use App\Models\User;
use App\Services\Demo\DemoRemover;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Refactoring Phase 4g: pins what DemoRemover plans and deletes (register rows, deduplication, foreign key and
 * polymorphic chains, link tables, rows real people attached, and the demo users' reset tokens) so a refactor of
 * its private plan() cannot change what removal takes away. Rows are written with plain queries so nothing but
 * the fixture exists.
 */
class DemoRemoverPinTest extends TestCase
{
    use RefreshDatabase;

    private function remover(): DemoRemover
    {
        return app(DemoRemover::class);
    }

    private function person(string $email): User
    {
        return User::factory()->create(['email' => $email]);
    }

    private function register(string $type, int|string $id): void
    {
        DemoRecord::create(['record_type' => $type, 'record_id' => (string) $id]);
    }

    private function askQuestion(User $owner, string $text): int
    {
        return DB::table('questions')->insertGetId(['user_id' => $owner->id, 'question' => $text, 'description' => 'Details.', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function answerQuestion(int $questionId, User $owner): int
    {
        $body = 'An answer by '.$owner->email;

        return DB::table('answers')->insertGetId(['uuid' => (string) Str::uuid(), 'question_id' => $questionId, 'user_id' => $owner->id, 'body' => $body, 'body_hash' => hash('sha256', $body.$questionId), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function libraryEntry(int $answerId): int
    {
        return DB::table('library_entries')->insertGetId(['contribution_ref' => 'ref-'.$answerId, 'kind' => 'answer', 'answer_id' => $answerId, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function likeRow(User $owner, string $type, int $id): int
    {
        return DB::table('likes')->insertGetId(['user_id' => $owner->id, 'like' => 1, 'likable_type' => $type, 'likable_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function commentRow(User $owner, string $type, int $id): int
    {
        return DB::table('comments')->insertGetId(['user_id' => $owner->id, 'body' => 'A comment.', 'commentable_type' => $type, 'commentable_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function mentionRow(User $by, string $type, int $id): int
    {
        return DB::table('mentions')->insertGetId(['mentionable_type' => $type, 'mentionable_id' => $id, 'mentioner_id' => $by->id, 'mentioned_user_id' => $by->id, 'created_at' => now()]);
    }

    /** @return list<int> */
    private function ids(string $table): array
    {
        return DB::table($table)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @param  array<string, int>  $removed
     * @return array<string, int>
     */
    private function sorted(array $removed): array
    {
        ksort($removed);

        return $removed;
    }

    public function test_register_rows_that_name_no_model_class_are_ignored(): void
    {
        $real = $this->person('real@example.com');
        $question = $this->askQuestion($real, 'A real question?');

        $this->register('App\\Models\\DoesNotExist', 1);
        $this->register(DemoRemover::class, $real->id);
        $this->register(Model::class, $real->id);
        // The morph alias is not a class name, so a register row written with it is skipped too.
        $this->register('questions', $question);

        $this->assertSame([], $this->remover()->attached());
        $this->assertSame([], $this->remover()->remove());

        $this->assertSame([$real->id], $this->ids('users'));
        $this->assertSame([$question], $this->ids('questions'));
        $this->assertSame(0, DemoRecord::count(), 'the register is emptied even of the rows it ignored');
    }

    public function test_a_record_listed_twice_is_planned_once_and_the_last_spelling_sets_the_polymorphic_names(): void
    {
        $real = $this->person('real@example.com');
        $demo = $this->person('demo@demo.infodot.test');
        $question = $this->askQuestion($demo, 'A demonstration question?');

        // Two spellings of one class, one record: the unique index on the register allows both.
        $this->register(Questions::class, $question);
        $this->register('\\'.Questions::class, $question);

        $byClass = $this->likeRow($real, Questions::class, $question);
        $byAlias = $this->likeRow($real, 'questions', $question);

        // Only the last register row's spelling and the morph alias are looked for, so the like stored under the
        // plain class name is not reached at all.
        $this->assertSame(['likes' => 1], $this->remover()->attached());

        $this->assertSame(['likes' => 1, 'questions' => 1], $this->sorted($this->remover()->remove(true)));

        $this->assertSame([], $this->ids('questions'));
        $this->assertSame([$byClass], $this->ids('likes'), 'the class-name like is left behind');
        $this->assertNotContains($byAlias, $this->ids('likes'));
        $this->assertSame([$real->id, $demo->id], $this->ids('users'), 'the author was not on the register');
    }

    public function test_a_chain_three_levels_deep_is_removed_and_a_real_person_keeps_their_own(): void
    {
        $real = $this->person('real@example.com');
        $demo = $this->person('demo@demo.infodot.test');
        $this->register(User::class, $demo->id);

        $question = $this->askQuestion($demo, 'A demonstration question?');
        $this->register(Questions::class, $question);
        $answer = $this->answerQuestion($question, $demo);
        $entry = $this->libraryEntry($answer);

        $realQuestion = $this->askQuestion($real, 'A real question?');
        $realAnswer = $this->answerQuestion($realQuestion, $real);
        $realEntry = $this->libraryEntry($realAnswer);

        $this->assertSame([], $this->remover()->attached(), 'only the demonstration account touched its content');

        $removed = $this->remover()->remove();

        $this->assertSame(['answers' => 1, 'library_entries' => 1, 'questions' => 1, 'users' => 1], $this->sorted($removed));
        $this->assertNotSame($entry, $realEntry);
        $this->assertSame([$real->id], $this->ids('users'));
        $this->assertSame([$realQuestion], $this->ids('questions'));
        $this->assertSame([$realAnswer], $this->ids('answers'));
        $this->assertSame([$realEntry], $this->ids('library_entries'));
        $this->assertSame(0, DemoRecord::count());
    }

    public function test_a_real_person_s_row_on_demo_content_stops_removal_until_with_attached(): void
    {
        $real = $this->person('real@example.com');
        $question = $this->askQuestion($real, 'Registered on its own, written by nobody on the register?');
        $this->register(Questions::class, $question);
        $answer = $this->answerQuestion($question, $real);
        $entry = $this->libraryEntry($answer);
        $own = $this->askQuestion($real, 'A real question?');

        $this->assertSame(['answers' => 1], $this->remover()->attached());

        try {
            $this->remover()->remove();
            $this->fail('removal should have stopped');
        } catch (RuntimeException $e) {
            $this->assertSame('Real accounts have added to the demonstration content (1 in answers). Nothing was removed.', $e->getMessage());
        }

        $this->assertSame([$question, $own], $this->ids('questions'));
        $this->assertSame([$answer], $this->ids('answers'));
        $this->assertSame([$entry], $this->ids('library_entries'));
        $this->assertSame(1, DemoRecord::count());

        $removed = $this->remover()->remove(true);

        $this->assertSame(['answers' => 1, 'library_entries' => 1, 'questions' => 1], $this->sorted($removed));
        $this->assertSame([$own], $this->ids('questions'));
        $this->assertSame([], $this->ids('answers'));
        $this->assertSame([], $this->ids('library_entries'));
        $this->assertSame([$real->id], $this->ids('users'), 'the real account itself is never touched');
    }

    public function test_polymorphic_children_are_found_by_class_name_and_by_morph_alias(): void
    {
        $real = $this->person('real@example.com');
        $demo = $this->person('demo@demo.infodot.test');
        $this->register(User::class, $demo->id);
        $question = $this->askQuestion($demo, 'A demonstration question?');
        $this->register(Questions::class, $question);
        $realQuestion = $this->askQuestion($real, 'A real question?');

        // Real people's comments on demonstration content: foreign, whichever name the type column uses.
        $commentByClass = $this->commentRow($real, Questions::class, $question);
        $commentByAlias = $this->commentRow($real, 'questions', $question);
        $realComment = $this->commentRow($real, 'questions', $realQuestion);
        // Same id, different type: not the demonstration question.
        $otherType = $this->commentRow($real, (new Solutions)->getMorphClass(), $question);

        // A real person's mentions on demonstration content are theirs (mentions name their author in mentioner_id): counted.
        $mentionByClass = $this->mentionRow($real, Questions::class, $question);
        $mentionByAlias = $this->mentionRow($real, 'questions', $question);
        $realMention = $this->mentionRow($real, 'questions', $realQuestion);

        // A notice to a real person about demonstration content is never a reason to stop.
        $notice = DB::table('user_notices')->insertGetId(['user_id' => $real->id, 'kind' => 'pin', 'subject_type' => 'questions', 'subject_id' => $question, 'ref' => 'pin-demo', 'created_at' => now()]);
        $realNotice = DB::table('user_notices')->insertGetId(['user_id' => $real->id, 'kind' => 'pin', 'subject_type' => 'questions', 'subject_id' => $realQuestion, 'ref' => 'pin-real', 'created_at' => now()]);

        $this->assertSame(['comments' => 2, 'mentions' => 2], $this->remover()->attached());
        $this->assertNotSame($commentByClass, $commentByAlias);
        $this->assertNotSame($mentionByClass, $mentionByAlias);
        $this->assertNotSame($notice, $realNotice);

        $removed = $this->remover()->remove(true);

        $this->assertSame(['comments' => 2, 'mentions' => 2, 'questions' => 1, 'user_notices' => 1, 'users' => 1], $this->sorted($removed));
        $this->assertSame([$realComment, $otherType], $this->ids('comments'));
        $this->assertSame([$realMention], $this->ids('mentions'));
        $this->assertSame([$realNotice], $this->ids('user_notices'));
        $this->assertSame([$realQuestion], $this->ids('questions'));
        $this->assertSame([$real->id], $this->ids('users'));
    }

    public function test_link_tables_and_a_demo_user_s_own_rows_go_while_a_real_user_s_stay(): void
    {
        $real = $this->person('real@example.com');
        $demo = $this->person('demo@demo.infodot.test');
        $this->register(User::class, $demo->id);

        $demoTeam = Team::factory()->create(['user_id' => $demo->id, 'personal_team' => false, 'name' => 'Demo Co']);
        $realTeam = Team::factory()->create(['user_id' => $real->id, 'personal_team' => false, 'name' => 'Real Co']);
        $demoQuestion = $this->askQuestion($demo, 'Written by the demonstration account, not registered itself?');
        $realQuestion = $this->askQuestion($real, 'A real question?');

        // Creating each person or team also creates folders and objects rows; the demonstration account's go with it.
        $foldersBefore = DB::table('folders')->count();
        $objectsBefore = DB::table('objects')->count();

        // A table without an id is a link table: deleted by the column that points at demonstration content.
        DB::table('user_login_days')->insert([['user_id' => $demo->id, 'day' => '2026-12-01'], ['user_id' => $real->id, 'day' => '2026-12-01']]);

        $this->assertSame([], $this->remover()->attached());

        $removed = $this->remover()->remove();

        $this->assertSame(['folders' => 1, 'objects' => 1, 'questions' => 1, 'teams' => 1, 'user_login_days' => 1, 'users' => 1], $this->sorted($removed));
        $this->assertSame($foldersBefore - 1, DB::table('folders')->count(), 'the real team keeps its folder');
        $this->assertSame($objectsBefore - 1, DB::table('objects')->count());
        $this->assertSame([$real->id], $this->ids('users'));
        $this->assertSame([$realTeam->id], $this->ids('teams'));
        $this->assertSame([$realQuestion], $this->ids('questions'));
        $this->assertNotSame($demoTeam->id, $realTeam->id);
        $this->assertNotContains($demoQuestion, $this->ids('questions'));
        $this->assertSame([$real->id], DB::table('user_login_days')->pluck('user_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_the_demo_users_emails_clear_their_password_resets_in_the_app_s_table_and_the_newer_one(): void
    {
        $real = $this->person('real@example.com');
        $demo = $this->person('demo@demo.infodot.test');
        $other = $this->person('other@demo.infodot.test');
        $this->register(User::class, $demo->id);
        $this->register(User::class, $other->id);

        // The application's own broker table is password_resets (config auth.passwords.users.table); the newer Laravel name,
        // password_reset_tokens, is cleared too when it exists. Only the demonstration users' emails go.
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
        foreach ([$real, $demo, $other] as $person) {
            DB::table('password_reset_tokens')->insert(['email' => $person->email, 'token' => 't', 'created_at' => now()]);
            DB::table('password_resets')->insert(['email' => $person->email, 'token' => 't', 'created_at' => now()]);
        }

        $this->assertSame(['users' => 2], $this->sorted($this->remover()->remove()));

        $this->assertSame(['real@example.com'], DB::table('password_reset_tokens')->pluck('email')->all());
        $this->assertSame(['real@example.com'], DB::table('password_resets')->pluck('email')->all());
        $this->assertSame([$real->id], $this->ids('users'));
    }
}
