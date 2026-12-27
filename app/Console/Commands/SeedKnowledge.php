<?php

namespace App\Console\Commands;

use App\Services\Knowledge\KnowledgeSeeder;
use Illuminate\Console\Command;
use Symfony\Component\Finder\Finder;

/**
 * R-14: publishes the curated business-knowledge entries in database/knowledge/ under the official InfoDot account.
 * Validation is fail-closed: one bad file and nothing at all is written. Safe to run again — entries update in place
 * by their key. Run with --dry first on the host. With --only, just the named guides are published and the account's
 * other solutions keep the visibility they have.
 */
class SeedKnowledge extends Command
{
    protected $signature = 'knowledge:seed
        {--dry : Parse and validate only; write nothing}
        {--dir= : Read entries from this folder instead of database/knowledge}
        {--only= : Publish only these guides: their keys, with commas between them}
        {--force : Publish a new entry even when a community solution already has the same title}';

    protected $description = 'Publish the curated library entries in database/knowledge under the official InfoDot account (R-14)';

    public function handle(KnowledgeSeeder $seeder): int
    {
        $dir = (string) ($this->option('dir') ?: database_path('knowledge'));

        if (! is_dir($dir)) {
            $this->error('No such folder: '.$dir);

            return self::FAILURE;
        }

        $files = [];
        foreach (Finder::create()->files()->in($dir)->name('*.md')->sortByName() as $file) {
            $files[] = $file->getRealPath();
        }

        if ($files === []) {
            $this->warn('No entry files (*.md) under '.$dir.'.');

            return self::SUCCESS;
        }

        $errors = [];
        $entries = $seeder->parseAll($files, $errors);

        if ($errors !== []) {
            foreach ($errors as $error) {
                $this->error($error);
            }
            $this->error(count($errors).' problem(s). Nothing was written.');

            return self::FAILURE;
        }

        // Guides still waiting for a professional reader sit in the same folder, so a correction names what it publishes.
        $only = array_filter(array_map(trim(...), explode(',', (string) $this->option('only'))));
        if ($only !== []) {
            $unknown = array_diff($only, array_column($entries, 'key'));
            if ($unknown !== []) {
                $this->error('No guide file has this key: '.implode(', ', $unknown).'. Nothing was written.');

                return self::FAILURE;
            }
            $entries = array_filter($entries, static fn (array $entry): bool => in_array($entry['key'], $only, true));
        }

        if ($this->option('dry')) {
            foreach ($entries as $entry) {
                $this->line(sprintf('ok  %-40s %s (%d steps, topics: %s)', $entry['key'], $entry['title'], count($entry['steps']), implode(', ', $entry['topics'])));
            }
            $this->info(count($entries).' entries parse and validate. Nothing was written (--dry).');

            return self::SUCCESS;
        }

        $official = $seeder->officialAccount();
        $skipped = 0;

        foreach ($entries as $entry) {
            $outcome = $seeder->publish($entry, $official, (bool) $this->option('force'));
            $skipped += str_starts_with($outcome, 'skipped') ? 1 : 0;
            $this->line(sprintf('%-40s %s', $entry['key'], $outcome));
        }

        $madePublic = $only === [] ? $seeder->publiciseAll($official) : 0;
        if ($madePublic > 0) {
            $this->line(sprintf('%d other solution(s) of this account were not public and are now.', $madePublic));
        }

        $this->info(sprintf('%d entries processed as %s (#%d), %d skipped.', count($entries), $official->name, $official->id, $skipped));

        return self::SUCCESS;
    }
}
