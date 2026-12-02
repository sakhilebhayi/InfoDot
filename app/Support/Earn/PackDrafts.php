<?php

namespace App\Support\Earn;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Loads business-pack drafts written by the InfoDot library account (R-76, as R-14 did for the knowledge library) into the review queue. A pack
 * that already exists is never touched, so a reviewer's edits and a published pack are never overwritten by a later deploy.
 */
final class PackDrafts
{
    public static function load(string $file): int
    {
        if (! is_file($file)) {
            return 0;
        }

        /** @var array<string, array<string, mixed>> $packs */
        $packs = require $file;
        $author = User::query()->where('email', (string) config('knowledge.official.email'))->value('id');
        $added = 0;

        foreach ($packs as $slug => $p) {
            // `steps` and `sources` arrived after the first migrations that load drafts; a fresh database loads those before the columns exist.
            $extra = array_filter([
                'steps' => Schema::hasColumn('business_packs', 'steps') ? ($p['steps'] ?? null) : null,
                'sources' => Schema::hasColumn('business_packs', 'sources') ? ($p['sources'] ?? null) : null,
            ], fn ($v) => $v !== null);
            $added += DB::table('business_packs')->insertOrIgnore($extra + [
                'slug' => $slug, 'title' => $p['title'], 'offer' => $p['offer'], 'who_buys' => $p['who_buys'], 'price_note' => $p['price_note'],
                'needs' => $p['needs'], 'first_customer' => $p['first_customer'], 'templates' => $p['templates'], 'legal_tax' => $p['legal_tax'],
                'first_1000' => $p['first_1000'], 'starts_with' => $p['starts_with'], 'budget_cents' => (int) $p['budget'] * 100,
                'hours_per_week' => (int) $p['hours'], 'place' => $p['place'], 'skills' => json_encode($p['skills']), 'enjoys' => json_encode($p['enjoys']),
                'tools' => json_encode($p['tools']), 'status' => 'in_review', 'drafted_by_user_id' => $author, 'version' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $added;
    }
}
