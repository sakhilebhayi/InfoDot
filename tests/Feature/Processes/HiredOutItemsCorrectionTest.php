<?php

namespace Tests\Feature\Processes;

use App\Models\ProcessTemplate;
use App\Models\User;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The under-R7 000 write-off does not cover items bought to hire out (SARS Interpretation Note 47, 4.3.5). */
class HiredOutItemsCorrectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_live_copies_get_the_exception_once_and_match_the_files(): void
    {
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        TemplateDrafts::load(database_path('processes/templates_batch1_a.php'));
        TemplateDrafts::load(database_path('processes/templates_batch6_d.php'));
        $migration = require database_path('migrations/2026_12_29_100000_say_hired_out_items_are_not_written_off_at_once.php');

        foreach ($migration::CORRECTIONS as $slug => [$old, $new]) {
            $template = ProcessTemplate::query()->where('slug', $slug)->firstOrFail();
            $corrected = $template->steps;
            $this->assertStringContainsString($new, (string) json_encode($corrected, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $slug);
            // Put the live copy back to its old wording, as it is on the site today.
            $template->steps = array_map(fn (array $step): array => ['instructions' => str_replace($new, $old, (string) $step['instructions'])] + $step, $corrected);
            $template->save();

            $migration->up();
            $migration->up();

            $this->assertEquals($corrected, $template->fresh()->steps, $slug);
        }
    }
}
