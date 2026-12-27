<?php

namespace Tests\Feature\Knowledge;

use App\Services\Knowledge\KnowledgeSeeder;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Refactoring Phase 3c: every rule a library entry file must meet, with the exact words each broken rule gives the
 * author, pinned before KnowledgeSeeder::parseFile() is broken into steps. Parsing only: nothing is published.
 */
class KnowledgeEntryRulesTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/knowledge-rules-'.uniqid());
        File::makeDirectory($this->dir, 0755, true);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private const FIELDS = [
        'key' => 'good-entry',
        'title' => 'Keep business money apart',
        'topics' => 'Money and cash flow | Starting a business',
        'tags' => 'bookkeeping, bank account',
        'duration' => '2',
        'duration_type' => 'hours',
        'evidence' => 'Best practice.',
    ];

    private const BODY = "A summary of the entry.\n\n## Open an account\nTake your documents to the bank.\n\n## Sources and further reading\nSARS: https://www.sars.gov.za/. Last reviewed: 2026-10-30.\n";

    /** @param array<string, string|null> $fields null leaves the field out */
    private function write(array $fields = [], string $body = self::BODY, string $file = 'good-entry'): string
    {
        $front = '';
        foreach (array_merge(self::FIELDS, $fields) as $k => $v) {
            if ($v !== null) {
                $front .= $k.': '.$v."\n";
            }
        }
        $path = $this->dir.'/'.$file.'.md';
        File::put($path, "---\n".$front."---\n".$body);

        return $path;
    }

    /** @return array{0: ?array<string, mixed>, 1: list<string>} */
    private function parse(string $path): array
    {
        $errors = [];
        $entry = app(KnowledgeSeeder::class)->parseFile($path, $errors);

        return [$entry, $errors];
    }

    public function test_a_good_entry_is_read_field_for_field(): void
    {
        [$entry, $errors] = $this->parse($this->write([], "A summary of the entry.\r\n\r\n## Open an account\r\nTake your documents.\r\n\r\n## Sources\r\nhttps://x.example - Last reviewed: 2026-10-30.\r\n"));

        $this->assertSame([], $errors);
        $this->assertSame([
            'key' => 'good-entry',
            'title' => 'Keep business money apart',
            'topics' => ['Money and cash flow', 'Starting a business'],
            'tags' => 'bookkeeping, bank account',
            'duration' => 2,
            'duration_type' => 'hours',
            'evidence' => 'Best practice.',
            'description' => "A summary of the entry.\n\nEvidence: Best practice.",
            'steps' => [
                ['heading' => 'Open an account', 'body' => 'Take your documents.'],
                ['heading' => 'Sources', 'body' => 'https://x.example - Last reviewed: 2026-10-30.'],
            ],
        ], $entry);
    }

    public function test_blank_front_matter_lines_are_ignored_and_an_empty_summary_is_just_the_evidence(): void
    {
        $path = $this->dir.'/good-entry.md';
        File::put($path, "---\nkey: good-entry\n\ntitle: Keep business money apart\ntopics: Money\ntags: a, b, c\nduration: 1\nduration_type: days\nevidence: Best practice.\n---\n## Step\nDo it.\n\n## Sources\nhttps://x.example Last reviewed: 2026-10-30.\n");

        [$entry, $errors] = $this->parse($path);

        $this->assertSame([], $errors);
        $this->assertSame('Evidence: Best practice.', $entry['description']);
    }

    public function test_a_file_without_front_matter_says_so(): void
    {
        $path = $this->dir.'/good-entry.md';
        File::put($path, "Just text.\n");

        $this->assertSame([null, ['good-entry.md: no front matter (the file must start with --- ... --- lines).']], $this->parse($path));
    }

    public function test_a_front_matter_line_that_is_not_a_field_stops_at_once(): void
    {
        $path = $this->dir.'/good-entry.md';
        File::put($path, "---\nkey: good-entry\nNot A Field\n---\nSummary.\n");

        $this->assertSame([null, ['good-entry.md: front-matter line not understood: "Not A Field".']], $this->parse($path));
    }

    public function test_every_missing_field_is_named_and_nothing_else_is_checked(): void
    {
        [$entry, $errors] = $this->parse($this->write(['title' => null, 'tags' => '', 'evidence' => null], 'no sections'));

        $this->assertNull($entry);
        $this->assertSame([
            'good-entry.md: front matter is missing "title".',
            'good-entry.md: front matter is missing "tags".',
            'good-entry.md: front matter is missing "evidence".',
        ], $errors);
    }

    /** @return array<string, array{0: array<string, string|null>, 1: string, 2: string, 3: list<string>}> */
    public static function brokenRules(): array
    {
        $body = self::BODY;

        return [
            'key with capitals' => [['key' => 'Good-Entry'], $body, 'Good-Entry', ['Good-Entry.md: key must be 3-81 characters of lower-case letters, digits and hyphens.']],
            'key too short' => [['key' => 'ab'], $body, 'ab', ['ab.md: key must be 3-81 characters of lower-case letters, digits and hyphens.']],
            'key not the file name' => [['key' => 'other-entry'], $body, 'good-entry', ['good-entry.md: key must match the file name ("other-entry" vs "good-entry").']],
            'title too short' => [['title' => 'Hi'], $body, 'good-entry', ['good-entry.md: title must be 3-255 characters.']],
            'title too long' => [['title' => str_repeat('a', 256)], $body, 'good-entry', ['good-entry.md: title must be 3-255 characters.']],
            'only bars for topics' => [['topics' => '| |'], $body, 'good-entry', ['good-entry.md: 1-3 topics, separated by "|".']],
            'four topics' => [['topics' => 'One a | Two b | Three | Four'], $body, 'good-entry', ['good-entry.md: 1-3 topics, separated by "|".']],
            'topic too short' => [['topics' => 'Ok topic | ab'], $body, 'good-entry', ['good-entry.md: topic name "ab" must be 3-60 characters.']],
            'topic with no letters' => [['topics' => '!!!'], $body, 'good-entry', ['good-entry.md: topic name "!!!" must be 3-60 characters.']],
            'tags too short' => [['tags' => 'ab'], $body, 'good-entry', ['good-entry.md: tags must be 3-255 characters.']],
            'duration not whole' => [['duration' => '1.5'], $body, 'good-entry', ['good-entry.md: duration must be a whole number from 1 to 10000.']],
            'duration zero' => [['duration' => '0'], $body, 'good-entry', ['good-entry.md: duration must be a whole number from 1 to 10000.']],
            'duration too big' => [['duration' => '10001'], $body, 'good-entry', ['good-entry.md: duration must be a whole number from 1 to 10000.']],
            'duration type unknown' => [['duration_type' => 'aeons'], $body, 'good-entry', ['good-entry.md: duration_type must be one of hours, days, weeks, months, years, infinite.']],
            'summary too long' => [[], str_repeat('a', 20000)."\n\n## A\nB.\n\n## Sources\nhttps://x Last reviewed: 1.\n", 'good-entry', ['good-entry.md: the summary before the first "## " must be 3-20000 characters.']],
            'empty step body' => [[], "S.\n\n## Empty\n\n## Sources\nhttps://x Last reviewed: 1.\n", 'good-entry', ['good-entry.md: the body under "Empty" is empty or over 5000 characters.']],
            'step body too long' => [[], "S.\n\n## Long\n".str_repeat('a', 5001)."\n\n## Sources\nhttps://x Last reviewed: 1.\n", 'good-entry', ['good-entry.md: the body under "Long" is empty or over 5000 characters.']],
            'step heading too long' => [[], "S.\n\n## ".str_repeat('h', 256)."\nBody.\n\n## Sources\nhttps://x Last reviewed: 1.\n", 'good-entry', ['good-entry.md: a step heading is empty or over 255 characters.']],
            'one section only' => [[], "S.\n\n## Sources\nhttps://x Last reviewed: 1.\n", 'good-entry', ['good-entry.md: 2-50 "## " sections (the guidance, then the sources).']],
            'last section not the sources' => [[], "S.\n\n## A\nB.\n\n## Reading\nhttps://x Last reviewed: 1.\n", 'good-entry', ['good-entry.md: the last section must be the sources (heading starting with "Sources").']],
            'sources without a link' => [[], "S.\n\n## A\nB.\n\n## Sources\nNone. Last reviewed: 1.\n", 'good-entry', ['good-entry.md: the sources section has no link.']],
            'sources without a review date' => [[], "S.\n\n## A\nB.\n\n## Sources\nhttps://x\n", 'good-entry', ['good-entry.md: the sources section must say when the entry was last reviewed ("Last reviewed: ...").']],
            'a long dash' => [[], "S.\n\n## A\nPay on time \u{2014} or else.\n\n## Sources\nhttps://x Last reviewed: 1.\n", 'good-entry', ['good-entry.md: has a long dash (use a comma, a colon or a full stop).']],
            'a short long dash in a range' => [['title' => "Pay in 1\u{2013}3 days"], self::BODY, 'good-entry', ['good-entry.md: has a long dash (use a comma, a colon or a full stop).']],
            'a hyphen as a dash' => [[], "S.\n\n## A\nPay on time - or else.\n\n## Sources\nhttps://x Last reviewed: 1.\n", 'good-entry', ['good-entry.md: has a hyphen used as a dash (use a comma, a colon or a full stop).']],
            'the word free' => [['tags' => 'Toll-FREE numbers'], self::BODY, 'good-entry', ['good-entry.md: uses the word "free" (owner rule: no price talk).']],
            'all three wording rules' => [[], "S \u{2014} free.\n\n## A\nB - c.\n\n## Sources\nhttps://x Last reviewed: 1.\n", 'good-entry', [
                'good-entry.md: has a long dash (use a comma, a colon or a full stop).',
                'good-entry.md: has a hyphen used as a dash (use a comma, a colon or a full stop).',
                'good-entry.md: uses the word "free" (owner rule: no price talk).',
            ]],
            'several at once, in order' => [['title' => 'Hi', 'duration' => '0', 'duration_type' => 'aeons'], "S.\n\n## Sources\nhttps://x Last reviewed: 1.\n", 'good-entry', [
                'good-entry.md: title must be 3-255 characters.',
                'good-entry.md: duration must be a whole number from 1 to 10000.',
                'good-entry.md: duration_type must be one of hours, days, weeks, months, years, infinite.',
                'good-entry.md: 2-50 "## " sections (the guidance, then the sources).',
            ]],
        ];
    }

    /**
     * @param  array<string, string|null>  $fields
     * @param  list<string>  $expected
     */
    #[DataProvider('brokenRules')]
    public function test_a_broken_rule_is_explained_in_these_words_and_the_entry_refused(array $fields, string $body, string $file, array $expected): void
    {
        [$entry, $errors] = $this->parse($this->write($fields, $body, $file));

        $this->assertNull($entry);
        $this->assertSame($expected, $errors);
    }

    public function test_links_and_list_bullets_and_words_that_only_contain_free_pass_the_wording_rules(): void
    {
        $body = "A freelancer keeps freedom of choice.\n\n## Steps\n- first item\n- well-known second item\n\n## Sources\nGuide: https://example.org/free-tools\u{2014}2026 Last reviewed: 1.\n";
        [$entry, $errors] = $this->parse($this->write([], $body));

        $this->assertNotNull($entry);
        $this->assertSame([], $errors);
    }

    public function test_errors_from_earlier_files_are_kept_and_only_this_files_own_refuse_it(): void
    {
        $errors = ['an earlier file: something.'];
        $entry = app(KnowledgeSeeder::class)->parseFile($this->write(), $errors);

        $this->assertNotNull($entry);
        $this->assertSame(['an earlier file: something.'], $errors);
    }
}
