<?php

namespace Tests\Feature\Phase5g;

use App\Models\Team;
use App\Models\TeamProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Refactoring Phase 5g: pins capture:stored-report as it is today: the table (headers, one row per field in a fixed order, the identity
 * match note), the empty, standard, tidy and ask counts, the --ids lines, the --json shapes with and without ids, the closing line, the
 * exit code, and that no stored row is changed.
 */
class CaptureStoredReportPinTest extends TestCase
{
    use RefreshDatabase;

    private const FIELDS = [
        'team_profiles.website',
        'team_profiles.contact_phone',
        'team_profiles.registration_country',
        'team_profiles.billing_country',
        'team_profiles.registration_number',
        'team_profiles.vat_number',
        'team_profiles.links.linkedin',
        'team_profiles.links.facebook',
        'team_profiles.links.instagram',
        'team_profiles.links.x',
        'team_profiles.links.youtube',
        'team_profiles.links.tiktok',
        'team_profiles.links.whatsapp',
        'business_verifications.website',
        'business_verifications.registration_country',
        'business_verifications.phone',
        'business_locations.country',
        'business_locations.province',
        'business_locations.postal_code',
        'bookings.customer_phone',
        'seminar_seller_profiles.vat_number',
        'verified_identities.registration_country',
    ];

    /** @var array<string, TeamProfile> */
    private array $profiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function profile(array $values): TeamProfile
    {
        return Team::factory()->create()->profile()->create($values + ['visibility' => TeamProfile::PUBLIC]);
    }

    /** Six profiles: a website to tidy, a standard one, four empty; phones read in the business's own country. */
    private function seedProfiles(): void
    {
        $this->profiles = [
            'za_local' => $this->profile(['website' => 'northwind.co.za', 'contact_phone' => '082 555 0101']),
            'uk_with_za_number' => $this->profile(['website' => 'https://northwind.co.za', 'contact_phone' => '+27 82 555 0101', 'registration_country' => 'United Kingdom']),
            'uk_local' => $this->profile(['contact_phone' => '020 7946 0958', 'registration_country' => 'United Kingdom']),
            'za_with_uk_local' => $this->profile(['contact_phone' => '020 7946 0958', 'website' => '   ']),
            'uk_international' => $this->profile(['contact_phone' => '+44 20 7946 0958', 'registration_country' => 'United Kingdom']),
            'za_international' => $this->profile(['contact_phone' => '+27 82 555 0101']),
        ];
    }

    private function snapshot(): string
    {
        return DB::table('team_profiles')->orderBy('id')->get()->toJson().DB::table('teams')->orderBy('id')->get()->toJson();
    }

    /** @return array{0: int, 1: string} */
    private function runReport(array $options = []): array
    {
        $code = Artisan::call('capture:stored-report', $options);

        return [$code, Artisan::output()];
    }

    /** @return list<list<string>> the table's cell rows, header first */
    private function tableRows(string $output): array
    {
        $rows = [];
        foreach (explode("\n", $output) as $line) {
            if (str_starts_with($line, '| ')) {
                $rows[] = array_map('trim', explode('|', trim($line, '|')));
            }
        }

        return $rows;
    }

    public function test_the_table_has_its_headers_one_row_per_field_in_order_and_the_identity_note(): void
    {
        [$code, $output] = $this->runReport();

        $this->assertSame(0, $code);
        $rows = $this->tableRows($output);
        $this->assertSame(['Field', 'Checked', 'Standard', 'Would tidy', 'Ask the person', 'Empty'], $rows[0]);

        $expected = array_map(fn ($f) => $f === 'verified_identities.registration_country' ? $f.' (identity match: decide separately)' : $f, self::FIELDS);
        $this->assertSame($expected, array_column(array_slice($rows, 1), 0));

        foreach (array_slice($rows, 1) as $row) {
            $this->assertSame(['0', '0', '0', '0', '0'], array_slice($row, 1), 'an empty database counts nothing');
        }
        $this->assertSame(1, substr_count($output, '(identity match: decide separately)'));
        $this->assertStringEndsWith("Nothing was changed.\n", $output);
    }

