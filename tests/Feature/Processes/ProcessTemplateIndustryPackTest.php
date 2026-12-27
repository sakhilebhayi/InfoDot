<?php

namespace Tests\Feature\Processes;

use App\Support\IndustryPacks;

/** Business Operating System R8: the twelve industry pack processes for shops, restaurants and builders, held to the same checks as every other batch. */
class ProcessTemplateIndustryPackTest extends ProcessTemplateBatchTwoTest
{
    protected const BATCH = 'templates_batch_14_';

    protected const STAGE = 'manage';

    protected const SLUGS = [
        'choosing-the-range-and-buying-for-the-season', 'planning-prices-promotions-and-markdowns', 'preventing-stock-loss-in-a-shop',
        'cashing-up-the-till-at-the-end-of-a-shift', 'doing-the-daily-food-safety-checks', 'costing-recipes-and-pricing-the-menu',
        'training-food-handlers-and-keeping-the-records', 'closing-a-restaurant-shift-with-cash-cards-and-tips', 'pricing-a-building-job-from-the-drawings',
        'opening-a-building-site-with-its-safety-file', 'keeping-a-daily-site-diary', 'handling-changes-and-claiming-progress-payments',
    ];

    public function test_each_one_is_in_exactly_one_pack(): void
    {
        $this->assertEqualsCanonicalizing(self::SLUGS, array_merge(...array_values(array_map(fn (array $pack) => array_keys($pack['processes']), IndustryPacks::all()))));
    }

    public function test_the_words_the_owner_ruled_out_are_not_used(): void
    {
        foreach ((array) glob(database_path('processes/templates_batch_14_*.php')) as $file) {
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

        foreach ((array) glob(database_path('processes/templates_batch_14_*.php')) as $file) {
            // "the <Title> process": the capital letter marks a title, as in every other batch.
            preg_match_all('/\bthe ([A-Z][^.:;"()]{8,90}?) process\b/', (string) file_get_contents((string) $file), $named);
            foreach (array_unique($named[1]) as $title) {
                $this->assertContains(str_replace("\\'", "'", $title), $titles, basename((string) $file).' points to a process that does not exist');
            }
        }
    }
}
