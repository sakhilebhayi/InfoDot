<?php

namespace App\Support\Processes;

use App\Models\ProcessTemplate;
use Illuminate\Support\Collection;

/**
 * The parts of the process library that are about one kind of business, such as a recording studio or an electrical contractor: the
 * entertainment and creative industries (owner brief, 2026-12-25) and the trades and technical services (owner brief, 2026-12-26, skills to
 * business). They are listed by industry instead of by stage, because someone looks for them by the work they want to do, and they are kept
 * out of what every business is offered. Each collection keeps its industries in one file under database/processes.
 */
final class IndustryLibrary
{
    public const CREATIVE = 'creative';

    public const TRADE = 'trade';

    /** The collections in reading order. The key is the business area (ProcessTemplate::FUNCTIONS) its templates carry, and its place on the page. */
    private const COLLECTIONS = [
        self::TRADE => [
            'file' => 'trade_areas.php',
            'about' => 'For people who already know the work: how to build a business around it, and how to run each job from enquiry to payment.',
            'elsewhere' => 'More trades and services',
        ],
        self::CREATIVE => [
            'file' => 'creative_areas.php',
            'about' => 'How to build one kind of creative business, from the idea to paying clients.',
            'elsewhere' => 'More creative businesses',
        ],
    ];

    /** @return list<string> the business areas listed by industry */
    public static function areas(): array
    {
        return array_keys(self::COLLECTIONS);
    }

    /** @return array{areas: array<string, string>, processes: array<string, string>} */
    public static function map(string $collection): array
    {
        return require database_path('processes/'.self::COLLECTIONS[$collection]['file']);
    }

    public static function covers(ProcessTemplate $template): bool
    {
        return isset(self::COLLECTIONS[$template->function]);
    }

    /** The industry a template is listed under, or null when it is listed by stage. */
    public static function industryOf(ProcessTemplate $template): ?string
    {
        if (! self::covers($template)) {
            return null;
        }

        $map = self::map($template->function);

        return $map['areas'][$map['processes'][$template->slug] ?? ''] ?? self::COLLECTIONS[$template->function]['elsewhere'];
    }

    /**
     * The department a process goes to once a business makes it its own. The catalogue in config/departments.php leaves these out on
     * purpose: it is what every business is offered.
     */
    public static function departmentOf(string $slug): ?string
    {
        if (! isset(self::map(self::TRADE)['processes'][$slug])) {
            return null;
        }

        return str_starts_with($slug, 'starting-') ? 'executive' : 'operations';
    }

    /**
     * The collections that have something in them, each by industry in reading order, with starting a business before running it.
     *
     * @param  Collection<int, ProcessTemplate>  $templates
     * @return Collection<string, array{name: string, about: string, count: int<1, max>, industries: Collection<array-key, Collection<int, ProcessTemplate>>}>
     */
    public static function group(Collection $templates): Collection
    {
        return collect(self::COLLECTIONS)
            ->map(function (array $collection, string $key) use ($templates): array {
                $own = $templates->where('function', $key);
                $order = array_flip([...array_values(self::map($key)['areas']), $collection['elsewhere']]);

                return [
                    'name' => ProcessTemplate::FUNCTIONS[$key],
                    'about' => $collection['about'],
                    'count' => $own->count(),
                    'industries' => $own->sortBy(fn (ProcessTemplate $template): int => $template->stageKey() === 'start' ? 0 : 1)
                        ->groupBy(fn (ProcessTemplate $template): string => (string) self::industryOf($template))
                        ->sortBy(fn (Collection $group, string $industry): int => $order[$industry]),
                ];
            })
            ->filter(fn (array $collection): bool => $collection['count'] > 0);
    }
}
