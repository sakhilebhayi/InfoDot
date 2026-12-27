<?php

namespace App\Services\Knowledge;

use App\Models\Answer;
use App\Models\Questions;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Finder\Finder;

/**
 * The public questions library (owner brief 2026-12-13, ~/Dot/briefs/INFODOT_PUBLIC_QA_LIBRARY.md): researched questions
 * in database/knowledge-questions/ are published as public questions of the official InfoDot account, each with one
 * accepted official answer. Each file's `key` is written to questions.seed_key, so a second run updates in place.
 *
 * The whole batch is checked before anything is written: one bad file stops the run. Every process, platform,
 * solution and related question an entry names must exist, the answer must carry its sources and the date it was last
 * reviewed, and the house wording rules hold (no long dashes, never "free", never "team"). Two entries that ask the
 * same thing are refused. Publishing writes the rows directly: it awards no points and sends no notice or mail.
 */
class QuestionLibrary
{
    public const AUDIENCES = ['starting', 'running', 'growing'];

    public const LEVELS = ['beginner', 'experienced'];

    public const JURISDICTIONS = ['General', 'South Africa'];

    private const REQUIRED = ['key', 'question', 'topics', 'audience', 'level', 'jurisdiction', 'specialist_review'];

    private const MAX_DESCRIPTION = 2000;

    private const MAX_ANSWER = 20000;

    /** Words that do not change what a question asks, left out when comparing two questions. */
    private const FILLER = ['how', 'do', 'does', 'i', 'my', 'a', 'an', 'the', 'to', 'what', 'is', 'are', 'should', 'can', 'could',
        'for', 'of', 'in', 'and', 'with', 'when', 'why', 'it', 'me', 'you', 'your', 'on', 'at', 'be', 'if', 'know', 'whether'];

    /** Two questions sharing this much of what they ask are the same question. */
    private const SAME_QUESTION = 0.8;

    public function __construct(private readonly KnowledgeSeeder $seeder) {}

    /** @return list<string> every entry file under $dir, in name order */
    public function files(string $dir): array
    {
        if (! is_dir($dir)) {
            return [];
        }

        $files = [];
        foreach (Finder::create()->files()->in($dir)->name('*.md')->sortByName() as $file) {
            $files[] = (string) $file->getRealPath();
        }

        return $files;
    }

    /**
     * Read and check every entry; $errors collects "file: problem" lines and the caller publishes nothing while it is
     * non-empty.
     *
     * @param  list<string>  $files
     * @param  list<string>  $errors
     * @return list<array{key: string, question: string, topics: list<string>, description: string, answer: string, library: array<string, mixed>}>
     */
    public function parseAll(array $files, array &$errors): array
    {
        $entries = [];
        $names = [];

        foreach ($files as $file) {
            $entry = $this->parseFile($file, $errors);
            if ($entry === null) {
                continue;
            }
            if (isset($names[$entry['key']])) {
                $errors[] = basename($file).': key "'.$entry['key'].'" is already used by '.$names[$entry['key']].'.';

                continue;
            }
            $names[$entry['key']] = basename($file);
            $entries[] = $entry;
        }

        $this->checkRelated($entries, $errors);
        $this->checkSameQuestion($entries, $errors);

        return $entries;
    }

    /**
     * @param  list<string>  $errors
     * @return array{key: string, question: string, topics: list<string>, description: string, answer: string, library: array<string, mixed>}|null
     */
    public function parseFile(string $file, array &$errors): ?array
    {
        $name = basename($file);
        $raw = str_replace("\r\n", "\n", (string) file_get_contents($file));
        $read = $this->seeder->frontMatter($name, $raw, $errors);
        if ($read === null) {
            return null;
        }

        [$fields, $text] = $read;
        $bad = count($errors);

        foreach (self::REQUIRED as $required) {
            if (($fields[$required] ?? '') === '') {
                $errors[] = $name.': front matter is missing "'.$required.'".';
            }
        }
        if (count($errors) > $bad) {
            return null;
        }

        // What people read: the question, the context and the answer. Topic names ("People and teams") are the catalogue's own.
        $this->checkWording($name, $fields['question']."\n".$text, $errors);
        $library = $this->checkFields($name, pathinfo($file, PATHINFO_FILENAME), $fields, $errors);
        [$description, $answer, $reviewed] = $this->sections($name, $text, $errors);
        $library['last_reviewed'] = $reviewed;

        if (count($errors) > $bad) {
            return null;
        }

        return [
            'key' => $fields['key'],
            'question' => $fields['question'],
            'topics' => $this->list($fields['topics']),
            'description' => $description,
            'answer' => $answer,
            'library' => $library,
        ];
    }

