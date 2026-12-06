<?php

namespace Tests\Feature;

use App\Models\BusinessPack;
use App\Models\PlatformFeature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Owner, 2026-12-06: pages with a very long list show a screenful at a time with a "Load more" control. Every row stays in the page (for search
 * engines and for people without scripts); resources/js/load-more.js holds back the rows past the first screenful.
 */
class LongListsLoadMoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_packs_page_keeps_every_pack_in_the_page_and_marks_the_list_for_load_more(): void
    {
        PlatformFeature::query()->where('platform_key', 'infodot')->where('key', 'business_packs')->update(['state' => PlatformFeature::AVAILABLE]);
        BusinessPack::query()->update(['status' => BusinessPack::PUBLISHED, 'published_at' => now()]);
        $packs = BusinessPack::published()->count();
        $this->assertGreaterThan(0, $packs);

        $html = $this->get(route('earn.packs'))->assertOk()->assertSee('data-load-more="24"', false)->assertSee('data-load-more-noun="packs"', false)->getContent();

        $this->assertSame($packs, substr_count($html, 'class="ix-platecard"'), 'no pack is left out of the page');
    }

    public function test_the_long_lists_are_marked_and_the_script_is_part_of_the_site(): void
    {
        foreach ([
            'earn/models.blade.php' => 2,
            'questions/index.blade.php' => 1,
            'solutions/index.blade.php' => 1,
            'seminars/index.blade.php' => 2,
        ] as $view => $lists) {
            $this->assertSame($lists, substr_count((string) file_get_contents(resource_path('views/'.$view)), 'data-load-more="'), $view);
        }

        $this->assertStringContainsString("import './load-more';", (string) file_get_contents(resource_path('js/app.js')));

        $script = (string) file_get_contents(resource_path('js/load-more.js'));
        $this->assertStringContainsString("role', 'status'", $script, 'the count is announced');
        $this->assertStringContainsString('.focus(', $script, 'the keyboard continues from the first new row');
        $this->assertStringNotContainsString('fetch(', $script, 'nothing is requested: the rows are already in the page');
    }
}
