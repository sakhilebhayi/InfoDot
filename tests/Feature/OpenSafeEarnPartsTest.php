<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** R-76: the parts the owner opened on 2026-12-02 are open after the migrations, and the money parts and packs are not. */
class OpenSafeEarnPartsTest extends TestCase
{
    use RefreshDatabase;

    /** Tests start with the Earn parts closed (tests/TestCase); this runs the migration that opens them on the live site. */
    private function runTheMigration(): void
    {
        (require database_path('migrations/2026_12_02_200000_open_the_safe_earn_parts.php'))->up();
    }

    public function test_the_safe_parts_are_open_and_the_rest_are_not(): void
    {
        $this->runTheMigration();

        foreach (['idea_finder', 'starter_kits', 'first_income_challenge', 'copy_a_business', 'sell_what_you_know'] as $key) {
            $this->assertSame('available', DB::table('platform_features')->where('platform_key', 'infodot')->where('key', $key)->value('state'), $key);
        }
        foreach (['business_packs', 'gigs', 'partners'] as $key) {
            $this->assertNotSame('available', DB::table('platform_features')->where('platform_key', 'infodot')->where('key', $key)->value('state'), $key);
        }

        $this->get('/earn')->assertOk();
        $this->get('/earn/idea-finder')->assertOk();
        $this->get('/earn/challenge')->assertOk();
        $this->get('/earn/packs')->assertNotFound();
        $this->get('/earn/partners')->assertNotFound();
    }

    public function test_the_public_menu_shows_earn_only_while_a_part_is_open(): void
    {
        $this->runTheMigration();
        $this->get('/')->assertSee('href="'.route('earn').'"', false);

        DB::table('platform_features')->where('platform_key', 'infodot')->update(['state' => 'development']);

        $this->get('/faqs')->assertDontSee('href="'.route('earn').'"', false);
    }
}
