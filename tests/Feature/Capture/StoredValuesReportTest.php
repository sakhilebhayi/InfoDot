<?php

namespace Tests\Feature\Capture;

use App\Models\BusinessLocation;
use App\Models\Team;
use App\Models\TeamProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Data capture Phase 5: the stored-values report reads what is on record with the forms' own reader, counts what is standard, what it
 * would tidy and what only the person can answer, prints no stored value, and changes nothing.
 */
class StoredValuesReportTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array<string, mixed>> */
    private function report(): array
    {
        Artisan::call('capture:stored-report', ['--json' => true, '--ids' => true]);

        return collect(json_decode(Artisan::output(), true))->keyBy('field')->all();
    }

    public function test_it_counts_standard_tidy_and_ask_values_and_changes_nothing(): void
    {
        $standard = Team::factory()->create();
        $standard->profile()->create(['visibility' => TeamProfile::PUBLIC, 'website' => 'https://northwind.co.za', 'registration_country' => 'South Africa', 'links' => ['instagram' => 'https://www.instagram.com/northwind/']]);

        $tidy = Team::factory()->create();
        $tidyProfile = $tidy->profile()->create(['visibility' => TeamProfile::PUBLIC, 'website' => 'northwind.co.za', 'registration_country' => 'ZA', 'links' => ['instagram' => '@northwind']]);

        $ask = Team::factory()->create();
        $askProfile = $ask->profile()->create(['visibility' => TeamProfile::PUBLIC, 'website' => 'not a website at all', 'registration_country' => 'Narnia']);

        (new BusinessLocation)->forceFill(['team_id' => $tidy->id, 'label' => 'Head office', 'city' => 'Durban', 'country' => 'South Africa', 'province' => 'kzn', 'postal_code' => '4001'])->save();

        $before = DB::table('team_profiles')->orderBy('id')->get()->toJson().DB::table('business_locations')->get()->toJson();
        $rows = $this->report();

        $this->assertSame([3, 1, 1, 1, 0], [$rows['team_profiles.website']['checked'], $rows['team_profiles.website']['standard'], $rows['team_profiles.website']['tidy'], $rows['team_profiles.website']['ask'], $rows['team_profiles.website']['empty']]);
        $this->assertSame([$tidyProfile->id], $rows['team_profiles.website']['tidy_ids']);
        $this->assertSame([$askProfile->id], $rows['team_profiles.website']['ask_ids']);
        $this->assertSame([1, 1, 1], [$rows['team_profiles.registration_country']['standard'], $rows['team_profiles.registration_country']['tidy'], $rows['team_profiles.registration_country']['ask']]);
        $this->assertSame([1, 1, 1], [$rows['team_profiles.links.instagram']['standard'], $rows['team_profiles.links.instagram']['tidy'], $rows['team_profiles.links.instagram']['empty']]);
        $this->assertSame(1, $rows['business_locations.province']['tidy'], 'kzn becomes KwaZulu-Natal');
        $this->assertSame(1, $rows['business_locations.postal_code']['standard']);
        $this->assertTrue($rows['verified_identities.registration_country']['identity']);

        $this->assertSame($before, DB::table('team_profiles')->orderBy('id')->get()->toJson().DB::table('business_locations')->get()->toJson(), 'The report changes nothing.');
    }

    public function test_the_table_output_never_prints_a_stored_value(): void
    {
        Team::factory()->create()->profile()->create(['visibility' => TeamProfile::PUBLIC, 'website' => 'secret-shop.example', 'contact_phone' => '082 555 0101']);

        $this->artisan('capture:stored-report', ['--ids' => true])
            ->expectsOutputToContain('Nothing was changed.')
            ->doesntExpectOutputToContain('secret-shop')
            ->doesntExpectOutputToContain('555')
            ->assertSuccessful();
    }
}
