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

    public function test_the_packs_page_counts_what_is_behind_each_door_and_offers_a_pick(): void
    {
        PlatformFeature::query()->where('platform_key', 'infodot')->where('key', 'business_packs')->update(['state' => PlatformFeature::AVAILABLE]);
        BusinessPack::query()->update(['status' => BusinessPack::PUBLISHED, 'published_at' => now()]);
        $total = BusinessPack::published()->count();
        $phone = BusinessPack::published()->where('starts_with', 'phone')->count();
        $free = BusinessPack::published()->where('budget_cents', 0)->count();

        $this->get(route('earn.packs'))->assertOk()
            ->assertSee($total.' businesses you could start. Which one is yours?')
            ->assertSee('What do you have right now?')
            ->assertSee('<b>'.$phone.'</b> '.($phone === 1 ? 'pack' : 'packs'), false)
            ->assertSee('<b>'.$free.'</b> '.($free === 1 ? 'pack' : 'packs'), false)
            ->assertSee('data-yard-lucky', false)
            ->assertSee('Open the route');

        // A door narrows the list, keeps the whole count in the headline and marks itself as the current one.
        $html = $this->get(route('earn.packs', ['with' => 'phone']))->assertOk()->assertSee('aria-current="true"', false)->assertSee('Show all '.$total)->getContent();
        $this->assertSame($phone, substr_count($html, 'class="ix-platecard"'));

        $this->get(route('earn.packs', ['q' => 'zzzz-no-such-work']))->assertOk()->assertSee('No pack matches that yet.')->assertDontSee('data-yard-lucky', false);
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
