<?php

use App\Models\ProcessTemplate;
use Illuminate\Database\Migrations\Migration;

/**
 * Corrects the live leave process, which said an employer may ask for a medical certificate after two absences in eight weeks. Section 23 of
 * the Basic Conditions of Employment Act says more than two. The source file is corrected in the same change. Only the exact old words are
 * replaced, so text a moderator has already reworded is left alone.
 */
return new class extends Migration
{
    public const SLUG = 'approving-and-recording-leave';

    public const OLD = 'or twice in an eight-week period';

    public const NEW = 'or on more than two occasions in an eight-week period';

    public function up(): void
    {
        $template = ProcessTemplate::query()->where('slug', self::SLUG)->first();
        if ($template === null) {
            return;
        }

        $steps = $template->steps;
        foreach ($steps as $i => $step) {
            $steps[$i]['instructions'] = str_replace(self::OLD, self::NEW, (string) ($step['instructions'] ?? ''));
        }
        if ($steps != $template->steps) {
            $template->steps = $steps;
            $template->save();
        }
    }

    public function down(): void
    {
        // A correction to a legal rule is not undone.
    }
};
