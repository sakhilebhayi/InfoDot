<?php

namespace App\Support\Processes;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Business journey, Phase A: each batch may have a shape file (shape_batchN.php beside templates_batchN_*.php) holding the sections and step
 * levels the batch was written without. Loading merges it in; fill() adds it to templates already loaded that no reviewer has touched yet.
 *
 * Loads process-template drafts written by the InfoDot library account into the review queue, as PackDrafts does for business packs. A
 * template that already exists is never touched, so a reviewer's corrections and a published template are never overwritten by a deploy.
 */
final class TemplateDrafts
{
    public static function load(string $file): int
    {
        if (! is_file($file)) {
            return 0;
        }

        /** @var array<string, array<string, mixed>> $templates */
        $templates = require $file;
        $author = User::query()->where('email', (string) config('knowledge.official.email'))->value('id');
        $shapes = self::shapes($file);
        $shaped = Schema::hasColumn('process_templates', 'stage');
        $levels = Schema::hasColumn('process_templates', 'journey_level') ? ProcessShape::journeyLevelsBySlug() : null;
        $added = 0;

        foreach ($templates as $slug => $t) {
            $shape = $shapes[$slug] ?? [];
            $steps = self::withLevels(array_map(self::step(...), $t['steps']), $shape['levels'] ?? []);
            // Phase C3: the Dot platform page a step opens, from the actions file.
            $steps = PlatformActions::applyLibrary($slug, $steps);

            $added += DB::table('process_templates')->insertOrIgnore([
                ...self::row($slug, $t, $steps, $author),
                // An older migration loads the first batch before the shape's columns exist; the shape migration then fills them.
                ...($shaped ? self::sections($t + $shape, (string) $t['maturity']) : []),
                // Phase C1: the journey level from the template itself or the levels file; a template in neither has none until a moderator sets it.
                ...($levels !== null ? ['journey_level' => ProcessShape::journeyLevel($t['journey_level'] ?? null) ?? ($levels[$slug] ?? null)] : []),
            ]);
        }

        return $added;
    }

    /**
     * One step as the library wrote it, in the stored form.
     *
     * @param  array<string, mixed>  $s
     * @return array<string, mixed>
     */
    private static function step(array $s): array
    {
        return [
            'title' => (string) $s['title'],
            'instructions' => $s['instructions'] ?? null,
            'needs' => $s['needs'] ?? null,
            'role' => $s['role'] ?? null,
            'due_days' => isset($s['due_days']) ? (int) $s['due_days'] : null,
            'approval' => (bool) ($s['approval'] ?? false),
            // A batch written in the Phase A shape names each step's level itself; a shape file may still set it.
            'level' => ProcessShape::level($s['level'] ?? null),
        ];
    }

    /**
     * The columns every template has, as a first draft waiting for review.
     *
     * @param  array<string, mixed>  $t
     * @param  list<array<string, mixed>>  $steps
     * @return array<string, mixed>
     */
    private static function row(string $slug, array $t, array $steps, mixed $author): array
    {
        return [
            'slug' => $slug, 'title' => $t['title'], 'function' => $t['function'], 'maturity' => $t['maturity'], 'summary' => $t['summary'],
            'purpose' => $t['purpose'] ?? null, 'trigger' => $t['trigger'] ?? null, 'involved' => $t['involved'] ?? null,
            'resources' => $t['resources'] ?? null, 'documents' => $t['documents'] ?? null, 'dot_tools' => $t['dot_tools'] ?? null,
            'expected_outcome' => $t['expected_outcome'] ?? null, 'measures' => $t['measures'] ?? null,
            'review_months' => (int) ($t['review_months'] ?? 12), 'steps' => json_encode($steps), 'sources' => $t['sources'],
            'based_on' => $t['based_on'] ?? null, 'status' => 'in_review', 'version' => 1, 'drafted_by_user_id' => $author,
            'created_at' => now(), 'updated_at' => now(),
        ];
    }

    /**
     * Adds a batch's shape to its templates that are still the library's first draft: in review, version 1, never reviewed. A template a
     * reviewer has corrected, published or withdrawn is left exactly as it is; its reviewer adds the new sections in the review editor.
     * Only empty sections are filled. Returns how many templates were filled.
     */
    public static function fill(string $batchFile): int
    {
        $filled = 0;
        // The shape file serves every part of its batch: only this part's templates are filled here.
        $slugs = is_file($batchFile) ? array_keys((array) require $batchFile) : [];

        foreach (array_intersect_key(self::shapes($batchFile), array_flip($slugs)) as $slug => $shape) {
            $row = DB::table('process_templates')->where('slug', $slug)->where('status', 'in_review')->where('version', 1)
                ->whereNull('reviewed_at')->first();

            if ($row === null) {
                continue;
            }

            $changes = array_filter(self::sections($shape, (string) $row->maturity), fn ($v, $k) => $row->{$k} === null && $v !== null, ARRAY_FILTER_USE_BOTH);
            $steps = (array) json_decode((string) $row->steps, true);
            $unlevelled = collect($steps)->contains(fn ($st) => ! is_array($st) || ! isset($st['level']));
            if ($unlevelled && count($shape['levels'] ?? []) === count($steps)) {
                $changes['steps'] = json_encode(self::withLevels($steps, $shape['levels']));
            }

            if ($changes !== []) {
                $filled += DB::table('process_templates')->where('id', $row->id)->update([...$changes, 'updated_at' => now()]);
            }
        }

        return $filled;
    }

    /** @return array<string, array<string, mixed>> the shape file for a batch file, keyed by slug, or nothing */
    private static function shapes(string $batchFile): array
    {
        if (preg_match('~templates_(batch\d+)_[a-z]+\.php$~', $batchFile, $m) !== 1) {
            return [];
        }

        $path = dirname($batchFile).'/shape_'.$m[1].'.php';

        return is_file($path) ? (array) require $path : [];
    }

    /**
     * The shape's columns for one template, ready to store.
     *
     * @param  array<string, mixed>  $t
     * @return array<string, mixed>
     */
    private static function sections(array $t, string $maturity): array
    {
        $row = ['stage' => $t['stage'] ?? (ProcessShape::STAGE_OF_MATURITY[$maturity] ?? null)];
        foreach (['prerequisites', 'required_information', 'approvers', 'duration', 'common_mistakes', 'completion_criteria'] as $field) {
            $row[$field] = $t[$field] ?? null;
        }
        // A way of finding customers has four more, named only where one is written: older migrations load drafts before those columns exist.
        foreach (array_intersect(ProcessShape::EXTRA_SECTIONS, array_keys($t)) as $field) {
            $row[$field] = $t[$field];
        }
        $row['platforms'] = ($p = ProcessShape::platforms($t['platforms'] ?? [])) !== [] ? json_encode($p) : null;
        $row['indicators'] = ($i = ProcessShape::indicators($t['indicators'] ?? [])) !== [] ? json_encode($i) : null;

        return $row;
    }

    /**
     * Each step with its level: e, s and a stand for Essential, Structured and Advanced. A step with no level given keeps its own, or is Essential.
     *
     * @param  list<array<string, mixed>>  $steps
     * @param  list<string>  $levels
     * @return list<array<string, mixed>>
     */
    private static function withLevels(array $steps, array $levels): array
    {
        $names = ['e' => 'essential', 's' => 'structured', 'a' => 'advanced'];

        return array_map(fn (array $s, int $i) => [...$s, 'level' => ProcessShape::level($names[$levels[$i] ?? ''] ?? ($s['level'] ?? null))],
            $steps, array_keys($steps));
    }
}