    /**
     * @param  array<string, string>  $fields
     * @param  list<string>  $errors
     * @return array<string, mixed>
     */
    private function checkFields(string $name, string $fileName, array $fields, array &$errors): array
    {
        $key = $fields['key'];
        if (! preg_match('/\A[a-z0-9][a-z0-9-]{2,118}\z/', $key)) {
            $errors[] = $name.': key must be 3-119 characters of lower-case letters, digits and hyphens.';
        }
        if ($key !== $fileName) {
            $errors[] = $name.': key must match the file name ("'.$key.'" vs "'.$fileName.'").';
        }

        $question = $fields['question'];
        if (mb_strlen($question) < 10 || mb_strlen($question) > 255) {
            $errors[] = $name.': the question must be 10-255 characters.';
        }
        if (! str_ends_with($question, '?')) {
            $errors[] = $name.': the question must end with a question mark.';
        }

        $topics = $this->list($fields['topics']);
        if (count($topics) < 1 || count($topics) > Topic::MAX_PER_ITEM) {
            $errors[] = $name.': 1-'.Topic::MAX_PER_ITEM.' topics, separated by "|".';
        }

        $this->oneOf($name, 'audience', $fields['audience'], self::AUDIENCES, $errors);
        $this->oneOf($name, 'level', $fields['level'], self::LEVELS, $errors);
        $this->oneOf($name, 'jurisdiction', $fields['jurisdiction'], self::JURISDICTIONS, $errors);
        $this->oneOf($name, 'specialist_review', $fields['specialist_review'], ['yes', 'no'], $errors);

        $processes = $this->list($fields['processes'] ?? '');
        $known = $this->processSlugs();
        foreach ($processes as $process) {
            if (! isset($known[$process])) {
                $errors[] = $name.': process "'.$process.'" is not in the process library.';
            }
        }

        $platforms = $this->list($fields['platforms'] ?? '');
        $live = $this->platformNames();
        foreach ($platforms as $platform) {
            if (! isset($live[$platform])) {
                $errors[] = $name.': platform "'.$platform.'" is not a Dot platform (use the names in config/ecosystem.php).';
            }
        }

        $solutions = $this->list($fields['solutions'] ?? '');
        $entries = $this->solutionKeys();
        foreach ($solutions as $solution) {
            if (! isset($entries[$solution])) {
                $errors[] = $name.': solution "'.$solution.'" is not in database/knowledge.';
            }
        }

        return [
            'audience' => $fields['audience'],
            'level' => $fields['level'],
            'jurisdiction' => $fields['jurisdiction'],
            'specialist_review' => $fields['specialist_review'] === 'yes',
            'processes' => $processes,
            'platforms' => $platforms,
            'solutions' => $solutions,
            'related' => $this->list($fields['related'] ?? ''),
        ];
    }

