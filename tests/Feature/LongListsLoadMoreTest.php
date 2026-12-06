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

    public function test_a_pack_page_opens_with_its_facts_a_way_to_start_and_another_pack_to_try(): void
    {
        PlatformFeature::query()->where('platform_key', 'infodot')->where('key', 'business_packs')->update(['state' => PlatformFeature::AVAILABLE]);
        BusinessPack::query()->update(['status' => BusinessPack::PUBLISHED, 'published_at' => now()]);
        $pack = BusinessPack::published()->firstOrFail();
        $steps = count($pack->lines('steps'));

        $html = $this->get(route('earn.pack', $pack))->assertOk()
            ->assertSee('class="ix-packfacts"', false)
            ->assertSee('<b>'.$steps.'</b> steps', false)
            ->assertSee('<b>'.$pack->hours_per_week.'</b> hours a week', false)
            ->assertSee('Start at step 1')
            ->assertSee('data-head-next', false)
            ->assertSee('data-cheer', false)
            ->assertSee('Not the one for you?')
            ->assertSee('Pick another for me')
            ->assertSee('not promises')
            ->getContent();

        // "Pick another for me" never points back at the pack on screen.
        preg_match('/href="([^"]+)" data-yard-lucky/', $html, $found);
        $this->assertNotEmpty($found);
        $this->assertNotSame(route('earn.pack', $pack), $found[1]);

        // With a single pack published there is no other pack to offer.
        BusinessPack::query()->whereKeyNot($pack->getKey())->update(['status' => BusinessPack::IN_REVIEW]);
        $this->get(route('earn.pack', $pack))->assertOk()->assertDontSee('Pick another for me')->assertSee('See all the packs');
    }

    public function test_the_earn_landing_counts_its_open_ways_and_opens_the_same_doors_as_the_packs_page(): void
    {
        PlatformFeature::query()->where('platform_key', 'infodot')->whereIn('key', ['idea_finder', 'business_packs'])->update(['state' => PlatformFeature::AVAILABLE]);
        BusinessPack::query()->update(['status' => BusinessPack::PUBLISHED, 'published_at' => now()]);
        $total = BusinessPack::published()->count();
        $phone = BusinessPack::published()->where('starts_with', 'phone')->count();

        $html = $this->get(route('earn'))->assertOk()
            ->assertSee('to start earning without a business idea')
            ->assertSee('Find one that fits me')
            ->assertSee('data-yard-lucky', false)
            ->assertSee('What do you have right now?')
            ->assertSee('href="'.route('earn.packs', ['with' => 'phone']).'"', false)
            ->assertSee('<b>'.$phone.'</b> '.($phone === 1 ? 'pack' : 'packs'), false)
            ->assertSee('<b>'.$total.'</b> '.($total === 1 ? 'pack' : 'packs'), false)
            ->assertSee('Find an idea that fits you')
            ->assertSee('Pick a ready-made business')
            ->assertSee('Nothing here promises income')
            ->getContent();

        // The headline counts exactly the ways that are open.
        $ways = substr_count($html, 'class="ix-way"');
        $this->assertGreaterThanOrEqual(2, $ways);
        $this->assertStringContainsString($ways.' ways to start earning', $html);

        // With packs closed there are no doors, no pick and one way fewer.
        PlatformFeature::query()->where('platform_key', 'infodot')->where('key', 'business_packs')->update(['state' => PlatformFeature::DISABLED]);
        $closed = $this->get(route('earn'))->assertOk()->assertDontSee('What do you have right now?')->assertDontSee('data-yard-lucky', false)->assertDontSee('Pick a ready-made business')->getContent();
        $this->assertSame($ways - 1, substr_count($closed, 'class="ix-way"'));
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
