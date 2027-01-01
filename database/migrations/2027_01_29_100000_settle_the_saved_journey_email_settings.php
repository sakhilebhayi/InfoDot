<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Progress emails E0. The settings page was saved once, on 2026-12-26, with nothing changed: that put all seven sequences on record as switched
 * on, and kept the built-in text of several emails as if staff had written it, because a browser sends line breaks as CR LF. Both would win over
 * the approved words and over the sequences now built switched off. Text staff really changed is left alone, and so is everything saved later.
 */
return new class extends Migration
{
    /** The built-in text of each email before E0, as sha1 of its paragraphs. */
    private const OLD = [
        'verify_24h' => 'c49ec6fd3e3a787d5ce828012b08da3ac637f5a8',
        'verify_72h' => 'b7042151d1d89ce24d55fc21bbe8be3b278f0313',
        'profile_24h' => 'c31e048fb95b28fdf99935c3b816acbaa03c5279',
        'profile_120h' => '4176f6c2a58aa749f60208fd575562eaf60bf930',
        'platforms_72h' => '07c4ad00a18d9edbefcefa15629e706ad8be4f20',
        'platforms_240h' => '1d33b3455f30f88cc6576d7450459cbea36c3fa0',
        'team_168h' => '4ecae710c9059feaa7859afe72417e6c03c1d539',
        'inactive_30d' => '02b9fea698e993437df1807b3f4c596ab1f1fadd',
        'inactive_90d' => '9ce042ce67dc95551472af39a7aaebc435875807',
    ];

    public function up(): void
    {
        DB::table('journey_mail_settings')->where('step', '*')->whereIn('sequence', ['platforms', 'team', 'education', 'inactive'])->update(['enabled' => false]);

        foreach (DB::table('journey_mail_settings')->whereNotNull('body')->get() as $row) {
            if ((self::OLD[$row->step] ?? null) === sha1(str_replace("\r\n", "\n", trim((string) $row->body)))) {
                DB::table('journey_mail_settings')->where('id', $row->id)->update(['body' => null]);
            }
        }
    }

    public function down(): void
    {
        // Nothing to bring back: the text is the built-in one, and a sequence is switched on again on the settings page.
    }
};