    /**
     * The context before the first "## " heading, then "## Answer" and "## Sources" (in that order, nothing else). The
     * answer people read is the answer followed by its sources.
     *
     * @param  list<string>  $errors
     * @return array{0: string, 1: string, 2: string}
     */
    private function sections(string $name, string $text, array &$errors): array
    {
        $parts = preg_split('/^## +/m', $text) ?: [];
        $description = trim((string) array_shift($parts));
        $found = [];
        foreach ($parts as $part) {
            $heading = trim((string) strtok($part, "\n"));
            $found[$heading] = trim((string) substr($part, strlen((string) strtok($part, "\n"))));
        }

        if (mb_strlen($description) < 10 || mb_strlen($description) > self::MAX_DESCRIPTION) {
            $errors[] = $name.': the context before "## Answer" must be 10-'.self::MAX_DESCRIPTION.' characters.';
        }

        $answer = $found['Answer'] ?? '';
        $sources = $found['Sources'] ?? null;
        $reviewed = '';

        if ($answer === '') {
            $errors[] = $name.': needs an "## Answer" section.';
        }
        if ($sources === null) {
            $errors[] = $name.': needs a "## Sources" section after the answer.';
        } elseif (! str_contains($sources, 'https://')) {
            $errors[] = $name.': the sources section has no link.';
        } elseif (! preg_match('/^Last reviewed: (\d{4}-\d{2}-\d{2})$/m', $sources, $m)) {
            $errors[] = $name.': the sources section must end with "Last reviewed: YYYY-MM-DD".';
        } else {
            $reviewed = $m[1];
        }
        foreach (array_diff(array_keys($found), ['Answer', 'Sources']) as $other) {
            $errors[] = $name.': unexpected section "## '.$other.'" (only "## Answer" and "## Sources"; use plain lines inside the answer).';
        }

        $body = $answer."\n\nSources\n".$sources;
        if (mb_strlen($body) > self::MAX_ANSWER) {
            $errors[] = $name.': the answer with its sources is over '.self::MAX_ANSWER.' characters.';
        }

        return [$description, trim($body), $reviewed];
    }

    /** @param list<string> $errors */
    private function checkWording(string $name, string $raw, array &$errors): void
    {
        $prose = (string) preg_replace('#https?://\S+#', '', $raw);

        if (preg_match('/[\x{2013}\x{2014}]/u', $prose)) {
            $errors[] = $name.': has a long dash (use a comma, a colon or a full stop).';
        }
        if (preg_match('/\bfree\b(?! State\b)/i', $prose)) {
            $errors[] = $name.': uses the word "free" (owner rule: no price talk).';
        }
        if (preg_match('/\bteams?\b/i', $prose)) {
            $errors[] = $name.': uses the word "team" (say the people, the staff or the business).';
        }
    }

    /**
     * @param  list<array{key: string, library: array<string, mixed>}>  $entries
     * @param  list<string>  $errors
     */
    private function checkRelated(array $entries, array &$errors): void
    {
        $keys = array_flip(array_map(fn (array $e): string => $e['key'], $entries));
        foreach ($entries as $entry) {
            foreach ((array) $entry['library']['related'] as $related) {
                if (! isset($keys[$related])) {
                    $errors[] = $entry['key'].'.md: related question "'.$related.'" is not in the library.';
                }
            }
        }
    }

    /**
     * @param  list<array{key: string, question: string}>  $entries
     * @param  list<string>  $errors
     */
    private function checkSameQuestion(array $entries, array &$errors): void
    {
        $words = [];
        foreach ($entries as $entry) {
            $mine = $this->meaningWords($entry['question']);
            foreach ($words as $key => $theirs) {
                if ($this->overlap($mine, $theirs) >= self::SAME_QUESTION) {
                    $errors[] = $entry['key'].'.md: asks the same as '.$key.' ("'.$entry['question'].'"). Merge the two.';
                }
            }
            $words[$entry['key']] = $mine;
        }
    }

