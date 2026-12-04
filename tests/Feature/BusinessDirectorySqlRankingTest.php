<?php

namespace Tests\Feature;

use App\Models\BusinessService;
use App\Models\BusinessVerification;
use App\Models\Team;
use App\Models\User;
use App\Services\Directory\BusinessDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** R73-P1: the directory scores, sorts and pages in the database. The order is the one the words describe, and the cost does not grow with the matches. */
class BusinessDirectorySqlRankingTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, mixed> $profile */
    private function business(string $name, array $profile = []): Team
    {
        $owner = User::factory()->withPersonalTeam()->create();
        $team = Team::forceCreate(['user_id' => $owner->id, 'name' => $name, 'personal_team' => false]);
        $team->profileOrNew()->forceFill($profile + ['visibility' => 'public', 'description' => 'A local business.'])->save();

        return $team;
    }

    /** @return list<string> */
    private function names(string $q, array $extra = []): array
    {
        return collect(app(BusinessDirectory::class)->search(['q' => $q] + $extra, null)['results']->items())->pluck('name')->all();
    }

    public function test_the_first_place_a_word_is_found_decides_its_weight_so_a_name_beats_a_service_beats_a_description(): void
    {
        $this->business('Plain Holdings', ['description' => 'We sell fencing to farms.']);
        $withService = $this->business('Veld Supplies');
        $withService->services()->create(['name' => 'Fencing', 'kind' => 'service']);
        $this->business('Fencing Masters');

        $this->assertSame(['Fencing Masters', 'Veld Supplies', 'Plain Holdings'], $this->names('fencing'));
    }

    public function test_more_matching_words_rank_higher_and_a_verified_business_wins_a_tie(): void
    {
        $one = $this->business('Alpha Welding', ['description' => 'Steel work.']);
        $both = $this->business('Beta Works', ['description' => 'Steel work and welding.']);
        $verified = $this->business('Gamma Works', ['description' => 'Steel work and welding.']);
        BusinessVerification::forceCreate([
            'team_id' => $verified->id, 'status' => BusinessVerification::VERIFIED, 'category' => 'registered_company', 'registered_name' => $verified->name,
            'registration_country' => 'South Africa', 'applicant_role' => 'Owner', 'declared_at' => now(), 'verified_at' => now(), 'expires_at' => now()->addYear(),
        ]);

        $order = $this->names('welding steel');

        $this->assertSame('Alpha Welding', $order[0], 'a name hit on one word (6) beats two description hits (2)');
        $this->assertSame(['Gamma Works', 'Beta Works'], array_slice($order, 1), 'equal scores: the verified business first');
    }

    public function test_sorting_by_name_and_newest_still_work_with_words(): void
    {
        $this->business('Zulu Plumbing', ['description' => 'Pipes and plumbing.']);
        $this->business('Alpha Plumbing', ['description' => 'Pipes and plumbing.']);

        $this->assertSame(['Alpha Plumbing', 'Zulu Plumbing'], $this->names('plumbing', ['sort' => 'name']));
        $this->assertSame(['Alpha Plumbing', 'Zulu Plumbing'], $this->names('plumbing', ['sort' => 'newest']));
    }

    public function test_paging_is_in_the_database_and_the_number_of_queries_does_not_grow_with_the_matches(): void
    {
        foreach (range(1, 60) as $i) {
            $team = $this->business('Baker '.$i, ['description' => 'Bread and cakes.']);
            BusinessService::forceCreate(['team_id' => $team->id, 'name' => 'Bread', 'kind' => 'product', 'sort' => 1]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $result = app(BusinessDirectory::class)->search(['q' => 'bread', 'page' => 2], null);
        $queries = count(DB::getQueryLog());

        $this->assertSame(60, $result['results']->total());
        $this->assertCount(24, $result['results']->items());
        $this->assertLessThanOrEqual(12, $queries, 'one count, one page, and a handful of eager loads, however many match');
    }

    public function test_each_result_on_the_page_still_says_why_it_matched(): void
    {
        $this->business('Bakery One', ['description' => 'Fresh bread daily.']);

        $search = app(BusinessDirectory::class)->search(['q' => 'bread'], null);
        $id = $search['results']->items()[0]->id;

        $this->assertSame(['description'], $search['reasons'][$id]);
    }
}
