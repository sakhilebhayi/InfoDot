<?php

namespace Tests\Feature\Knowledge;

use App\Events\Knowledge\AnswerAccepted;
use App\Events\Knowledge\AnswerPublished;
use App\Models\Answer;
use App\Models\Questions;
use App\Models\User;
use App\Services\Knowledge\QuestionLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The public questions library (owner brief 2026-12-13): researched questions in database/knowledge-questions/ are
 * published as public questions of the official InfoDot account (info@), each with one accepted official answer.
 * The whole batch is checked before anything is written, a second run updates in place, and publishing sends nothing:
 * no notices, mail, points or activity.
 */
class QuestionLibraryTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    private const FIELDS = [
        'key' => 'is-my-business-idea-viable',
        'question' => 'How do I know if my business idea is viable?',
        'topics' => 'Starting a business | Validating a business opportunity',
        'audience' => 'starting',
        'level' => 'beginner',
        'jurisdiction' => 'General',
        'specialist_review' => 'no',
        'processes' => 'testing-a-business-idea',
        'platforms' => 'Dot.Sheet | Dot.Forms',
    ];

    private const BODY = "You have an idea and want to know whether people will pay for it before you spend money.\n\n"
        ."## Answer\nAn idea is viable when enough people will pay a price that covers your costs.\n\nWhat to do\n1. Talk to ten possible customers.\n2. Work out your break-even point.\n\n"
        ."## Sources\nSmall Enterprise Development and Finance Agency: https://www.sedfa.org.za/\nLast reviewed: 2026-12-13\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/question-library-'.uniqid());
        File::makeDirectory($this->dir.'/starting-a-business', 0755, true);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    /** @param array<string, string|null> $fields null leaves the field out */
    private function write(array $fields = [], string $body = self::BODY): string
    {
        $merged = array_merge(self::FIELDS, $fields);
        $front = '';
        foreach ($merged as $k => $v) {
            if ($v !== null) {
                $front .= $k.': '.$v."\n";
            }
        }
        $path = $this->dir.'/starting-a-business/'.$merged['key'].'.md';
        File::put($path, "---\n".$front."---\n".$body);

        return $path;
    }

    /** @return array{0: list<array<string, mixed>>, 1: list<string>} */
    private function parse(): array
    {
        $errors = [];
        $entries = app(QuestionLibrary::class)->parseAll(app(QuestionLibrary::class)->files($this->dir), $errors);

        return [$entries, $errors];
    }

    private function official(): User
    {
        return User::where('email', config('knowledge.official.email'))->firstOrFail();
    }

    public function test_a_good_entry_is_read_field_for_field(): void
    {
        $this->write();
        [$entries, $errors] = $this->parse();

        $this->assertSame([], $errors);
        $this->assertCount(1, $entries);
        $entry = $entries[0];
        $this->assertSame('is-my-business-idea-viable', $entry['key']);
        $this->assertSame('How do I know if my business idea is viable?', $entry['question']);
        $this->assertSame(['Starting a business', 'Validating a business opportunity'], $entry['topics']);
        $this->assertSame('You have an idea and want to know whether people will pay for it before you spend money.', $entry['description']);
        $this->assertStringStartsWith('An idea is viable when enough people', $entry['answer']);
        $this->assertStringContainsString("Sources\nSmall Enterprise Development and Finance Agency: https://www.sedfa.org.za/", $entry['answer']);
        $this->assertSame([
            'audience' => 'starting',
            'level' => 'beginner',
            'jurisdiction' => 'General',
            'specialist_review' => false,
            'processes' => ['testing-a-business-idea'],
            'platforms' => ['Dot.Sheet', 'Dot.Forms'],
            'solutions' => [],
            'related' => [],
            'last_reviewed' => '2026-12-13',
        ], $entry['library']);
    }

    /** @return array<string, array{0: array<string, string|null>, 1: string, 2: string}> */
    public static function brokenEntries(): array
    {
        return [
            'no question' => [['question' => null], self::BODY, 'front matter is missing "question"'],
            'question without a question mark' => [['question' => 'Starting a business'], self::BODY, 'the question must end with a question mark'],
            'unknown audience' => [['audience' => 'everyone'], self::BODY, 'audience must be one of starting, running, growing'],
            'unknown level' => [['level' => 'expert'], self::BODY, 'level must be one of beginner, experienced'],
            'unknown jurisdiction' => [['jurisdiction' => 'Mars'], self::BODY, 'jurisdiction must be one of General, South Africa'],
            'unknown process' => [['processes' => 'no-such-process'], self::BODY, 'process "no-such-process" is not in the process library'],
            'unknown platform' => [['platforms' => 'Dot.Sheets'], self::BODY, 'platform "Dot.Sheets" is not a Dot platform'],
            'unknown solution' => [['solutions' => 'no-such-solution'], self::BODY, 'solution "no-such-solution" is not in database/knowledge'],
            'unknown related question' => [['related' => 'no-such-question'], self::BODY, 'related question "no-such-question" is not in the library'],
            'no answer section' => [[], "Context.\n\n## Sources\nhttps://x.example\nLast reviewed: 2026-12-13\n", 'needs an "## Answer" section'],
            'no sources section' => [[], "Context.\n\n## Answer\nThe answer is long enough to read.\n", 'needs a "## Sources" section'],
            'sources without a link' => [[], "Context.\n\n## Answer\nThe answer is long enough to read.\n\n## Sources\nA book.\nLast reviewed: 2026-12-13\n", 'the sources section has no link'],
            'sources without a review date' => [[], "Context.\n\n## Answer\nThe answer is long enough to read.\n\n## Sources\nhttps://x.example\n", 'Last reviewed: YYYY-MM-DD'],
            'a long dash' => [[], str_replace('before you spend', "\u{2014} before you spend", self::BODY), 'long dash'],
            'the word free' => [[], str_replace('Talk to ten', 'Use free tools and talk to ten', self::BODY), '"free"'],
            'the word team' => [[], str_replace('Talk to ten', 'Ask your team to talk to ten', self::BODY), '"team"'],
        ];
    }

    /** @param array<string, string|null> $fields */
    #[DataProvider('brokenEntries')]
    public function test_a_broken_entry_stops_the_batch(array $fields, string $body, string $problem): void
    {
        $this->write($fields, $body);
        [, $errors] = $this->parse();

        $this->assertNotSame([], $errors);
        $this->assertStringContainsString($problem, implode("\n", $errors));
    }

    public function test_a_catalogue_topic_name_is_not_a_wording_problem(): void
    {
        $this->write(['topics' => 'People and teams | Starting a business']);
        [, $errors] = $this->parse();

        $this->assertSame([], $errors);
    }

    public function test_the_free_state_is_a_place_and_not_a_price(): void
    {
        $this->write([], str_replace('Talk to ten', 'In the Free State, talk to ten', self::BODY));
        [, $errors] = $this->parse();

        $this->assertSame([], $errors);
    }

    public function test_the_word_team_in_the_question_itself_is_refused(): void
    {
        $this->write(['question' => 'How do I build a team for my business idea?']);
        [, $errors] = $this->parse();

        $this->assertStringContainsString('"team"', implode("\n", $errors));
    }

    public function test_the_same_question_asked_twice_is_refused(): void
    {
        $this->write();
        $this->write(['key' => 'is-my-idea-viable', 'question' => 'How can I know if my business idea is viable?']);
        [, $errors] = $this->parse();

        $this->assertStringContainsString('asks the same as is-my-business-idea-viable', implode("\n", $errors));
    }

    public function test_publishing_makes_a_public_official_question_with_an_accepted_answer_and_sends_nothing(): void
    {
        Event::fake([AnswerPublished::class, AnswerAccepted::class]);
        Notification::fake();
        Mail::fake();
        $this->write();

        $this->artisan('knowledge:questions', ['--dir' => $this->dir])->assertSuccessful();

        $question = Questions::withoutGlobalScopes()->where('seed_key', 'is-my-business-idea-viable')->firstOrFail();
        $official = $this->official();
        $this->assertTrue($official->is($question->user));
        $this->assertSame('public', $question->visibility);
        $this->assertSame(1, (int) $question->status);
        $this->assertSame('starting', $question->library['audience']);
        $this->assertSame(['starting-a-business', 'validating-a-business-opportunity'], $question->topics()->pluck('slug')->sort()->values()->all());

        $answers = Answer::where('question_id', $question->id)->get();
        $this->assertCount(1, $answers);
        $this->assertTrue($official->is($answers[0]->user));
        $this->assertSame(Answer::PUBLISHED, $answers[0]->status);
        $this->assertNotNull($answers[0]->accepted_at);
        $this->assertSame($official->id, (int) $answers[0]->accepted_by);

        // Not left on the "waiting for an answer" lists.
        $this->assertFalse(Questions::withoutGlobalScopes()->unanswered()->whereKey($question->id)->exists());

        Event::assertNotDispatched(AnswerPublished::class);
        Event::assertNotDispatched(AnswerAccepted::class);
        Notification::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_a_second_run_updates_in_place(): void
    {
        $this->write();
        $this->artisan('knowledge:questions', ['--dir' => $this->dir])->assertSuccessful();

        $this->write([], str_replace('Talk to ten possible customers.', 'Talk to twenty possible customers.', self::BODY));
        $this->artisan('knowledge:questions', ['--dir' => $this->dir])->assertSuccessful();

        $this->assertSame(1, Questions::withoutGlobalScopes()->where('seed_key', 'is-my-business-idea-viable')->count());
        $answers = Answer::all();
        $this->assertCount(1, $answers);
        $this->assertStringContainsString('Talk to twenty possible customers.', $answers[0]->body);
        $this->assertSame(Answer::hashBody($answers[0]->body), $answers[0]->body_hash);
    }

    public function test_a_dry_run_writes_nothing_and_a_broken_batch_writes_nothing(): void
    {
        $this->write();
        $this->artisan('knowledge:questions', ['--dir' => $this->dir, '--dry' => true])->assertSuccessful();
        $this->assertSame(0, Questions::withoutGlobalScopes()->count());

        $this->write(['key' => 'a-broken-one', 'question' => 'What is broken here?', 'audience' => 'everyone']);
        $this->artisan('knowledge:questions', ['--dir' => $this->dir])->assertFailed();
        $this->assertSame(0, Questions::withoutGlobalScopes()->count());
    }

    public function test_only_the_named_questions_are_published(): void
    {
        $this->write();
        $this->write(['key' => 'still-being-read', 'question' => 'What is still being read?']);

        $this->artisan('knowledge:questions', ['--dir' => $this->dir, '--only' => 'is-my-business-idea-viable,not-a-key'])->assertFailed();
        $this->assertSame(0, Questions::withoutGlobalScopes()->count());

        $this->artisan('knowledge:questions', ['--dir' => $this->dir, '--only' => 'is-my-business-idea-viable'])->assertSuccessful();
        $this->assertSame(['is-my-business-idea-viable'], Questions::withoutGlobalScopes()->pluck('seed_key')->all());
    }

    public function test_a_community_question_with_the_same_words_is_left_alone(): void
    {
        $member = User::factory()->withPersonalTeam()->create();
        Questions::withoutSyncingToSearch(fn () => Questions::create([
            'user_id' => $member->id, 'team_id' => $member->current_team_id, 'visibility' => 'public',
            'question' => 'How do I know if my business idea is viable?', 'description' => 'Mine.',
        ]));
        $this->write();

        $this->artisan('knowledge:questions', ['--dir' => $this->dir])->assertSuccessful()->expectsOutputToContain('skipped');
    }

    public function test_every_question_in_the_library_is_valid(): void
    {
        $errors = [];
        $library = app(QuestionLibrary::class);
        $library->parseAll($library->files(database_path('knowledge-questions')), $errors);

        $this->assertSame([], $errors);
    }
}
