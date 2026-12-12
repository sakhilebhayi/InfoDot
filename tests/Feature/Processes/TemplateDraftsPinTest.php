<?php

namespace Tests\Feature\Processes;

use App\Models\User;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Refactoring Phase 4f: pins the row TemplateDrafts::load stores for one template, column by column, so the step
 * mapping and the row can move into their own methods without a stored template changing.
 */
class TemplateDraftsPinTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = storage_path('framework/testing/template-drafts-'.uniqid());
        File::ensureDirectoryExists($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    /** @param array<string, mixed> $data */
    private function write(string $name, array $data): string
    {
        $path = $this->dir.'/'.$name;
        File::put($path, '<?php return '.var_export($data, true).';');

        return $path;
    }

    public function test_one_template_is_stored_exactly_with_its_shape_merged_and_the_template_winning(): void
    {
        $author = User::factory()->create(['email' => 'library@pin.test']);
        config(['knowledge.official.email' => 'library@pin.test']);

        $this->write('shape_batch98.php', [
            'pin-cash-up' => ['levels' => ['s', 'a'], 'prerequisites' => 'From the shape', 'duration' => 'From the shape', 'stage' => 'grow', 'platforms' => ['tasks', 'nonsense'], 'indicators' => []],
        ]);
        $file = $this->write('templates_batch98_money.php', [
            'pin-cash-up' => [
                'title' => 'Cash up the till', 'function' => 'finance', 'maturity' => 'getting_started', 'summary' => 'Count it.', 'sources' => 'Own practice',
                'duration' => 'From the template', 'journey_level' => '3',
                'steps' => [
                    ['title' => 'Count', 'due_days' => '2', 'approval' => 1, 'role' => 'owner', 'level' => 'essential'],
                    ['title' => 'Bank', 'instructions' => 'Deposit it', 'needs' => 'Slip'],
                ],
            ],
            'pin-second' => ['title' => 'Second', 'function' => 'finance', 'maturity' => 'growing', 'summary' => 'S', 'sources' => 'S', 'review_months' => '6', 'steps' => [['title' => 'Only']]],
        ]);

        $this->assertSame(2, TemplateDrafts::load($file));

        $row = (array) DB::table('process_templates')->where('slug', 'pin-cash-up')->first();
        $this->assertSame([
            ['title' => 'Count', 'instructions' => null, 'needs' => null, 'role' => 'owner', 'due_days' => 2, 'approval' => true, 'level' => 'structured'],
            ['title' => 'Bank', 'instructions' => 'Deposit it', 'needs' => 'Slip', 'role' => null, 'due_days' => null, 'approval' => false, 'level' => 'advanced'],
        ], json_decode($row['steps'], true));
        $this->assertSame(['Cash up the till', 'finance', 'getting_started', 'Count it.', 'Own practice', 'in_review', 1, 12, $author->id], [$row['title'], $row['function'], $row['maturity'], $row['summary'], $row['sources'], $row['status'], (int) $row['version'], (int) $row['review_months'], (int) $row['drafted_by_user_id']]);
        $this->assertSame(['From the shape', 'From the template', 'grow', null, null, null], [$row['prerequisites'], $row['duration'], $row['stage'], $row['purpose'], $row['indicators'], $row['completion_criteria']]);
        $this->assertSame(['tasks'], json_decode((string) $row['platforms'], true));
        $this->assertSame(3, (int) $row['journey_level']);

        $second = (array) DB::table('process_templates')->where('slug', 'pin-second')->first();
        $this->assertSame(['manage', 6, null, null], [$second['stage'], (int) $second['review_months'], $second['platforms'], $second['journey_level']]);
        $this->assertSame('essential', json_decode($second['steps'], true)[0]['level']);
    }

    public function test_a_template_already_there_is_never_touched_and_a_missing_file_loads_nothing(): void
    {
        $file = $this->write('templates_batch98_money.php', ['pin-once' => ['title' => 'First', 'function' => 'finance', 'maturity' => 'growing', 'summary' => 'S', 'sources' => 'S', 'steps' => [['title' => 'A']]]]);
        $this->assertSame(1, TemplateDrafts::load($file));

        $this->write('templates_batch98_money.php', ['pin-once' => ['title' => 'Changed', 'function' => 'finance', 'maturity' => 'growing', 'summary' => 'S', 'sources' => 'S', 'steps' => [['title' => 'A']]]]);
        $this->assertSame(0, TemplateDrafts::load($file));
        $this->assertSame('First', DB::table('process_templates')->where('slug', 'pin-once')->value('title'));

        $this->assertSame(0, TemplateDrafts::load($this->dir.'/templates_batch97_none.php'));
    }

    public function test_a_file_not_named_as_a_batch_part_takes_no_shape(): void
    {
        $this->write('shape_batch98.php', ['pin-loose' => ['prerequisites' => 'Shape', 'levels' => ['a']]]);
        $file = $this->write('loose.php', ['pin-loose' => ['title' => 'Loose', 'function' => 'finance', 'maturity' => 'established', 'summary' => 'S', 'sources' => 'S', 'steps' => [['title' => 'A']]]]);

        $this->assertSame(1, TemplateDrafts::load($file));
        $row = DB::table('process_templates')->where('slug', 'pin-loose')->first();
        $this->assertNull($row->prerequisites);
        $this->assertSame('grow', $row->stage);
        $this->assertSame('essential', json_decode($row->steps, true)[0]['level']);
    }
}
