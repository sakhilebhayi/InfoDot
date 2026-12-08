<?php

namespace App\Support\Processes;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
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
        $added = 0;

        foreach ($templates as $slug => $t) {
            $steps = array_map(fn (array $s) => [
                'title' => (string) $s['title'],
                'instructions' => $s['instructions'] ?? null,
                'needs' => $s['needs'] ?? null,
                'role' => $s['role'] ?? null,
                'due_days' => isset($s['due_days']) ? (int) $s['due_days'] : null,
                'approval' => (bool) ($s['approval'] ?? false),
            ], $t['steps']);

            $added += DB::table('process_templates')->insertOrIgnore([
                'slug' => $slug, 'title' => $t['title'], 'function' => $t['function'], 'maturity' => $t['maturity'], 'summary' => $t['summary'],
                'purpose' => $t['purpose'] ?? null, 'trigger' => $t['trigger'] ?? null, 'involved' => $t['involved'] ?? null,
                'resources' => $t['resources'] ?? null, 'documents' => $t['documents'] ?? null, 'dot_tools' => $t['dot_tools'] ?? null,
                'expected_outcome' => $t['expected_outcome'] ?? null, 'measures' => $t['measures'] ?? null,
                'review_months' => (int) ($t['review_months'] ?? 12), 'steps' => json_encode(array_values($steps)), 'sources' => $t['sources'],
                'based_on' => $t['based_on'] ?? null, 'status' => 'in_review', 'version' => 1, 'drafted_by_user_id' => $author,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $added;
    }
}
