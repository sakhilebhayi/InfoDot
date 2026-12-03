<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * R-76: the first ten packs, rewritten to the standard of the third batch (a numbered path with a "you are done when" on every step, a
 * labelled worked price example in place of unsourced example prices, legal notes and a list of the sources opened on 2026-12-03). Only the words
 * change: the fields the idea finder matches on (starts with, budget, hours, place, skills, enjoys, tools) and the title stay exactly as they were,
 * and the status stays what it is. Each pack's version goes up by one.
 */
return new class extends Migration
{
    private const FILES = ['packs_batch4_a.php', 'packs_batch4_b.php', 'packs_batch4_c.php', 'packs_batch4_d.php'];

    private const WORDS = ['offer', 'steps', 'who_buys', 'price_note', 'needs', 'first_customer', 'templates', 'legal_tax', 'first_1000', 'sources'];

    public function up(): void
    {
        foreach (self::FILES as $file) {
            $path = database_path('earn/'.$file);
            if (! is_file($path)) {
                continue;
            }

            foreach ((array) require $path as $slug => $pack) {
                $row = DB::table('business_packs')->where('slug', $slug)->first();
                if ($row === null) {
                    continue;
                }

                $update = array_intersect_key($pack, array_flip(self::WORDS));
                DB::table('business_packs')->where('slug', $slug)->update($update + ['version' => (int) $row->version + 1, 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // The earlier wording is in packs_first_five.php and packs_next_five.php; a rollback leaves the upgraded words in place.
    }
};
