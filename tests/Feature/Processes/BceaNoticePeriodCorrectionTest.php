<?php

namespace Tests\Feature\Processes;

use App\Models\ProcessTemplate;
use App\Models\Solutions;
use App\Models\Steps;
use App\Services\Knowledge\KnowledgeSeeder;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The 2026_12_10 migration corrects the BCEA section 37 notice periods in the live template and library entry, and
 * leaves text a moderator has already reworded alone.
 */
class BceaNoticePeriodCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private object $migration;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migration = require database_path('migrations/2026_12_10_000000_correct_the_bcea_notice_periods.php');
    }

    public function test_the_source_files_carry_the_current_notice_periods(): void
    {
        $this->assertStringContainsString($this->migration::TEMPLATE[1], (string) file_get_contents(database_path('processes/templates_batch1_b.php')));
        $this->assertStringContainsString($this->migration::LIBRARY[1], (string) file_get_contents(database_path('knowledge/stage-3/fair-discipline-and-dismissal-procedure.md')));
        $this->assertStringNotContainsString('four weeks or less', (string) file_get_contents(database_path('processes/templates_batch1_b.php')));
        $this->assertStringNotContainsString('four weeks or less', (string) file_get_contents(database_path('knowledge/stage-3/fair-discipline-and-dismissal-procedure.md')));
    }

    public function test_the_old_wording_in_the_template_and_the_library_entry_is_corrected(): void
    {
        [$template, $step] = $this->liveCopiesWithTheOldWording();

        $this->migration->up();

        $text = collect($template->fresh()->steps)->pluck('instructions')->implode(' ');
        $this->assertStringContainsString($this->migration::TEMPLATE[1], $text);
        $this->assertStringNotContainsString('four weeks or less', $text);
        $this->assertStringContainsString($this->migration::LIBRARY[1], (string) $step->fresh()->solution_body);
        $this->assertStringNotContainsString('four weeks or less', (string) $step->fresh()->solution_body);
    }

    public function test_text_a_moderator_reworded_is_left_alone_and_a_second_run_changes_nothing(): void
    {
        [$template, $step] = $this->liveCopiesWithTheOldWording();
        $steps = $template->steps;
        foreach ($steps as $i => $s) {
            $steps[$i]['instructions'] = str_replace($this->migration::TEMPLATE[0], 'notice as the moderator wrote it,', (string) $s['instructions']);
        }
        $template->steps = $steps;
        $template->save();

        $this->migration->up();
        $this->migration->up();

        $text = collect($template->fresh()->steps)->pluck('instructions')->implode(' ');
        $this->assertStringContainsString('notice as the moderator wrote it,', $text);
        $this->assertStringNotContainsString($this->migration::TEMPLATE[1], $text);
        $this->assertSame(1, substr_count((string) $step->fresh()->solution_body, $this->migration::LIBRARY[1]));
    }

    /** @return array{0: ProcessTemplate, 1: Steps} The template and the library step as they stand on the live site today. */
    private function liveCopiesWithTheOldWording(): array
    {
        TemplateDrafts::load(database_path('processes/templates_batch1_b.php'));
        $template = ProcessTemplate::query()->where('slug', 'handling-a-disciplinary-matter-fairly')->firstOrFail();
        $steps = $template->steps;
        foreach ($steps as $i => $s) {
            $steps[$i]['instructions'] = str_replace($this->migration::TEMPLATE[1], $this->migration::TEMPLATE[0], (string) $s['instructions']);
        }
        $template->steps = $steps;
        $template->save();

        $seeder = app(KnowledgeSeeder::class);
        $errors = [];
        $entry = $seeder->parseFile(database_path('knowledge/stage-3/fair-discipline-and-dismissal-procedure.md'), $errors);
        $this->assertSame([], $errors);
        Solutions::withoutSyncingToSearch(fn () => $seeder->publish($entry, $seeder->officialAccount()));
        $solution = Solutions::withoutGlobalScopes()->where('seed_key', 'fair-discipline-and-dismissal-procedure')->firstOrFail();
        $step = Steps::where('solution_id', $solution->id)->where('solution_body', 'like', '%'.$this->migration::LIBRARY[1].'%')->firstOrFail();
        $step->solution_body = str_replace($this->migration::LIBRARY[1], $this->migration::LIBRARY[0], (string) $step->solution_body);
        $step->save();

        $this->assertStringContainsString('four weeks or less', collect($template->fresh()->steps)->pluck('instructions')->implode(' '));

        return [$template, $step];
    }
}
