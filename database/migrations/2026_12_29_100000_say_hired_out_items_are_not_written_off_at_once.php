<?php

use App\Models\ProcessTemplate;
use Illuminate\Database\Migrations\Migration;

/**
 * Corrects two live process templates that give SARS's rule that items under R7 000 may be written off in one year. Interpretation Note 47
 * (4.3.5) says the rule does not apply to assets bought to hire out. The source files are corrected in the same change. Only the exact old
 * words are replaced, so text a moderator has already reworded is left alone.
 */
return new class extends Migration
{
    /** @var array<string, array{0: string, 1: string}> template slug => old words, new words */
    public const CORRECTIONS = [
        'keeping-a-fixed-asset-register' => [
            'in the year they are bought and brought into use. A table',
            'in the year they are bought and brought into use. This does not apply to things you buy to hire out. A table',
        ],
        'monthly-bookkeeping-close' => [
            'written off in full in the year of purchase, and bigger',
            'written off in full in the year of purchase, unless you bought them to hire out, and bigger',
        ],
    ];

    public function up(): void
    {
        foreach (self::CORRECTIONS as $slug => [$old, $new]) {
            $template = ProcessTemplate::query()->where('slug', $slug)->first();
            if ($template === null) {
                continue;
            }
            $steps = $template->steps;
            foreach ($steps as $i => $step) {
                $steps[$i]['instructions'] = str_replace($old, $new, (string) ($step['instructions'] ?? ''));
            }
            if ($steps != $template->steps) {
                $template->steps = $steps;
                $template->save();
            }
        }
    }

    public function down(): void
    {
        // A correction to the tax rule is not undone.
    }
};
