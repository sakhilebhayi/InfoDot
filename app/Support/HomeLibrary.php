<?php

namespace App\Support;

use App\Models\ProcessTemplate;
use App\Support\Processes\ProcessShape;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * What the homepage shows of the process library (owner, 2026-12-12, the repositioned homepage). Everything is read from the published
 * templates, so a number on the page is never written by hand: the counts, the titles at each journey level and in each business area, how
 * many processes name each office, form or law, how many name each Dot platform, and the one process the page opens.
 */
final class HomeLibrary
{
    /** The process the page opens, step by step. */
    public const OPENED = 'invoicing-and-following-up';

    /** The offices, forms and laws counted, with the words that find them, in the order they are shown when counts tie. */
    public const LAWS = [
        'SARS' => 'SARS',
        'VAT' => 'VAT',
        'CIPC' => 'CIPC',
        'POPIA' => 'POPIA',
        'Basic Conditions of Employment Act' => 'Basic Conditions of Employment',
        'EMP201' => 'EMP201',
        'UIF' => 'UIF',
        'B-BBEE' => 'B-BBEE',
    ];

    /** The names a step's role is shown with. */
    private const ROLES = ['owner' => 'Owner', 'admin' => 'Administrator', 'manager' => 'Manager', 'staff' => 'Staff member'];

    /** The platforms counted by the processes that name them. */
    public const PLATFORMS = ['tasks' => 'Tasks', 'files' => 'Files', 'sheet' => 'Sheet', 'finance' => 'Finance', 'forms' => 'Forms', 'hr' => 'HR'];

    /**
     * @return array{
     *     count: int,
     *     steps: int,
     *     areas: list<array{key: string, name: string, titles: list<string>}>,
     *     levels: array<int, list<string>>,
     *     stages: array<string, int>,
     *     laws: array<string, int>,
     *     platforms: array<string, int>,
     *     opened: ?array{title: string, area: string, level: ?string, summary: string, trigger: string, measure: string, review: int, steps: list<array{title: string, role: string, day: ?int, approval: bool}>, platforms: list<string>},
     * }
     */
    public static function get(): array
    {
        // Kept for ten minutes, and read again as soon as a template is published, withdrawn or corrected.
        $stamp = ProcessTemplate::published()->selectRaw('count(*) as n, max(updated_at) as at')->first();

        return Cache::remember('home.library.'.md5((string) json_encode($stamp?->only(['n', 'at']))), 600, fn (): array => self::read());
    }

    /** @return array<string, mixed> */
    private static function read(): array
    {
        $templates = ProcessTemplate::published()->orderBy('title')->get();

        return [
            'count' => $templates->count(),
            'steps' => (int) $templates->sum(fn (ProcessTemplate $template): int => count($template->steps ?? [])),
            'areas' => self::areas($templates),
            'levels' => self::levels($templates),
            'stages' => self::stages($templates),
            'laws' => self::laws($templates),
            'platforms' => self::platforms($templates),
            'opened' => self::opened($templates),
        ];
    }

    /**
     * @param  Collection<int, ProcessTemplate>  $templates
     * @return list<array{key: string, name: string, titles: list<string>}> the areas that hold a process, in the library's order
     */
    private static function areas(Collection $templates): array
    {
        $byArea = $templates->groupBy('function');
        $order = array_flip(array_keys(ProcessTemplate::FUNCTIONS));

        return $byArea->sortBy(fn (Collection $group, string $key): int => $order[$key] ?? PHP_INT_MAX)
            ->map(fn (Collection $group, string $key): array => [
                'key' => $key,
                'name' => $group->first()->functionName(),
                'titles' => $group->pluck('title')->values()->all(),
            ])->values()->all();
    }

    /**
     * @param  Collection<int, ProcessTemplate>  $templates
     * @return array<int, list<string>> the titles at each journey level, every level present
     */
    private static function levels(Collection $templates): array
    {
        $bySlug = ProcessShape::journeyLevelsBySlug();
        $levels = array_fill_keys(array_keys(ProcessShape::JOURNEY_LEVELS), []);
        foreach ($templates as $template) {
            $level = ProcessShape::journeyLevel($template->getAttribute('journey_level') ?? ($bySlug[$template->slug] ?? null));
            if ($level !== null) {
                $levels[$level][] = $template->title;
            }
        }

        return $levels;
    }

    /**
     * @param  Collection<int, ProcessTemplate>  $templates
     * @return array<string, int>
     */
    private static function stages(Collection $templates): array
    {
        $counts = array_fill_keys(array_keys(ProcessShape::STAGES), 0);
        foreach ($templates as $template) {
            $stage = isset(ProcessShape::STAGES[$template->stage ?? '']) ? (string) $template->stage : (ProcessShape::STAGE_OF_MATURITY[$template->maturity] ?? 'manage');
            $counts[$stage]++;
        }

        return $counts;
    }

    /**
     * @param  Collection<int, ProcessTemplate>  $templates
     * @return array<string, int> how many processes name each office, form or law, most first, none left at zero
     */
    private static function laws(Collection $templates): array
    {
        $texts = $templates->map(fn (ProcessTemplate $template): string => (string) json_encode($template->toArray()));
        $counts = [];
        foreach (self::LAWS as $label => $words) {
            $counts[$label] = $texts->filter(fn (string $text): bool => str_contains($text, $words))->count();
        }

        return collect($counts)->filter()->sortDesc()->all();
    }

    /**
     * @param  Collection<int, ProcessTemplate>  $templates
     * @return array<string, int> how many processes name each platform among the tools they use
     */
    private static function platforms(Collection $templates): array
    {
        $counts = [];
        foreach (self::PLATFORMS as $key => $name) {
            $counts[$key] = $templates->filter(fn (ProcessTemplate $template): bool => (bool) preg_match('/\bDot\.'.$name.'\b/', (string) $template->getAttribute('dot_tools')))->count();
        }

        return $counts;
    }

    /**
     * @param  Collection<int, ProcessTemplate>  $templates
     * @return ?array{title: string, area: string, level: ?string, summary: string, trigger: string, measure: string, review: int, steps: list<array{title: string, role: string, day: ?int, approval: bool}>, platforms: list<string>}
     */
    private static function opened(Collection $templates): ?array
    {
        $template = $templates->firstWhere('slug', self::OPENED);
        if (! $template instanceof ProcessTemplate) {
            return null;
        }
        $tools = (string) $template->getAttribute('dot_tools');
        preg_match_all('/\bDot\.(Tasks|Files|Sheet|Finance|Forms|HR)\b/', $tools, $named);

        return [
            'title' => $template->title,
            'area' => $template->functionName(),
            'level' => ProcessShape::journeyLevel($template->getAttribute('journey_level')) !== null ? ProcessShape::JOURNEY_LEVELS[(int) $template->getAttribute('journey_level')]['name'] : null,
            'summary' => (string) $template->getAttribute('summary'),
            'trigger' => (string) $template->getAttribute('trigger'),
            'measure' => $template->lines('measures')[0] ?? '',
            'review' => (int) $template->review_months,
            'steps' => array_map(fn (array $step): array => [
                'title' => (string) $step['title'],
                'role' => self::ROLES[$step['role'] ?? ''] ?? ucfirst($step['role'] ?? 'owner'),
                'day' => $step['due_days'],
                'approval' => $step['approval'],
            ], $template->steps),
            'platforms' => array_values(array_unique(array_map('strtolower', $named[1]))),
        ];
    }
}
