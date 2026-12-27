<?php

namespace Tests\Feature\Processes;

use App\Models\ProcessTemplate;
use App\Models\User;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A medical certificate may be asked for after more than two absences in eight weeks (Basic Conditions of Employment Act, section 23). */
class SickNoteCorrectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_live_copy_is_corrected_once_and_matches_the_file(): void
    {
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        TemplateDrafts::load(database_path('processes/templates_batch1_b.php'));
        $migration = require database_path('migrations/2027_01_04_100000_say_a_sick_note_is_due_after_more_than_two_absences.php');

        $template = ProcessTemplate::query()->where('slug', $migration::SLUG)->firstOrFail();
        $corrected = $template->steps;
        $this->assertStringContainsString($migration::NEW, (string) json_encode($corrected));

        // Put the live copy back to its old wording, as it is on the site today.
        $template->steps = array_map(fn (array $step): array => ['instructions' => str_replace($migration::NEW, $migration::OLD, (string) $step['instructions'])] + $step, $corrected);
        $template->save();
        $this->assertStringContainsString($migration::OLD, (string) json_encode($template->fresh()->steps));

        $migration->up();
        $migration->up();

        $this->assertEquals($corrected, $template->fresh()->steps);
    }
}
