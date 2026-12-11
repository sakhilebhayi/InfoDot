<?php

namespace Tests\Feature\Processes;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessVersion;
use App\Models\Team;
use App\Models\User;
use App\Services\Processes\ProcessDocuments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Refactoring Phase 3c: the procedure document InfoDot saves to Dot.Files, word for word, for a process that fills
 * every part and for one that fills almost none, pinned before ProcessDocuments::document() is broken into steps.
 *
 * The expected documents are in tests/Fixtures/process-document-*.txt, written once from the code as it was before the
 * refactoring (set PROCESS_DOCUMENT_WRITE=1 to write them again, which a refactoring must never need). The link back to
 * the process differs from run to run, so it is compared apart.
 */
class ProcessDocumentTextTest extends TestCase
{
    use RefreshDatabase;

    private function version(array $fill): BusinessProcessVersion
    {
        $owner = User::factory()->create(['name' => 'Thandi Mokoena']);
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false]);
        $owner->forceFill(['current_team_id' => $team->id])->save();

        $this->actingAs($owner)->post(route('business.processes.store', $team), [
            'name' => 'Placeholder', 'steps' => [['title' => 'Placeholder step', 'approval' => '0']],
        ])->assertRedirect();
        $process = BusinessProcess::firstOrFail();

        // An approved version cannot be changed, so the draft is filled first, then approved on a fixed day.
        $process->versions()->latest('number')->firstOrFail()->forceFill($fill)->save();
        Carbon::setTestNow('2026-12-01 09:00:00');
        $this->actingAs($owner)->post(route('business.processes.draft.approve', [$team, $process]))->assertRedirect();

        $version = $process->versions()->latest('number')->firstOrFail();
        $this->assertNotNull($version->approved_at);

        return $version->fresh();
    }

    private function assertDocument(string $fixture, BusinessProcessVersion $version): void
    {
        $text = app(ProcessDocuments::class)->document($version);
        $link = route('business.processes.show', [$version->process->team, $version->process]);

        $this->assertStringEndsWith("\n".$link."\n", $text);
        $text = str_replace($link, '{link to the process}', $text);

        $path = base_path('tests/Fixtures/'.$fixture);
        if (getenv('PROCESS_DOCUMENT_WRITE') === '1') {
            file_put_contents($path, $text);
        }

        $this->assertFileExists($path);
        $this->assertSame(file_get_contents($path), $text);
    }

    public function test_a_process_that_fills_every_part_reads_as_before(): void
    {
        $version = $this->version([
            'name' => 'Taking on a new client',
            'change_summary' => 'Deposit first.',
            'level' => 'structured',
            'purpose' => 'Every new client gets the same start.',
            'trigger' => 'A client signs the quote.',
            'prerequisites' => 'A signed quote.',
            'required_information' => 'The client\'s billing details.',
            'resources' => 'The letter template.',
            'involved' => 'The owner and the bookkeeper.',
            'approvers' => 'The owner.',
            'duration' => 'About a week.',
            'documents' => 'The welcome letter.',
            'expected_outcome' => 'The client is set up and has paid the deposit.',
            'completion_criteria' => 'Deposit received.',
            'measures' => 'Days from quote to deposit.',
            'common_mistakes' => 'Starting work before the deposit.',
            'steps' => [
                ['title' => 'Send the welcome letter', 'instructions' => "Use the letter template.\r\nSign it yourself.", 'needs' => 'The signed quote', 'role' => 'member', 'due_days' => 2, 'approval' => false, 'tool' => 'docs'],
                ['title' => 'Take the deposit', 'role' => 'owner', 'due_days' => 0, 'approval' => true, 'tool' => 'finance', 'tool_kind' => 'invoice'],
                ['title' => 'Check the books', 'due_days' => 1, 'role' => 'nobody', 'tool' => 'ledgerly', 'level' => 'structured'],
                ['title' => 'Quarterly review', 'level' => 'advanced'],
                ['title' => 'Tool left empty', 'tool' => '', 'instructions' => '  '],
            ],
            'indicators' => [
                ['name' => 'Days to deposit', 'unit' => 'days', 'how' => 'From the signed quote to the deposit.'],
                ['name' => 'Clients started'],
            ],
            'platforms' => ['finance', 'not-a-platform', 'docs'],
        ]);

        $this->assertDocument('process-document-full.txt', $version);
    }

    public function test_a_process_that_fills_almost_nothing_reads_as_before(): void
    {
        $version = $this->version([
            'name' => 'Go',
            'change_summary' => null,
            'level' => 'essential',
            'purpose' => '',
            'steps' => [],
            'indicators' => null,
            'platforms' => null,
        ]);

        $this->assertDocument('process-document-bare.txt', $version);
    }
}
