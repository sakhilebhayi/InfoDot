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
 * The 2026_12_10_300000 migration points the live templates and library entries from the closed Ombudsman for Short-term
 * Insurance to the National Financial Ombud Scheme, leaves text a moderator has reworded alone, and changes nothing on a
 * second run.
 */
class OmbudCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private object $migration;

    /** @var array<string, string> Template slug => the source file it is loaded from. */
    private const TEMPLATE_FILES = [
        'keeping-the-business-running-through-a-power-cut-or-outage' => 'processes/templates_batch1_c.php',
        'getting-business-insurance' => 'processes/templates_batch3_c.php',
    ];

    /** @var array<string, string> Library seed_key => its knowledge file. */
    private const LIBRARY_FILES = [
        'business-insurance-for-small-firms' => 'knowledge/stage-3/business-insurance-for-small-firms.md',
        'business-continuity-basics' => 'knowledge/stage-2/business-continuity-basics.md',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->migration = require database_path('migrations/2026_12_10_300000_point_insurance_disputes_to_the_national_financial_ombud.php');
    }

    public function test_the_source_files_no_longer_send_anyone_to_the_closed_ombudsman(): void
    {
        foreach ([...array_values(self::TEMPLATE_FILES), ...array_values(self::LIBRARY_FILES)] as $file) {
            $text = (string) file_get_contents(database_path($file));
            $this->assertStringNotContainsString('osti.co.za', $text, $file);
            $this->assertStringContainsString('nfosa.co.za', $text, $file);
        }
    }

    public function test_the_live_copies_are_corrected(): void
    {
        $this->liveCopiesWithTheOldWording();

        $this->migration->up();

        foreach ($this->liveText() as $name => $text) {
            $this->assertStringNotContainsString('osti.co.za', $text, $name);
            $this->assertStringNotContainsString('go to the Ombudsman for Short-term Insurance', $text, $name);
            $this->assertStringContainsString('National Financial Ombud Scheme', $text, $name);
        }
    }

    public function test_reworded_text_is_left_alone_and_a_second_run_changes_nothing(): void
    {
        $this->liveCopiesWithTheOldWording();
        $template = ProcessTemplate::query()->where('slug', 'getting-business-insurance')->firstOrFail();
        $steps = $template->steps;
        foreach ($steps as $i => $step) {
            $steps[$i]['instructions'] = str_replace($this->migration::TEMPLATES['getting-business-insurance'][0][0], 'As the moderator wrote it.', (string) $step['instructions']);
        }
        $template->steps = $steps;
        $template->save();

        $this->migration->up();
        $once = $this->liveText();
        $this->migration->up();

        $this->assertSame($once, $this->liveText());
        $this->assertStringContainsString('As the moderator wrote it.', $once['getting-business-insurance']);
        $this->assertSame(1, substr_count($once['keeping-the-business-running-through-a-power-cut-or-outage'], 'https://nfosa.co.za/about-us/'));
        $this->assertSame(1, substr_count($once['business-continuity-basics'], 'https://nfosa.co.za/about-us/'));
    }

    /** Loads the templates and library entries, then puts back the wording they carry on the live site today. */
    private function liveCopiesWithTheOldWording(): void
    {
        foreach (self::TEMPLATE_FILES as $slug => $file) {
            TemplateDrafts::load(database_path($file));
            $template = ProcessTemplate::query()->where('slug', $slug)->firstOrFail();
            $sources = (string) $template->sources;
            $steps = $template->steps;
            foreach ($this->migration::TEMPLATES[$slug] as [$old, $new]) {
                $sources = str_replace($new, $old, $sources);
                foreach ($steps as $i => $step) {
                    $steps[$i]['instructions'] = str_replace($new, $old, (string) $step['instructions']);
                }
            }
            $template->sources = $sources;
            $template->steps = $steps;
            $template->save();
        }

        $seeder = app(KnowledgeSeeder::class);
        foreach (self::LIBRARY_FILES as $key => $file) {
            $errors = [];
            $entry = $seeder->parseFile(database_path($file), $errors);
            $this->assertSame([], $errors);
            Solutions::withoutSyncingToSearch(fn () => $seeder->publish($entry, $seeder->officialAccount()));
            $solution = Solutions::withoutGlobalScopes()->where('seed_key', $key)->firstOrFail();
            foreach ($this->migration::LIBRARY[$key] as [$old, $new]) {
                $solution->solution_description = str_replace($new, $old, (string) $solution->solution_description);
                foreach (Steps::where('solution_id', $solution->id)->get() as $step) {
                    $step->solution_body = str_replace($new, $old, (string) $step->solution_body);
                    $step->save();
                }
            }
            Solutions::withoutSyncingToSearch(fn () => $solution->save());
        }

        foreach ($this->liveText() as $name => $text) {
            $this->assertStringContainsString('Ombudsman for Short-term Insurance', $text, $name);
            $this->assertStringNotContainsString('nfosa.co.za', $text, $name);
        }
    }

    /** @return array<string, string> Every live template and library entry, flattened to one text each. */
    private function liveText(): array
    {
        $out = [];
        foreach (array_keys(self::TEMPLATE_FILES) as $slug) {
            $template = ProcessTemplate::query()->where('slug', $slug)->firstOrFail();
            $out[$slug] = $template->sources."\n".collect($template->steps)->pluck('instructions')->implode("\n");
        }
        foreach (array_keys(self::LIBRARY_FILES) as $key) {
            $solution = Solutions::withoutGlobalScopes()->where('seed_key', $key)->firstOrFail();
            $out[$key] = $solution->solution_description."\n".Steps::where('solution_id', $solution->id)->orderBy('id')->pluck('solution_body')->implode("\n");
        }

        return $out;
    }
}
