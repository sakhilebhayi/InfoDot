<?php

namespace Tests\Feature\Earn;

use App\Support\Earn\PackDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The 2027 SAMPRA fees and the working advertising board links reach packs that are already on the site, once, and match the files. */
class MusicLicencePriceCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_31_100000_give_business_packs_the_2027_music_licence_prices.php';

    public function test_live_packs_get_the_new_words_once_and_match_the_files(): void
    {
        DB::table('business_packs')->delete();
        foreach ((array) glob(database_path('earn/packs_batch*.php')) as $path) {
            PackDrafts::load((string) $path);
        }
        $migration = require database_path(self::MIGRATION);

        foreach ($migration::CORRECTIONS as $slug => $fields) {
            $file = (array) DB::table('business_packs')->where('slug', $slug)->first();
            $this->assertNotEmpty($file, $slug);
            // Put the live copy back to its old wording, as it is on the site today. Pairs are undone one at a time, because two may share new words.
            $old = [];
            foreach ($fields as $field => $pairs) {
                $old[$field] = $file[$field];
                foreach ($pairs as [$before, $after]) {
                    $this->assertStringContainsString($after, (string) $file[$field], "$slug $field");
                    $old[$field] = substr_replace($old[$field], $before, (int) strpos($old[$field], $after), strlen($after));
                }
            }
            DB::table('business_packs')->where('slug', $slug)->update($old + ['status' => 'published']);

            $migration->up();
            $migration->up();

            $now = (array) DB::table('business_packs')->where('slug', $slug)->first();
            foreach (array_keys($fields) as $field) {
                $this->assertSame($file[$field], $now[$field], "$slug $field");
            }
            $this->assertSame((int) $file['version'] + 1, (int) $now['version'], $slug);
            $this->assertSame('published', $now['status'], $slug);
        }
    }

    public function test_no_pack_quotes_an_expired_music_fee_or_a_dead_advertising_link(): void
    {
        foreach ((array) glob(database_path('earn/packs_batch*.php')) as $path) {
            $this->assertDoesNotMatchRegularExpression('/SAMPRA-202[0-6]-|arb\.org\.za\/[A-Za-z]/', (string) file_get_contents((string) $path), basename((string) $path));
        }
    }

    public function test_words_a_reviewer_has_already_changed_are_left_alone(): void
    {
        PackDrafts::load(database_path('earn/packs_batch6_j.php'));
        DB::table('business_packs')->where('slug', 'dance-or-drama-classes')->update(['needs' => 'Reworded by a reviewer.', 'version' => 4]);
        $before = DB::table('business_packs')->where('slug', 'dance-or-drama-classes')->first();

        (require database_path(self::MIGRATION))->up();

        $this->assertEquals($before, DB::table('business_packs')->where('slug', 'dance-or-drama-classes')->first());
    }
}
