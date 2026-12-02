<?php

use App\Support\Earn\PackDrafts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * R-76 P2: the idea finder and the business packs are InfoDot features (R-61), listed as `development` until the owner opens them. The first five
 * packs, drafted by the InfoDot library account (owner decision 2026-12-01), arrive here as drafts waiting for review: nobody sees a pack until a
 * reviewer publishes it.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            ['idea_finder', 'Idea finder', 'A two-minute questionnaire that suggests small businesses that fit a person\'s skills, time and budget.'],
            ['business_packs', 'Business packs', 'Reviewed, ready-made guides to small businesses that can start this week.'],
        ] as [$key, $name, $description]) {
            DB::table('platform_features')->insertOrIgnore([
                'platform_key' => 'infodot', 'key' => $key, 'name' => $name, 'description' => $description,
                'kind' => 'free', 'state' => 'development', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        PackDrafts::load(database_path('earn/packs_first_five.php'));
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->whereIn('key', ['idea_finder', 'business_packs'])->delete();
    }
};
