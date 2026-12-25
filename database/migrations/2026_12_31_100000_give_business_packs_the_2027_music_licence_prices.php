<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Three business packs quote SAMPRA licence fees that end on 31 December 2026 or are older, and three link to pages the Advertising Regulatory
 * Board has taken down. The source files are corrected in the same change. Only the exact old words are replaced, so text a reviewer has already
 * reworded is left alone. A pack that changes goes up one version; its status does not change.
 */
return new class extends Migration
{
    /** @var array<string, array<string, list<array{0: string, 1: string}>>> pack slug => field => old words, new words */
    public const CORRECTIONS = [
        'community-fitness-classes' => [
            'legal_tax' => [[
                "SAMPRA's 2026 tariff for fitness studios with no more than 10 members a session is a flat R830.77 a studio a year plus VAT.",
                "SAMPRA's 2027 tariff for fitness studios with no more than 10 members a session is a flat R863.17 a studio a year plus VAT.",
            ]],
            'sources' => [[
                'Tariff 36, fitness studios, 2026: SAMPRA: https://www.sampra.org.za/wp-content/uploads/2025/11/SAMPRA-2026-TARIFF-36-FITNESS-STUDIOS.pdf: 2026',
                'Tariff 36, fitness studios, 2027: SAMPRA: https://sampra.org.za/wp-content/uploads/2026/11/SAMPRA-2027-TARIFF-36-FITNESS-STUDIOS.pdf: 2027',
            ]],
        ],
        'dance-or-drama-classes' => [
            'steps' => [[
                "SAMPRA's 2026 Tariff 16 for dance teachers starts at R1 364.20 a year plus VAT",
                "SAMPRA's 2027 Tariff 16 for dance teachers starts at R1 417.40 a year plus VAT",
            ]],
            'price_note' => [[
                'the SAMPRA minimum of R1 364.20 a year is about R114 a month before VAT',
                'the SAMPRA minimum of R1 417.40 a year is about R118 a month before VAT',
            ]],
            'needs' => [[
                "SAMPRA's 2026 minimum for dance teachers is R1 364.20 a year plus VAT.",
                "SAMPRA's 2027 minimum for dance teachers is R1 417.40 a year plus VAT.",
            ]],
            'legal_tax' => [[
                '1 January to 31 December 2026, is R1 364.20 a year for 1 to 2 000 attendances and R1 723.85 for 2 001 to 4 000',
                '1 January to 31 December 2027, is R1 417.40 a year for 1 to 2 000 attendances and R1 791.08 for 2 001 to 4 000',
            ]],
            'sources' => [[
                'dance teachers and dancing schools, 2026: SAMPRA: https://www.sampra.org.za/wp-content/uploads/2025/11/SAMPRA-2026-TARIFF-16-DANCE-TEACHERS-DANCING-SCHOOLS.pdf: 2026',
                'dance teachers and dancing schools, 2027: SAMPRA: https://sampra.org.za/wp-content/uploads/2026/11/SAMPRA-2027-TARIFF-16-DANCE-TEACHERS-DANCING-SCHOOLS.pdf: 2027',
            ]],
        ],
        'mobile-dj-and-sound-hire' => [
            'steps' => [[
                "and has a tariff for mobile DJs. Apply on sampra.org.za or email licensing@sampra.org.za and ask for today's fee.",
                'and its 2027 tariff for mobile DJs is R3 221.41 a year plus VAT for each DJ unit. Apply on sampra.org.za or email licensing@sampra.org.za.',
            ]],
            'price_note' => [
                [
                    'Add a share of your yearly licence fees, for example R50 an event. Cost is R1 160. Add a margin of about 20 percent (R230) and the example price is about R1 400 for a five-hour party.',
                    "Add a share of your yearly licence fees: SAMPRA's 2027 fee is about R3 705 with VAT, which is R93 an event if you play 40 events a year. SAMRO's fee comes on top. Cost is R1 203. Add a margin of about 16 percent (R197) and the example price is R1 400 for a five-hour party. With fewer events the share is bigger, so work out your own.",
                ],
            ],
            'needs' => [
                [
                    "Ask each for today's fee: we could not confirm current figures. SAMPRA's 2023 tariff was R2 689,23 a year for each DJ unit before VAT, and that figure is now out of date.",
                    "SAMPRA's 2027 fee is R3 221.41 a year plus VAT for each DJ unit, about R3 705 in all. Ask SAMRO for its fee: we could not confirm it.",
                ],
                [
                    'It does not cover the licence fees or buying speakers.',
                    'It does not cover buying speakers or the licence fees, which you pay before the first event.',
                ],
            ],
            'legal_tax' => [[
                'Fees: we could not confirm current fees. Ask each body for a written quote.',
                "Fees: SAMPRA's Tariff 13-01, 1 January to 31 December 2027, is a flat R3 221.41 a year for each DJ unit, plus VAT. We could not confirm SAMRO's fee: ask for a written quote.",
            ]],
            'first_1000' => [[
                'and a share of your licence fees. Your income is what is left after costs, not the sales.',
                "and a share of your licence fees. SAMPRA's licence for the year costs more than these two events bring in, so it takes more bookings to earn it back. Your income is what is left after costs, not the sales.",
            ]],
            'sources' => [[
                'Tariff 13, Mobile DJs, 2023: SAMPRA: https://www.sampra.org.za/wp-content/uploads/2022/12/SAMPRA-2023-TARIFF-13-MOBILE-DJS.pdf: 2023-01-01',
                'Tariff 13-01, Mobile DJs, annual fee, 2027: SAMPRA: https://sampra.org.za/wp-content/uploads/2026/11/SAMPRA-2027-TARIFF-13-01-MOBILE-DJS-ANNUAL-FEE.pdf: 2027',
            ]],
        ],
        'candles-soap-and-household-detergents' => [
            'sources' => [[
                'http://www.arb.org.za/ARB_codes_2026_versioned/Appendices_versioned_2026/Appendix_Cosmetics_v2026-03.pdf',
                'https://www.arb.org.za/',
            ]],
        ],
        'social-media-manager' => [
            'sources' => [
                ['https://arb.org.za/code-file-downloads/Appendix_Social_Media_v2026-02.pdf', 'https://www.arb.org.za/'],
                ['https://arb.org.za/code-file-downloads/Section_II_General_Principles-v2026-04-07.pdf', 'https://www.arb.org.za/'],
            ],
        ],
        'google-business-setup' => [
            'sources' => [[
                'https://www.arb.org.za/assets/section-ii-general-principles-v2025.1.pdf',
                'https://www.arb.org.za/',
            ]],
        ],
    ];

    public function up(): void
    {
        foreach (self::CORRECTIONS as $slug => $fields) {
            $pack = DB::table('business_packs')->where('slug', $slug)->first();
            if ($pack === null) {
                continue;
            }

            $changed = [];
            foreach ($fields as $field => $pairs) {
                $text = str_replace(array_column($pairs, 0), array_column($pairs, 1), (string) $pack->{$field});
                if ($text !== (string) $pack->{$field}) {
                    $changed[$field] = $text;
                }
            }

            if ($changed !== []) {
                DB::table('business_packs')->where('slug', $slug)->update($changed + ['version' => (int) $pack->version + 1, 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // Expired prices and dead links are not put back.
    }
};
