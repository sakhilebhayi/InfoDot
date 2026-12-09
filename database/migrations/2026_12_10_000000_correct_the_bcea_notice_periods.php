<?php

use App\Models\ProcessTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Corrects the notice periods in the live copies of 'Handling a disciplinary matter fairly' (process template) and the
 * library entry 'fair-discipline-and-dismissal-procedure'. They gave BCEA section 37 in its 1997 wording (one week if
 * employed four weeks or less); the section now reads one week if employed six months or less, two weeks up to a year,
 * four weeks after a year or for a farm or domestic worker employed more than six months. The source files are corrected
 * in the same change. Only the exact old sentence is replaced, so text a moderator has already reworded is left alone.
 */
return new class extends Migration
{
    /** @var array{0: string, 1: string} */
    public const TEMPLATE = [
        'at least one week if employed four weeks or less, two weeks if employed more than four weeks and up to a year, and four weeks if employed a year or more,',
        'at least one week if employed six months or less, two weeks if employed more than six months and up to a year, and four weeks if employed a year or more (or a farm or domestic worker employed more than six months),',
    ];

    /** @var array{0: string, 1: string} */
    public const LIBRARY = [
        'notice of at least one week (employed four weeks or less), two weeks (more than four weeks up to a year) or four weeks (one year or more; section 37)',
        'notice of at least one week (employed six months or less), two weeks (more than six months up to a year) or four weeks (one year or more, or a farm or domestic worker employed more than six months; section 37)',
    ];

    public function up(): void
    {
        $template = ProcessTemplate::query()->where('slug', 'handling-a-disciplinary-matter-fairly')->first();
        if ($template !== null) {
            $steps = (array) $template->steps;
            $changed = false;
            foreach ($steps as $i => $step) {
                $text = (string) ($step['instructions'] ?? '');
                if (str_contains($text, self::TEMPLATE[0])) {
                    $steps[$i]['instructions'] = str_replace(self::TEMPLATE[0], self::TEMPLATE[1], $text);
                    $changed = true;
                }
            }
            if ($changed) {
                $template->steps = $steps;
                $template->save();
            }
        }

        $solutionIds = DB::table('solutions')->where('seed_key', 'fair-discipline-and-dismissal-procedure')->pluck('id');
        DB::table('solutions_step')
            ->whereIn('solution_id', $solutionIds)
            ->where('solution_body', 'like', '%'.self::LIBRARY[0].'%')
            ->get(['id', 'solution_body'])
            ->each(function (object $step): void {
                DB::table('solutions_step')->where('id', $step->id)->update([
                    'solution_body' => str_replace(self::LIBRARY[0], self::LIBRARY[1], (string) $step->solution_body),
                ]);
            });
    }

    public function down(): void
    {
        // A correction to the law as it stands is not undone: putting the old notice periods back would be wrong.
    }
};
