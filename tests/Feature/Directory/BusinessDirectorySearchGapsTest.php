<?php

namespace Tests\Feature\Directory;

use App\Models\BusinessService;
use App\Models\Team;
use App\Models\User;
use App\Services\Directory\BusinessDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Refactoring Phase 3b: the directory search's filters, sorting and paging links, including the region and size filters
 * no earlier test reached, pinned before BusinessDirectory::search() is broken into steps. Called directly, as a visitor.
 */
class BusinessDirectorySearchGapsTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, mixed> $profile */
    private function business(string $name, array $profile = [], ?string $createdAt = null): Team
    {
        $owner = User::factory()->withPersonalTeam()->create();
        $team = Team::forceCreate(['user_id' => $owner->id, 'name' => $name, 'personal_team' => false] + ($createdAt ? ['created_at' => $createdAt] : []));
        $team->profileOrNew()->forceFill(array_merge(['visibility' => 'public', 'description' => 'A business called '.$name.'.'], $profile))->save();

        return $team;
    }

    /**
     * @param  array<string, mixed>  $f
     * @return list<string>
     */
    private function names(array $f): array
    {
        return app(BusinessDirectory::class)->search($f, null)['results']->getCollection()->pluck('name')->all();
    }

    public function test_the_region_filter_keeps_businesses_that_work_in_that_region(): void
    {
        $this->business('Lowveld Drilling', ['regions' => 'Mpumalanga, Limpopo']);
        $this->business('Cape Drilling', ['regions' => 'Western Cape']);

        $this->assertSame(['Lowveld Drilling'], $this->names(['region' => 'Limpopo']));
    }

    public function test_the_size_filter_matches_the_size_band_exactly(): void
    {
        $this->business('Solo Plumbing', ['size' => 'Just me']);
        $this->business('Big Plumbing', ['size' => '51 to 200 people']);

        $this->assertSame(['Solo Plumbing'], $this->names(['size' => 'Just me']));
    }

    public function test_the_location_matches_where_it_is_where_it_works_or_a_place_it_lists(): void
    {
        $this->business('Here Co', ['location' => 'Polokwane, Limpopo']);
        $this->business('Works There Co', ['regions' => 'Polokwane']);
        $this->business('Branch Co')->locations()->create(['label' => 'Branch', 'city' => 'Polokwane', 'province' => 'Limpopo']);
        $this->business('Elsewhere Co', ['location' => 'Durban']);

        $names = $this->names(['location' => 'Polokwane']);
        sort($names);

        $this->assertSame(['Branch Co', 'Here Co', 'Works There Co'], $names);
    }

    public function test_a_location_typed_into_the_question_is_used_and_a_location_field_wins_over_it(): void
    {
        $this->business('North Drilling', ['location' => 'Polokwane', 'description' => 'Borehole drilling.']);
        $this->business('South Drilling', ['location' => 'Durban', 'description' => 'Borehole drilling.']);

        $this->assertSame(['North Drilling'], $this->names(['q' => 'drilling in Polokwane']));
        $this->assertSame(['South Drilling'], $this->names(['q' => 'drilling in Polokwane', 'location' => 'Durban']));
        $this->assertSame('Durban', app(BusinessDirectory::class)->search(['q' => 'drilling in Polokwane', 'location' => 'Durban'], null)['location']);
    }

    public function test_a_percent_sign_is_searched_for_as_itself_not_as_a_wildcard(): void
    {
        $this->business('Plain Co', ['location' => 'Durban']);

        $this->assertSame([], $this->names(['location' => '%']));
    }

    public function test_without_words_the_newest_comes_first_or_names_in_order(): void
    {
        $this->business('Beta Co', [], '2026-01-02 00:00:00');
        $this->business('alpha Co', [], '2026-01-01 00:00:00');
        $this->business('Gamma Co', [], '2026-01-03 00:00:00');

        $this->assertSame(['Gamma Co', 'Beta Co', 'alpha Co'], $this->names([]));
        $this->assertSame(['alpha Co', 'Beta Co', 'Gamma Co'], $this->names(['sort' => 'name']));
    }

    public function test_with_words_results_sort_by_relevance_by_default_or_by_name_or_newest(): void
    {
        $this->business('Zulu Pumps', ['description' => 'We sell pumps.'], '2026-01-01 00:00:00');
        $this->business('Pump House', ['description' => 'Repairs.'], '2026-01-02 00:00:00');

        $this->assertSame(['Pump House', 'Zulu Pumps'], $this->names(['q' => 'pump']), 'A word in the name counts for more than one in the description.');
        $this->assertSame(['Pump House', 'Zulu Pumps'], $this->names(['q' => 'pump', 'sort' => 'name']));
        $this->assertSame(['Pump House', 'Zulu Pumps'], $this->names(['q' => 'pump', 'sort' => 'newest']));
    }

    public function test_with_words_the_reasons_and_the_services_the_words_found_are_given_for_each_result(): void
    {
        $team = $this->business('Clean Co', ['description' => 'Office cleaning.']);
        $hit = BusinessService::forceCreate(['team_id' => $team->id, 'name' => 'Carpet cleaning', 'description' => 'Deep clean.']);
        BusinessService::forceCreate(['team_id' => $team->id, 'name' => 'Window washing', 'description' => 'Glass.']);

        $out = app(BusinessDirectory::class)->search(['q' => 'carpet'], null);

        $this->assertSame([$team->id], array_keys($out['reasons']));
        $this->assertNotSame([], $out['reasons'][$team->id]);
        $this->assertSame([$team->id => [$hit->id]], $out['service_hits']);
        $this->assertSame(['carpet'], $out['words']);
    }

    public function test_without_words_there_are_no_reasons_or_service_hits(): void
    {
        $this->business('Clean Co');

        $out = app(BusinessDirectory::class)->search([], null);

        $this->assertSame([], $out['reasons']);
        $this->assertSame([], $out['service_hits']);
        $this->assertNull($out['location']);
    }

    public function test_the_page_links_keep_the_filters_given_and_drop_the_empty_ones(): void
    {
        foreach (range(1, 25) as $i) {
            $this->business('Firm '.$i, ['location' => 'Durban']);
        }

        $results = app(BusinessDirectory::class)->search(['location' => 'Durban', 'verified' => false, 'all' => true, 'sort' => 'name', 'region' => '', 'page' => 2], null)['results'];

        $this->assertSame(2, $results->currentPage());
        $this->assertSame(25, $results->total());
        $this->assertCount(1, $results->items());
        $this->assertSame(route('businesses.index').'?location=Durban&sort=name&all=1&page=1', $results->url(1));
    }

    public function test_a_page_below_one_is_the_first_page(): void
    {
        $this->business('Only Co');

        $this->assertSame(1, app(BusinessDirectory::class)->search(['page' => -3], null)['results']->currentPage());
    }
}
