<?php

namespace App\Support;

use App\Models\BusinessKind;
use App\Models\Team;
use App\Support\Processes\SkillCatalogue;
use Illuminate\Support\Str;

/**
 * Guided onboarding G1: the kinds of business of database/journey/kinds.php, with the trades of the skills catalogue, and which of them a
 * business says it is. A kind only says what is usual; what the business says about itself comes first (App\Services\Journey\JourneyFacts).
 *
 * @phpstan-type Kind array{name: string, industry: ?string, words: list<string>, question: ?string, traits: list<string>, start: ?string, run: ?string, restricted: ?string, can: list<string>}
 */
final class BusinessKinds
{
    public const TRAITS = ['stock', 'premises', 'jobs', 'equipment', 'food'];

    /** The level a kind's own process sits at: starting is part of the foundations, the everyday work part of running the business. */
    public const START_LEVEL = 1;

    public const RUN_LEVEL = 3;

    /** The most a search shows. */
    private const LIMIT = 8;

    /** Words that say nothing about the kind of business. */
    private const FILLER = ['a', 'an', 'the', 'i', 'we', 'my', 'our', 'am', 'and', 'or', 'of', 'to', 'for', 'in', 'on', 'at', 'with', 'from', 'business', 'businesses', 'company', 'own', 'run', 'have', 'want', 'start', 'starting', 'do', 'can', 'it', 'is', 'sell', 'selling', 'make', 'small', 'new', 'work', 'service', 'services', 'install', 'fix', 'repair', 'repairs', 'people', 'shop'];

    /** @return array<string, Kind> by key, by name */
    public static function all(): array
    {
        static $all = null;

        if ($all === null) {
            ['kinds' => $kinds, 'trades' => $trades] = require database_path('journey/kinds.php');
            $catalogue = SkillCatalogue::all();
            $blank = ['industry' => null, 'question' => null, 'start' => null, 'run' => null, 'restricted' => null, 'can' => []];

            $all = array_map(fn (array $kind): array => [...$blank, ...$kind], $kinds);
            foreach (array_intersect_key($trades, $catalogue) as $key => $trade) {
                $skill = $catalogue[$key];
                unset($all[$trade['replaces'] ?? ''], $trade['replaces']);
                $all[$key] = [...$blank, 'name' => $skill['name'], 'start' => $skill['start'], 'run' => $skill['run'], 'restricted' => $skill['restricted'], 'can' => $skill['can'], ...$trade];
            }
            uasort($all, fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));
        }

        return $all;
    }

    /** @return Kind|null */
    public static function find(?string $key): ?array
    {
        return self::all()[(string) $key] ?? null;
    }

    /**
     * What a business says it is, the main one first. A kind that is no longer in the file is left out.
     *
     * @return array<string, Kind>
     */
    public static function of(Team $team): array
    {
        $kinds = [];
        foreach (BusinessKind::where('team_id', $team->id)->whereNotNull('kind')->orderByDesc('main')->orderBy('id')->pluck('kind') as $key) {
            if (($kind = self::find((string) $key)) !== null) {
                $kinds[(string) $key] = $kind;
            }
        }

        return $kinds;
    }

    /**
     * What is usual for the business. With two kinds, it is true when it is true of either. Null, not false, while it has not said.
     *
     * @return array{stock: ?bool, premises: ?bool, jobs: ?bool, equipment: ?bool, food: ?bool}
     */
    public static function traitsOf(Team $team): array
    {
        $kinds = self::of($team);
        $has = fn (string $trait): ?bool => $kinds === [] ? null : array_any($kinds, fn (array $kind): bool => in_array($trait, $kind['traits'], true));

        return ['stock' => $has('stock'), 'premises' => $has('premises'), 'jobs' => $has('jobs'), 'equipment' => $has('equipment'), 'food' => $has('food')];
    }

    /**
     * The kinds that fit what someone typed: "salon", "I install cameras", "clothes". A name or a word people use for it counts most, then
     * what a person can do. Best first.
     *
     * @return array<string, Kind>
     */
    public static function search(string $typed): array
    {
        $typed = self::plain($typed);
        $words = explode(' ', $typed);
        $asked = array_values(array_diff($words, self::FILLER));
        // "Shop" says a lot when it is all somebody typed, and little in "coffee shop".
        $asked = $asked === [] ? array_values(array_intersect($words, ['shop', 'repair', 'repairs', 'service', 'services'])) : $asked;

        if ($asked === []) {
            return [];
        }

        $scores = [];
        foreach (self::all() as $key => $kind) {
            $score = 0;
            foreach ([[6, [$kind['name']]], [5, $kind['words']], [1, $kind['can']]] as [$weight, $texts]) {
                $has = explode(' ', self::plain(implode(' ', $texts)));
                $score += $weight * count(array_filter($asked, fn (string $word): bool => array_any($has, fn (string $h): bool => self::same($word, $h))));
            }
            foreach ([$kind['name'], ...$kind['words']] as $phrase) {
                $score += self::plain($phrase) === $typed ? 20 : 0;
            }
            if ($score > 0) {
                $scores[$key] = $score;
            }
        }

        arsort($scores);
        $enough = $scores === [] ? 0 : max($scores) / 3;

        return array_map(fn (string $key): array => self::all()[$key], self::keyed(array_slice(array_keys(array_filter($scores, fn (int $s): bool => $s >= $enough)), 0, self::LIMIT)));
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    private static function keyed(array $keys): array
    {
        return array_combine($keys, $keys);
    }

    private static function plain(string $text): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(str_replace(["'", '-'], ['', ' '], Str::ascii($text)))));
    }

    /** "Clean", "cleaner" and "cleaning" are one word; "car" and "caravan" are not. */
    private static function same(string $a, string $b): bool
    {
        $stem = fn (string $w): string => (string) preg_replace('/(?<=[a-z]{3})(ing|ers|er|es|s|e)$/', '', $w);

        return $a === $b || $stem($a) === $stem($b) || (min(strlen($a), strlen($b)) >= 5 && (str_starts_with($a, $b) || str_starts_with($b, $a)));
    }
}
