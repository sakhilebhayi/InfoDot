<?php

namespace App\Support\Processes;

use Illuminate\Support\Str;

/**
 * Skills to business (owner brief 2026-12-26): what a person can already do, in the words they would use, and the business it can become.
 * The entries are in database/skills/catalogue.php. find() matches what someone types ("I know how to install CCTV cameras") against the
 * things they can do, the equipment they use and the problems they solve. The page is App\Http\Controllers\SkillsController; what a
 * visitor may see of an entry is decided in App\Services\Skills\SkillFinder, because an entry can be here before its content is published.
 */
final class SkillCatalogue
{
    /** Words that do not tell one skill from another. "Fix" and "install" are here because almost every trade does both: the thing worked on decides. */
    private const FILLER = ['i', 'im', 'am', 'me', 'we', 'you', 'your', 'our', 'be', 'was', 'as', 'so', 'if', 'own', 'like', 'love', 'some', 'any', 'things', 'thing', 'sell', 'selling', 'sale', 'sales', 'produce', 'product', 'products', 'manager', 'manage', 'managing', 'management', 'creative', 'industry', 'industries', 'entertainment', 'can', 'could', 'know', 'how', 'to', 'do', 'does', 'a', 'an', 'the', 'and', 'or', 'of', 'for', 'from', 'in', 'on', 'at', 'up', 'by', 'my',
        'with', 'work', 'job', 'good', 'want', 'business', 'start', 'starting', 'it', 'is', 'are', 'that', 'have', 'has', 'but', 'not', 'every', 'needs', 'need', 'people', 'customers', 'small', 'new',
        'install', 'installing', 'installation', 'fix', 'fixing', 'repair', 'repairing', 'build', 'building', 'make', 'making', 'set', 'setting', 'look', 'looking', 'after', 'test', 'testing',
        'service', 'servicing', 'maintain', 'maintaining', 'maintenance', 'broken', 'old', 'two', 'there', 'enough', 'reach'];

    /** Words that lead to the wrong business: where the work is done ("I build houses" is not renting a house out for films), "play" (a guitar, a match, a stage) and "beauty" (products, or a pageant). In the form terms() gives. */
    public const MISLEADING = ['hous', 'hom', 'offic', 'shop', 'play', 'beauty'];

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
        return self::rank($words, self::all());
    }

    /**
     * What a person can do says more about the business than a tool that several trades share, so it counts for more. So does a word that
     * few businesses use: in "I play guitar" the guitar decides.
     *
     * @template TKey of array-key
     *
     * @param  array<TKey, array{name: string, can: list<string>, equipment: list<string>, problems: list<string>, ...}>  $entries
     * @return list<TKey> the keys of the entries that fit, the best match first, without the ones that fit far less well than the best
     */
    public static function rank(string $words, array $entries): array
    {
        $asked = array_values(array_diff(self::terms($words), self::MISLEADING));
        $weights = [];

        foreach ($entries as $key => $entry) {
            foreach ([[1, $entry['equipment']], [2, $entry['problems']], [4, $entry['can']], [6, [$entry['name']]]] as [$weight, $texts]) {
                foreach (self::matched($asked, implode(' ', $texts)) as $word) {
                    $weights[$word][$key] = ($weights[$word][$key] ?? 0) + $weight;
                }
            }
        }

        return self::best($weights);
    }

    /**
     * Adds up what each word found, each word sharing its worth between everything it found.
     *
     * @template TKey of array-key
     *
     * @param  array<array-key, array<TKey, int>>  $weights  what each word found, and how much each counts
     * @return list<TKey> the best first, without anything worth half the best or less
     */
    public static function best(array $weights): array
    {
        $scores = [];
        foreach ($weights as $found) {
            foreach ($found as $key => $weight) {
                $scores[$key] = ($scores[$key] ?? 0) + $weight / count($found);
            }
        }

        arsort($scores);
        $half = $scores === [] ? 0 : max($scores) / 2;

        return array_keys(array_filter($scores, static fn (float|int $score): bool => $score > $half));
    }

    /**
     * @param  list<string>  $asked
     * @return list<string> the asked words that the text has
     */
    public static function matched(array $asked, string $text): array
    {
        $terms = self::terms($text);

        return array_values(array_filter($asked, static fn (string $word): bool => array_any($terms, static fn (string $term): bool => self::same($word, $term))));
    }

    /** "Photos" and "photography", or "electrical" and "electrician", are one skill: a word of five letters or more matches one it begins, and so do two words that begin with the same eight letters. */
    private static function same(string $word, string $term): bool
    {
        return $word === $term
            || (min(strlen($word), strlen($term)) >= 5 && (str_starts_with($word, $term) || str_starts_with($term, $word)))
            || (strlen($word) >= 8 && strncmp($word, $term, 8) === 0);
    }

    /** @return list<string> the words that matter, once each, in a form where "installing cameras" and "install a camera" are the same */
    public static function terms(string $text): array
    {
        // "Care" would otherwise be read as "car", and "I build houses" has no word left that says building is the work.
        $text = (string) preg_replace(['/\b(care|cares|caring|carer|carers)\b/i', '/\bbuild(ing|er|ers|s)?\s+(\w+\s+)?(houses?|homes?)\b/i'], ['caregiving', 'construction'], $text);
        $words = preg_split('/[^a-z0-9]+/', Str::lower(str_replace(["'", '-'], ['', ''], Str::ascii($text))), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_map(
            static fn (string $word): string => (string) preg_replace('/(?<=[a-z]{3})(ing|ers|er|es|ed|s|e)$/', '', $word),
            array_diff($words, self::FILLER),
        )));
    }
}
