<?php

namespace App\Console\Commands;

use App\Services\Knowledge\LinkRecord;
use App\Services\Knowledge\QuestionLibrary;
use App\Support\KnowledgeCentre;
use Illuminate\Console\Command;

/**
 * The public questions library (owner brief 2026-12-13): publishes the researched questions in
 * database/knowledge-questions/ under the official InfoDot account, each with its accepted official answer. One bad
 * file and nothing at all is written; entries update in place by their key. Run with --dry first on the host.
 */
class SeedLibraryQuestions extends Command
{
    protected $signature = 'knowledge:questions
        {--dry : Parse and check only; write nothing}
        {--dir= : Read entries from this folder instead of database/knowledge-questions}
        {--only= : Publish only these questions: their keys, with commas between them}
        {--force : Publish a new question even when a community question already asks the same}';

    protected $description = 'Publish the researched library questions in database/knowledge-questions under the official InfoDot account';

    public function handle(QuestionLibrary $library): int
    {
        $dir = (string) ($this->option('dir') ?: database_path('knowledge-questions'));
        $files = $library->files($dir);

        if ($files === []) {
            $this->warn('No question files (*.md) under '.$dir.'.');

            return self::SUCCESS;
        }

        $errors = [];
        $entries = $library->parseAll($files, $errors);

        if ($errors !== []) {
            foreach ($errors as $error) {
                $this->error($error);
            }
            $this->error(count($errors).' problem(s). Nothing was written.');

            return self::FAILURE;
        }

        // Answers still waiting for a professional reader sit in the same folder, so a correction names what it publishes.
        $only = array_filter(array_map(trim(...), explode(',', (string) $this->option('only'))));
        if ($only !== []) {
            $unknown = array_diff($only, array_column($entries, 'key'));
            if ($unknown !== []) {
                $this->error('No question file has this key: '.implode(', ', $unknown).'. Nothing was written.');

                return self::FAILURE;
            }
            $entries = array_filter($entries, static fn (array $entry): bool => in_array($entry['key'], $only, true));
        }

        if ($this->option('dry')) {
            foreach ($entries as $entry) {
                $this->line(sprintf('ok  %-50s %s', $entry['key'], QuestionLibrary::describe($entry)));
            }
            $this->info(count($entries).' questions parse and check. Nothing was written (--dry).');

            return self::SUCCESS;
        }

        $official = $library->officialAccount();
        $skipped = 0;

        foreach ($entries as $entry) {
            $outcome = $library->publish($entry, $official, (bool) $this->option('force'));
            $skipped += str_starts_with($outcome, 'skipped') ? 1 : 0;
            $this->line(sprintf('%-50s %s', $entry['key'], $outcome));
        }

        // The knowledge centre lists the library; it is rebuilt from what was just published.
        KnowledgeCentre::forget();

        // The links these questions name go into the record at once, not at the next deploy.
        app(LinkRecord::class)->rebuild();

        $this->info(sprintf('%d questions processed as %s (#%d), %d skipped.', count($entries), $official->name, $official->id, $skipped));

        return self::SUCCESS;
    }
}
