<?php

namespace Tests\Feature\Processes;

use App\Services\Knowledge\KnowledgeSeeder;
use App\Support\Processes\IndustryLibrary;
use App\Support\Processes\SkillCatalogue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Skills to business (owner brief 2026-12-26): every skill leads to a business that has its processes and its guide, in plain words. */
class SkillCatalogueTest extends TestCase
{
    public function test_every_business_is_complete_and_leads_to_content_that_exists(): void
    {
        $map = IndustryLibrary::map(IndustryLibrary::TRADE);
        $used = [];

        foreach (SkillCatalogue::all() as $key => $entry) {
            $this->assertArrayHasKey($entry['industry'], $map['areas'], $key);
            foreach (['start', 'run'] as $part) {
                $this->assertSame($entry['industry'], $map['processes'][$entry[$part]] ?? null, "$key $part");
                $used[] = $entry[$part];
            }
            $errors = [];
            $this->assertNotNull(app(KnowledgeSeeder::class)->parseFile(database_path('knowledge/trades/'.$entry['guide'].'.md'), $errors), $key);
            $this->assertSame([], $errors, $key);
            $this->assertGreaterThanOrEqual(8, count($entry['can']), $key);
            $this->assertGreaterThanOrEqual(6, count($entry['equipment']), $key);
            $this->assertGreaterThanOrEqual(5, count($entry['problems']), $key);
            $this->assertDoesNotMatchRegularExpression('/[\x{2013}\x{2014}]|\bteams?\b|\bfree\b/iu', (string) json_encode($entry, JSON_UNESCAPED_UNICODE), $key);
        }

        $this->assertEqualsCanonicalizing(array_keys($map['processes']), $used, 'every trade process belongs to one business');
    }

    public function test_work_the_law_restricts_says_so(): void
    {
        foreach (['electrical-contracting', 'cctv-and-access-control', 'plumbing', 'small-building', 'solar-and-inverters', 'generators', 'air-conditioning-and-refrigeration', 'gas-installation', 'electric-fences-and-gate-motors'] as $key) {
            $this->assertNotEmpty(SkillCatalogue::all()[$key]['restricted'], $key);
        }
    }

    #[DataProvider('words')]
    public function test_what_a_person_says_they_can_do_finds_the_business(string $words, string $business): void
    {
        $this->assertSame($business, SkillCatalogue::find($words)[0] ?? null);
    }

    /** @return array<string, array{string, string}> */
    public static function words(): array
    {
        return [
            'the brief\'s cameras' => ['I know how to install CCTV cameras', 'cctv-and-access-control'],
            'the brief\'s furniture' => ['I know how to manufacture furniture, but I don\'t know how to sell it commercially', 'furniture-making'],
            'cars' => ['I fix cars', 'motor-workshop'],
            'wifi' => ['installing wifi for offices', 'network-installation'],
            'electrical' => ['I am a qualified electrician', 'electrical-contracting'],
            'wood' => ['fixing broken tables', 'furniture-making'],
            'plumbing' => ['I fix geysers and burst pipes', 'plumbing'],
            'building' => ['I lay bricks and plaster walls', 'small-building'],
            'roof sheets' => ['I replace roof sheets and tiles on a roof', 'roofing'],
            'flat roofs' => ['I waterproof flat roofs', 'waterproofing'],
            'damp' => ['I treat damp walls', 'waterproofing'],
            'painting' => ['I paint houses', 'painting'],
            'tiling' => ['I can tile bathroom floors', 'tiling'],
            'ceilings' => ['I put up ceilings and drywall', 'ceilings-and-drywall'],
            'paving' => ['I pave driveways', 'paving-and-landscaping'],
            'gardens' => ['I look after gardens', 'paving-and-landscaping'],
            'welding' => ['I weld gates and burglar bars', 'welding-and-steelwork'],
            'gates' => ['I install gates', 'welding-and-steelwork'],
            'windows' => ['I fit aluminium windows', 'aluminium-and-glass'],
            'solar' => ['I install solar panels', 'solar-and-inverters'],
            'batteries' => ['I fit inverters and batteries', 'solar-and-inverters'],
            'generators' => ['I service generators', 'generators'],
            'air conditioners' => ['I install air conditioners', 'air-conditioning-and-refrigeration'],
            'fridges at home' => ['I fix fridges and washing machines', 'appliance-repairs'],
            'phones' => ['I fix cell phones', 'phone-and-computer-repairs'],
            'laptops' => ['I repair laptops', 'phone-and-computer-repairs'],
            'fibre' => ['I install fibre', 'fibre-installation'],
            'motors' => ['I rewind electric motors', 'motor-and-pump-repairs'],
            'pumps' => ['I repair pumps', 'motor-and-pump-repairs'],
            'plc' => ['I program PLCs', 'automation-and-control'],
            'fences' => ['I install electric fences', 'electric-fences-and-gate-motors'],
            'gate motors' => ['I install gate motors', 'electric-fences-and-gate-motors'],
            'gas' => ['I install gas stoves', 'gas-installation'],
        ];
    }

    public function test_words_that_fit_nothing_find_nothing(): void
    {
        $this->assertSame([], SkillCatalogue::find('I am good at baking cakes'));
        $this->assertSame([], SkillCatalogue::find('I can fix and install'));
        $this->assertSame([], SkillCatalogue::find('I can sew'), 'sewing is not sewers');
        $this->assertSame([], SkillCatalogue::find(''));
    }
}
