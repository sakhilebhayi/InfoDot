<?php

namespace App\Support\Processes;

use Illuminate\Support\Str;

/**
 * Skills to business (owner brief 2026-12-26): what a person can already do, in the words they would use, and the business it can become.
 * The entries are in database/skills/catalogue.php. find() matches what someone types ("I know how to install CCTV cameras") against the
 * things they can do, the equipment they use and the problems they solve. No page uses it yet; the search page is the plan's next part.
 */
final class SkillCatalogue
{
    /** Words that do not tell one skill from another. "Fix" and "install" are here because almost every trade does both: the thing worked on decides. */
    private const FILLER = ['i', 'im', 'am', 'can', 'could', 'know', 'how', 'to', 'do', 'does', 'a', 'an', 'the', 'and', 'or', 'of', 'for', 'from', 'in', 'on', 'at', 'up', 'by', 'my',
        'with', 'work', 'job', 'good', 'want', 'business', 'start', 'it', 'is', 'are', 'that', 'have', 'has', 'but', 'not', 'every', 'needs', 'need', 'people', 'customers', 'small', 'new',
        'install', 'installing', 'installation', 'fix', 'fixing', 'repair', 'repairing', 'build', 'building', 'make', 'making', 'set', 'setting', 'look', 'looking', 'after', 'test', 'testing',
        'service', 'servicing', 'maintain', 'maintaining', 'maintenance', 'broken', 'old', 'two', 'there', 'enough', 'reach'];

    /**
     * @return array<string, array{name: string, industry: string, start: string, run: string, guide: string, restricted: ?string, can: list<string>, equipment: list<string>, problems: list<string>}>
     */
    public static function all(): array
    {
        return require database_path('skills/catalogue.php');
    }

    /** @return list<string> the keys of the businesses that fit, the best match first; empty when nothing fits */
    public static function find(string $words): array
    {
        $asked = self::terms($words);
        $scores = [];

        foreach (self::all() as $key => $entry) {
            // What a person can do says more about the business than a tool that several trades share.
            $scores[$key] = 3 * count(array_intersect($asked, self::terms($entry['name'].' '.implode(' ', $entry['can']))))
                + 2 * count(array_intersect($asked, self::terms(implode(' ', $entry['problems']))))
                + count(array_intersect($asked, self::terms(implode(' ', $entry['equipment']))));
        }

        $scores = array_filter($scores);
        arsort($scores);

        return array_keys($scores);
    }

    /** @return list<string> the words that matter, once each, in a form where "installing cameras" and "install a camera" are the same */
    private static function terms(string $text): array
    {
        $words = preg_split('/[^a-z0-9]+/', Str::lower(str_replace(["'", '-'], ['', ''], Str::ascii($text))), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_map(
            static fn (string $word): string => (string) preg_replace('/(?<=[a-z]{3})(ing|ers|er|es|ed|s|e)$/', '', $word),
            array_diff($words, self::FILLER),
        )));
    }
}
