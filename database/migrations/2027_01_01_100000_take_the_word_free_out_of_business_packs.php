<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owner, 2026-12-12: nothing on InfoDot says "free". The packs were written before that and tell the reader to create "a free InfoDot account".
 * The source files are corrected in the same change. Only those exact words are replaced. A pack that changes goes up one version; its
 * status does not change.
 */
return new class extends Migration
{
    public const WORDS = ['a free InfoDot account' => 'an InfoDot account', 'your free InfoDot account' => 'your InfoDot account'];

    public const FIELDS = ['offer', 'steps', 'who_buys', 'price_note', 'needs', 'first_customer', 'templates', 'legal_tax', 'first_1000', 'sources'];

    public function up(): void
    {
        foreach (DB::table('business_packs')->orderBy('id')->get(['id', 'version', ...self::FIELDS]) as $pack) {
            $changed = [];
            foreach (self::FIELDS as $field) {
                $text = strtr((string) $pack->{$field}, self::WORDS);
                if ($text !== (string) $pack->{$field}) {
                    $changed[$field] = $text;
                }
            }

            if ($changed !== []) {
                DB::table('business_packs')->where('id', $pack->id)->update($changed + ['version' => (int) $pack->version + 1, 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // The word is not put back.
    }
};
