<?php

namespace App\Services\Results;

use App\Models\GuidanceResult;
use App\Models\ProcessTemplate;
use App\Models\Solutions;
use Illuminate\Support\Collection;

/**
 * Guided onboarding G5: how often a guide or a library process worked, for moderators. Totals only, and only once five different businesses
 * have said something about it: no names, no businesses and nothing anybody wrote.
 */
class ResultTotals
{
    public const LEAST = 5;

    /** @return Collection<int, array{kind: string, title: string, url: string, businesses: int, worked: int, partly: int, failed: int}> those that worked least often first */
    public function all(): Collection
    {
        $counts = 'count(distinct guidance_results.team_id) as businesses, '
            .collect([GuidanceResult::WORKED, GuidanceResult::PARTLY, GuidanceResult::FAILED])->map(fn (string $r): string => "sum(case when guidance_results.result = '$r' then 1 else 0 end) as $r")->implode(', ');
        $said = fn () => GuidanceResult::query()->toBase()->whereNotNull('guidance_results.team_id')->where('guidance_results.result', '!=', GuidanceResult::NOT_YET)
            ->where('guidance_results.updated_at', '>=', now()->subMonths(GuidanceResult::KEEP_MONTHS))->havingRaw('count(distinct guidance_results.team_id) >= ?', [self::LEAST]);

        $guides = $said()->whereNotNull('solution_id')->groupBy('solution_id')->selectRaw('solution_id as ref, '.$counts)->get()->keyBy('ref');
        $processes = $said()->join('process_runs', 'process_runs.id', '=', 'guidance_results.run_id')->join('business_processes', 'business_processes.id', '=', 'process_runs.process_id')
            ->whereNotNull('business_processes.source_template_id')->groupBy('business_processes.source_template_id')->selectRaw('business_processes.source_template_id as ref, '.$counts)->get()->keyBy('ref');

        $line = fn (string $kind, string $title, string $url, object $n): array => ['kind' => $kind, 'title' => $title, 'url' => $url,
            'businesses' => (int) $n->businesses, 'worked' => (int) $n->worked, 'partly' => (int) $n->partly, 'failed' => (int) $n->failed];

        return Solutions::whereIn('id', $guides->keys())->get(['id', 'solution_title'])->toBase()->map(fn (Solutions $s): array => $line('Guide', $s->solution_title, route('solutions.view', ['id' => $s->id]), $guides[$s->id]))
            ->concat(ProcessTemplate::whereIn('id', $processes->keys())->get(['id', 'slug', 'title'])->toBase()->map(fn (ProcessTemplate $t): array => $line('Process', $t->title, route('process-library.show', $t), $processes[$t->id])))
            ->sortBy(fn (array $l): float => $l['worked'] / max(1, $l['worked'] + $l['partly'] + $l['failed']))->values();
    }
}
