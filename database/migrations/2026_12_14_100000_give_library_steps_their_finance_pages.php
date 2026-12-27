<?php

use App\Support\Processes\PlatformActions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Business journey: gives the library steps their Dot.Finance pages (new invoice, new quote, new customer), added once Finance opened the launched company's books. Same rule as the first pass, from database/processes/journey_actions.php.
 * Only a step whose title still matches and that names no page yet is changed, so a moderator's edit is never overwritten and running it
 * again changes nothing. The template's version is left alone: this adds a link, not new wording.
 */
return new class extends Migration
{
    public function up(): void
    {
        $slugs = array_keys((array) require database_path('processes/journey_actions.php'));

        foreach (DB::table('process_templates')->whereIn('slug', $slugs)->get(['id', 'slug', 'steps']) as $row) {
            $steps = json_decode((string) $row->steps, true);
            if (! is_array($steps)) {
                continue;
            }

            $updated = PlatformActions::applyLibrary($row->slug, $steps);
            if ($updated !== $steps) {
                DB::table('process_templates')->where('id', $row->id)->update(['steps' => json_encode($updated)]);
            }
        }
    }

    public function down(): void
    {
        // The pages stay: removing them could undo a moderator's own choice.
    }
};
