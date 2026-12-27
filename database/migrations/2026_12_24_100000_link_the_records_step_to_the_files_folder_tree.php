<?php

use App\Support\Processes\PlatformActions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Connected template library: moves the records step "Set up folders and a naming rule" from plain upload to the Dot.Files business records folder tree (Dot.Files #169), from
 * database/processes/journey_actions.php. The same rule as W1's migration: only a step whose title still matches is touched, and
 * only while it names no page or still names plain upload, the page the file says it upgrades, so a moderator's choice is never
 * overwritten and running it again changes nothing. The template's version is left alone: this changes a link, not wording.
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
        // The links stay: removing them could undo a moderator's own choice.
    }
};
