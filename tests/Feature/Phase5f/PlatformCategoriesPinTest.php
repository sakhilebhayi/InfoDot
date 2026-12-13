<?php

namespace Tests\Feature\Phase5f;

use App\Support\PlatformCategories;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Refactoring Phase 5f: pins PlatformCategories as it is today: the ten categories and their names in order, the plate (code and tone) of
 * each, and how primary() picks the first category it knows from whatever it is given.
 */
class PlatformCategoriesPinTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_ten_categories_and_their_names_in_order(): void
    {
        $this->assertSame([
            'business_management' => 'Business Management',
            'finance_administration' => 'Finance and Administration',
            'productivity_collaboration' => 'Productivity and Collaboration',
            'sales_commerce' => 'Sales and Commerce',
            'marketing_design' => 'Marketing and Design',
            'data_intelligence' => 'Data and Intelligence',
            'human_resources' => 'Human Resources',
            'learning_development' => 'Learning and Development',
            'operations_industry' => 'Operations and Industry',
            'automation_ai' => 'Automation and AI',
        ], PlatformCategories::ALL);
    }

    public function test_every_category_has_its_plate_code_and_tone(): void
    {
        $this->assertSame(array_keys(PlatformCategories::ALL), array_keys(PlatformCategories::PLATES));
        $this->assertSame([
            'business_management' => ['BSNS', 'people'],
            'finance_administration' => ['FINA', 'files'],
            'productivity_collaboration' => ['WORK', 'knowledge'],
            'sales_commerce' => ['SALE', 'platforms'],
            'marketing_design' => ['MRKT', 'documents'],
            'data_intelligence' => ['DATA', 'analytics'],
            'human_resources' => ['CREW', 'people'],
            'learning_development' => ['LEARN', 'documents'],
            'operations_industry' => ['OPER', 'files'],
            'automation_ai' => ['AUTO', 'analytics'],
        ], PlatformCategories::PLATES);
    }

    public function test_primary_is_the_first_known_key_in_the_order_given(): void
    {
        $this->assertSame('human_resources', PlatformCategories::primary(['human_resources', 'business_management']));
        $this->assertSame('sales_commerce', PlatformCategories::primary(['not_a_category', 'sales_commerce', 'automation_ai']));
        $this->assertSame('data_intelligence', PlatformCategories::primary(['first' => 'data_intelligence']));
    }

    public function test_primary_accepts_a_single_key_as_a_string(): void
    {
        $this->assertSame('marketing_design', PlatformCategories::primary('marketing_design'));
        $this->assertNull(PlatformCategories::primary('Marketing and Design'));
    }

    public function test_primary_is_null_when_nothing_given_is_a_known_key(): void
    {
        $this->assertNull(PlatformCategories::primary(null));
        $this->assertNull(PlatformCategories::primary([]));
        $this->assertNull(PlatformCategories::primary(['unknown', 'Business Management', 'BUSINESS_MANAGEMENT']));
    }

    public function test_primary_skips_values_that_are_not_strings(): void
    {
        $this->assertSame('automation_ai', PlatformCategories::primary([0, 1.5, true, null, ['sales_commerce'], 'automation_ai']));
    }

    public function test_primary_reads_the_items_of_a_collection(): void
    {
        $this->assertSame('sales_commerce', PlatformCategories::primary(collect(['sales_commerce'])));
    }
}