    public function test_counts_for_the_website_and_a_phone_read_in_each_records_own_country(): void
    {
        $this->seedProfiles();
        [$code, $output] = $this->runReport();

        $this->assertSame(0, $code);
        $byField = collect(array_slice($this->tableRows($output), 1))->keyBy(0)->map(fn ($r) => array_slice($r, 1))->all();

        // checked, standard, tidy, ask, empty
        $this->assertSame(['6', '1', '1', '0', '4'], $byField['team_profiles.website'], 'a blank or whitespace value is empty; a bare domain would be tidied');
        $this->assertSame(['6', '3', '2', '1', '0'], $byField['team_profiles.contact_phone']);
        $this->assertSame(['6', '3', '0', '0', '3'], $byField['team_profiles.registration_country']);
        $this->assertSame(['6', '0', '0', '0', '6'], $byField['team_profiles.links.instagram'], 'a missing link is empty');
        $this->assertSame(['0', '0', '0', '0', '0'], $byField['bookings.customer_phone']);
        $this->assertStringNotContainsString('northwind', $output);
        $this->assertStringNotContainsString('7946', $output);
        $this->assertStringNotContainsString('tidy [', $output, 'ids appear only with --ids');
    }

    public function test_ids_lines_list_only_fields_with_ids_in_their_exact_format(): void
    {
        $this->seedProfiles();
        [$code, $output] = $this->runReport(['--ids' => true]);

        $this->assertSame(0, $code);
        $p = $this->profiles;
        $lines = array_values(array_filter(explode("\n", $output), fn ($l) => preg_match('/^[a-z_.]+: tidy \[/', $l) === 1));

        $this->assertSame([
            'team_profiles.website: tidy ['.$p['za_local']->id.'] ask []',
            'team_profiles.contact_phone: tidy ['.$p['za_local']->id.', '.$p['uk_local']->id.'] ask ['.$p['za_with_uk_local']->id.']',
        ], $lines);

        $tail = array_values(array_filter(explode("\n", $output), fn ($l) => $l !== ''));
        $this->assertSame('Nothing was changed.', end($tail));
        $this->assertSame($lines[1], $tail[count($tail) - 2], 'the ids lines come after the table and before the closing line');
    }

    public function test_json_without_ids_has_no_id_keys_and_no_closing_line(): void
    {
        $this->seedProfiles();
        [$code, $output] = $this->runReport(['--json' => true]);

        $this->assertSame(0, $code);
        $this->assertStringNotContainsString('Nothing was changed.', $output);
        $rows = json_decode($output, true);

        $this->assertSame(self::FIELDS, array_column($rows, 'field'));
        $this->assertSame(['field' => 'team_profiles.contact_phone', 'checked' => 6, 'standard' => 3, 'tidy' => 2, 'ask' => 1, 'empty' => 0, 'identity' => false], $rows[1]);
        foreach ($rows as $row) {
            $this->assertSame(['field', 'checked', 'standard', 'tidy', 'ask', 'empty', 'identity'], array_keys($row));
        }
        $this->assertTrue($rows[21]['identity']);
        $this->assertSame(1, collect($rows)->where('identity', true)->count());
        $this->assertStringContainsString("\n    {\n        \"field\"", $output, 'pretty printed');
    }

    public function test_json_with_ids_carries_the_id_lists_for_every_field(): void
    {
        $this->seedProfiles();
        [$code, $output] = $this->runReport(['--json' => true, '--ids' => true]);

        $this->assertSame(0, $code);
        $p = $this->profiles;
        $rows = collect(json_decode($output, true))->keyBy('field');

        $this->assertSame(['field', 'checked', 'standard', 'tidy', 'ask', 'empty', 'tidy_ids', 'ask_ids', 'identity'], array_keys($rows['team_profiles.website']));
        $this->assertSame([$p['za_local']->id], $rows['team_profiles.website']['tidy_ids']);
        $this->assertSame([], $rows['team_profiles.website']['ask_ids']);
        $this->assertSame([$p['za_local']->id, $p['uk_local']->id], $rows['team_profiles.contact_phone']['tidy_ids']);
        $this->assertSame([$p['za_with_uk_local']->id], $rows['team_profiles.contact_phone']['ask_ids']);
        $this->assertSame([], $rows['verified_identities.registration_country']['tidy_ids']);
        $this->assertCount(22, $rows);
    }

    public function test_no_stored_row_changes_whatever_the_options(): void
    {
        $this->seedProfiles();
        $before = $this->snapshot();

        foreach ([[], ['--ids' => true], ['--json' => true], ['--json' => true, '--ids' => true]] as $options) {
            [$code] = $this->runReport($options);
            $this->assertSame(0, $code);
        }

        $this->assertSame($before, $this->snapshot());
        $this->assertSame('northwind.co.za', $this->profiles['za_local']->fresh()->website);
        $this->assertSame('020 7946 0958', $this->profiles['uk_local']->fresh()->contact_phone);
    }
}
