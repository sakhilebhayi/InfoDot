<?php

namespace App\Support\Processes;

use App\Models\ProcessTemplate;
use Illuminate\Support\Collection;

/**
 * The entertainment and creative industries library (owner brief, 2026-12-25): how to build one kind of business, such as a recording studio
 * or a film production company. These templates share one business area and are listed by industry instead of by stage, because someone
 * looks for them by the work they want to do. The industry of each one is kept in database/processes/creative_areas.php.
 */
final class CreativeIndustries
{
    /** The business area (ProcessTemplate::FUNCTIONS) every one of these templates carries. */
    public const AREA = 'creative';

    /** Where a template goes when the file does not place it. */
    private const ELSEWHERE = 'More creative businesses';

    /** @return array{areas: array<string, string>, processes: array<string, string>} */
    public static function map(): array
    {
        return require database_path('processes/creative_areas.php');
    }

    public static function covers(ProcessTemplate $template): bool
    {
        return $template->function === self::AREA;
    }

    /** The industry a template is listed under. */
    public static function industryOf(ProcessTemplate $template): string
    {
        $map = self::map();

        return $map['areas'][$map['processes'][$template->slug] ?? ''] ?? self::ELSEWHERE;
    }

    /**
     * @param  Collection<int, ProcessTemplate>  $templates
     * @return Collection<string, Collection<int, ProcessTemplate>> the creative templates by industry, in reading order, no industry empty
     */
    public static function group(Collection $templates): Collection
    {
        $order = array_flip([...array_values(self::map()['areas']), self::ELSEWHERE]);

        return $templates->filter(fn (ProcessTemplate $template): bool => self::covers($template))
            ->groupBy(fn (ProcessTemplate $template): string => self::industryOf($template))
            ->sortBy(fn (Collection $group, string $industry): int => $order[$industry]);
    }
}
