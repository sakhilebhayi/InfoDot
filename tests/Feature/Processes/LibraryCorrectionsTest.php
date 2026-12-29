<?php

namespace Tests\Feature\Processes;

use App\Models\ProcessTemplate;
use App\Support\Processes\LibraryCorrections;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A correction in the library's files reaches a published process, and never a text that a reviewer has changed. */
class LibraryCorrectionsTest extends TestCase
{
    use RefreshDatabase;

    private const SLUG = 'starting-a-dj-business';

    private string $file = '';

    protected function tearDown(): void
    {
        if ($this->file !== '') {
            @unlink($this->file);
        }
        parent::tearDown();
    }

    public function test_a_published_process_takes_the_corrected_step_and_keeps_everything_else(): void
    {
        $library = $this->library();
        $template = $this->loadedWith('Contact ten a week', 'Message ten strangers.');

        $this->assertSame(1, $this->correct(['Contact ten a week', 'Message ten strangers.']));

        $fresh = $template->fresh();
        $this->assertSame($library['steps'][7]['title'], $fresh->steps[7]['title']);
        $this->assertSame($library['steps'][7]['instructions'], $fresh->steps[7]['instructions']);
        $this->assertSame($template->steps[7]['level'], $fresh->steps[7]['level']);
        $this->assertSame($template->steps[0], $fresh->steps[0]);
        $this->assertSame($library['summary'], $fresh->summary);
        $this->assertSame(ProcessTemplate::PUBLISHED, $fresh->status);
        $this->assertSame($template->version + 1, $fresh->version);

        $this->assertSame(0, $this->correct(['Contact ten a week', 'Message ten strangers.']), 'a second run changes nothing');
        $this->assertSame($fresh->version, $template->fresh()->version);
    }

    public function test_a_text_that_a_reviewer_changed_is_left_alone(): void
    {
        $template = $this->loadedWith('A reviewer wrote this', 'And this.');
        $template->forceFill(['summary' => 'A reviewer wrote this summary.'])->save();

        $this->assertSame(0, $this->correct(['Contact ten a week', 'Message ten strangers.']));
        $this->assertSame('A reviewer wrote this', $template->fresh()->steps[7]['title']);
        $this->assertSame('A reviewer wrote this summary.', $template->fresh()->summary);
        $this->assertSame($template->version, $template->fresh()->version);
    }

    public function test_every_listed_correction_points_at_a_text_the_library_has_since_changed(): void
    {
        foreach (['creative' => ['corrections_outreach', 44], 'trade' => ['corrections_outreach_trades', 20]] as $kind => [$name, $count]) {
            $library = [];
            foreach (glob(database_path("processes/industry_{$kind}_*.php")) ?: [] as $file) {
                $library += require $file;
            }
            $corrections = require database_path("processes/{$name}.php");
            $this->assertCount($count, $corrections);

            foreach ($corrections as $slug => $wanted) {
                foreach ($wanted['fields'] ?? [] as $field => $old) {
                    $this->assertNotSame($old, LibraryCorrections::fingerprint($library[$slug][$field]), "{$slug} {$field}");
                }
                foreach ($wanted['steps'] ?? [] as $i => $old) {
                    $this->assertNotSame($old, LibraryCorrections::step($library[$slug]['steps'][$i]), "{$slug} step {$i}");
                }
            }
        }
    }

    public function test_registering_the_business_says_a_company_can_start_without_a_name(): void
    {
        $library = (require database_path('processes/templates_batch1_a.php'))['registering-the-business'];
        TemplateDrafts::load(database_path('processes/templates_batch1_a.php'));
        $template = ProcessTemplate::query()->where('slug', 'registering-the-business')->firstOrFail();
        $new = $template->steps[0];
        $this->assertStringContainsString('You can register without a name', $new['instructions']);

        // As it stands on the live site before the correction.
        $old = [...$new,
            'instructions' => 'A sole proprietor does not register with CIPC and can skip to the SARS step. For a private company, register on BizPortal (bizportal.gov.za) or CIPC e-Services. As at October 2026 a company registration cost R125 plus R50 for a name reservation: check the current fee on BizPortal before paying. BizPortal can also start a business bank account with one of the big four banks during registration.',
            'needs' => 'Identity documents for directors, the proposed name and payment for the fee.',
        ];
        $oldSources = substr($library['sources'], strpos($library['sources'], "\n") + 1);
        $template->forceFill(['steps' => [$old, ...array_slice($template->steps, 1)], 'sources' => $oldSources, 'status' => ProcessTemplate::PUBLISHED])->save();
        $template = $template->fresh();

        $run = fn (): int => LibraryCorrections::apply(database_path('processes/corrections_no_name.php'), database_path('processes/templates_batch1_*.php'));
        $this->assertSame(1, $run());
        $fresh = $template->fresh();
        $this->assertSame($new, $fresh->steps[0]);
        $this->assertSame(array_slice($template->steps, 1), array_slice($fresh->steps, 1));
        $this->assertSame($library['sources'], $fresh->sources);
        $this->assertSame(ProcessTemplate::PUBLISHED, $fresh->status);
        $this->assertSame(0, $run(), 'a second run changes nothing');

        $fresh->forceFill(['steps' => [[...$old, 'needs' => 'A reviewer wrote this.'], ...array_slice($fresh->steps, 1)]])->save();
        $run();
        $this->assertSame('A reviewer wrote this.', $template->fresh()->steps[0]['needs']);
        $this->assertSame($new['instructions'], $template->fresh()->steps[0]['instructions']);
    }

    /** @return array<string, mixed> */
    private function library(): array
    {
        foreach (glob(database_path('processes/industry_creative_*.php')) ?: [] as $file) {
            $processes = require $file;
            if (isset($processes[self::SLUG])) {
                return $processes[self::SLUG];
            }
        }
        $this->fail('The DJ process is not in the library.');
    }

    private function loadedWith(string $title, string $instructions): ProcessTemplate
    {
        foreach (glob(database_path('processes/industry_creative_*.php')) ?: [] as $file) {
            TemplateDrafts::load($file);
        }
        $template = ProcessTemplate::query()->where('slug', self::SLUG)->firstOrFail();
        $steps = $template->steps;
        $steps[7] = [...$steps[7], 'title' => $title, 'instructions' => $instructions];
        $template->forceFill(['steps' => $steps, 'summary' => 'The old summary.', 'status' => ProcessTemplate::PUBLISHED])->save();

        return $template->fresh();
    }

    /** @param  array{0: string, 1: string}  $oldStep */
    private function correct(array $oldStep): int
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'corrections');
        file_put_contents($this->file, '<?php return '.var_export([self::SLUG => [
            'fields' => ['summary' => LibraryCorrections::fingerprint('The old summary.')],
            'steps' => [7 => LibraryCorrections::step(['title' => $oldStep[0], 'instructions' => $oldStep[1]])],
        ]], true).';');

        return LibraryCorrections::apply($this->file, database_path('processes/industry_creative_*.php'));
    }
}
