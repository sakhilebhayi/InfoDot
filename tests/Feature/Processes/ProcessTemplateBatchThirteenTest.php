<?php

namespace Tests\Feature\Processes;

use App\Support\Departments;

/**
 * Business Operating System R3: the twelve processes the department audit found missing, held to the batch B1 checks and the owner's later
 * wording rules. The files are templates_batch_13_*: a name starting templates_batch1 would also be read by the first batch's loaders.
 */
class ProcessTemplateBatchThirteenTest extends ProcessTemplateBatchTwoTest
{
    protected const BATCH = 'templates_batch_13_';

    protected const STAGE = 'manage';

    /** slug => the department it belongs to */
    private const HOMES = [
        'retrenching-employees-fairly' => 'people',
        'preparing-the-employment-equity-plan-and-report' => 'people',
        'managing-long-illness-or-injury' => 'people',
        'running-health-and-safety-representatives-and-the-committee' => 'legal',
        'answering-a-legal-claim-or-letter-of-demand' => 'legal',
        'keeping-one-register-of-all-contracts' => 'legal',
        'reviewing-doubtful-debts-and-writing-off-bad-debts' => 'finance',
        'responding-to-a-cyber-attack-or-lost-device' => 'it',
        'planning-the-week-s-work-and-capacity' => 'operations',
        'managing-subcontractors-from-appointment-to-payment' => 'operations',
        'handling-customer-support-requests' => 'service',
        'approving-purchases-and-issuing-purchase-orders' => 'procurement',
    ];

    protected const SLUGS = [
        'retrenching-employees-fairly', 'preparing-the-employment-equity-plan-and-report', 'managing-long-illness-or-injury',
        'running-health-and-safety-representatives-and-the-committee', 'answering-a-legal-claim-or-letter-of-demand',
        'keeping-one-register-of-all-contracts', 'reviewing-doubtful-debts-and-writing-off-bad-debts', 'responding-to-a-cyber-attack-or-lost-device',
        'planning-the-week-s-work-and-capacity', 'managing-subcontractors-from-appointment-to-payment', 'handling-customer-support-requests',
        'approving-purchases-and-issuing-purchase-orders',
    ];

    public function test_each_one_has_its_department(): void
    {
        foreach (self::HOMES as $slug => $department) {
            $this->assertSame($department, Departments::ofTemplate($slug), $slug);
        }
    }

    public function test_the_words_the_owner_ruled_out_are_not_used(): void
    {
        foreach ((array) glob(database_path('processes/templates_batch_13_*.php')) as $file) {
            foreach ((array) require (string) $file as $slug => $template) {
                $words = (string) json_encode(array_diff_key($template, ['sources' => 1]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $this->assertDoesNotMatchRegularExpression('/\b(free|teams?)\b| - /i', $words, $slug);
            }
        }
    }

    public function test_every_process_a_text_points_to_exists(): void
    {
        $titles = [];
        foreach ((array) glob(database_path('processes/templates_*.php')) as $file) {
            $titles = [...$titles, ...array_column((array) require (string) $file, 'title')];
        }

        foreach ((array) glob(database_path('processes/templates_batch_13_*.php')) as $file) {
            // "the <Title> process": the capital letter marks a title, as in every other batch.
            preg_match_all('/\bthe ([A-Z][^.:;"()]{8,90}?) process\b/', (string) file_get_contents((string) $file), $named);
            foreach (array_unique($named[1]) as $title) {
                $this->assertContains(str_replace("\\'", "'", $title), $titles, basename((string) $file).' points to a process that does not exist');
            }
        }
    }
}
