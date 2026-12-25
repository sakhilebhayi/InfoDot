<?php

namespace Tests\Feature\Earn;

use App\Support\Earn\PackDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Owner, 2026-12-12: InfoDot is never called free. The packs are data, so the view guard (NoFreeWordingTest) does not see them. */
class PacksNeverSayFreeAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_pack_file_calls_infodot_or_a_dot_platform_free(): void
    {
        foreach ((array) glob(database_path('earn/*.php')) as $path) {
            $this->assertDoesNotMatchRegularExpression('/\bfree (InfoDot|Dot\.)/i', (string) file_get_contents((string) $path), basename((string) $path));
        }
    }

    public function test_live_packs_lose_the_word_once_and_other_packs_are_left_alone(): void
    {
        DB::table('business_packs')->delete();
        PackDrafts::load(database_path('earn/packs_batch6_e.php'));
        $slugs = DB::table('business_packs')->orderBy('id')->pluck('slug');
        [$one, $two, $untouched] = $slugs->all();
        $before = DB::table('business_packs')->where('slug', $untouched)->first();
        DB::table('business_packs')->where('slug', $one)->update(['status' => 'published', 'steps' => 'Step 1: Create a free InfoDot account and ask.']);
        DB::table('business_packs')->where('slug', $two)->update(['needs' => 'Use your free InfoDot account. A free Google account.']);

        $migration = require database_path('migrations/2027_01_01_100000_take_the_word_free_out_of_business_packs.php');
        $migration->up();
        $migration->up();

        $this->assertDatabaseHas('business_packs', ['slug' => $one, 'steps' => 'Step 1: Create an InfoDot account and ask.', 'version' => 2, 'status' => 'published']);
        $this->assertDatabaseHas('business_packs', ['slug' => $two, 'needs' => 'Use your InfoDot account. A free Google account.', 'version' => 2]);
        $this->assertEquals($before, DB::table('business_packs')->where('slug', $untouched)->first());
    }
}