    /** @return array<string, true> */
    private function meaningWords(string $question): array
    {
        $words = preg_split('/[^a-z0-9]+/', mb_strtolower($question), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_fill_keys(array_diff($words, self::FILLER), true);
    }

    /**
     * @param  array<string, true>  $a
     * @param  array<string, true>  $b
     */
    private function overlap(array $a, array $b): float
    {
        $union = count($a + $b);

        return $union === 0 ? 1.0 : count(array_intersect_key($a, $b)) / $union;
    }

    /**
     * @param  list<string>  $allowed
     * @param  list<string>  $errors
     */
    private function oneOf(string $name, string $field, string $value, array $allowed, array &$errors): void
    {
        if (! in_array($value, $allowed, true)) {
            $errors[] = $name.': '.$field.' must be one of '.implode(', ', $allowed).'.';
        }
    }

    /** @return list<string> */
    private function list(string $value): array
    {
        return array_values(array_filter(array_map('trim', explode('|', $value)), fn (string $v): bool => $v !== ''));
    }

    /** @return array<string, true> the process library, from the template files the migrations load */
    private function processSlugs(): array
    {
        static $slugs = null;
        if ($slugs === null) {
            $slugs = [];
            foreach ((array) glob(database_path('processes/{templates,industry}_*.php'), GLOB_BRACE) as $path) {
                foreach (array_keys((array) require (string) $path) as $slug) {
                    $slugs[(string) $slug] = true;
                }
            }
        }

        return $slugs;
    }

    /** @return array<string, true> */
    private function platformNames(): array
    {
        $names = [];
        foreach ((array) config('ecosystem.platforms', []) as $platform) {
            if (($platform['active'] ?? false) && empty($platform['internal'])) {
                $names[(string) $platform['name']] = true;
            }
        }

        return $names;
    }

    /** @return array<string, true> the solution entry keys in database/knowledge */
    private function solutionKeys(): array
    {
        $keys = [];
        foreach ($this->files(database_path('knowledge')) as $file) {
            $keys[pathinfo($file, PATHINFO_FILENAME)] = true;
        }

        return $keys;
    }

    /**
     * Publish or update one entry: the public question of the official account and its one accepted official answer.
     * Returns 'created', 'updated' or a "skipped: ..." reason. One transaction per entry.
     *
     * @param  array{key: string, question: string, topics: list<string>, description: string, answer: string, library: array<string, mixed>}  $entry
     */
    public function publish(array $entry, User $official, bool $force = false): string
    {
        return DB::transaction(function () use ($entry, $official, $force): string {
            $existing = Questions::withoutGlobalScopes()->where('seed_key', $entry['key'])->first();

            if (! $existing && ! $force) {
                $taken = Questions::withoutGlobalScopes()->whereNull('seed_key')
                    ->whereRaw('LOWER(question) = ?', [mb_strtolower($entry['question'])])->exists();
                if ($taken) {
                    return 'skipped: a community question already asks this. Review it, then rerun with --force to publish anyway.';
                }
            }

            $question = $existing ?? new Questions;
            $question->forceFill([
                'user_id' => $official->id,
                'team_id' => $official->current_team_id,
                'visibility' => 'public',
                'question' => $entry['question'],
                'description' => $entry['description'],
                'status' => 1,
                'seed_key' => $entry['key'],
                'library' => $entry['library'],
            ])->save();

            $answer = Answer::where('question_id', $question->id)->where('user_id', $official->id)->first() ?? new Answer;
            $answer->forceFill([
                'uuid' => $answer->uuid ?? (string) Str::uuid(),
                'question_id' => $question->id,
                'user_id' => $official->id,
                'body' => $entry['answer'],
                'body_hash' => Answer::hashBody($entry['answer']),
                'status' => Answer::PUBLISHED,
                // Written for the library, not the asker answering their own question: it counts as a real answer.
                'is_self_answer' => false,
                'accepted_at' => $answer->accepted_at ?? now(),
                'accepted_by' => $official->id,
            ])->save();

            $question->topics()->sync($this->seeder->topicIds($entry['topics'], $official));

            return $existing ? 'updated' : 'created';
        });
    }

    public function officialAccount(): User
    {
        return $this->seeder->officialAccount();
    }

    /** Used by the console summary. */
    public static function describe(array $entry): string
    {
        return Str::limit($entry['question'], 70).' ['.implode(', ', $entry['topics']).']';
    }
}
