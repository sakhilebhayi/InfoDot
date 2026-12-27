<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\TeamProfile;
use App\Models\User;
use App\Support\NetworkShowcase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\ShowsTheOfficeHomepage;
use Tests\TestCase;

/**
 * Owner, 2026-12-12: "How InfoDot works", point 4 shows Pure Systems Group and Inkonia first, then the businesses whose profiles are closest
 * to complete. A business is only ever shown to someone its own profile setting lets see it.
 */
class NetworkShowcaseTest extends TestCase
{
    use RefreshDatabase;
    use ShowsTheOfficeHomepage;

    private function business(string $name, string $visibility, bool $complete, ?string $uuid = null): Team
    {
        $team = Team::factory()->create(['name' => $name, 'personal_team' => false, 'uuid' => $uuid ?? (string) Str::uuid()]);
        $team->profile()->create(array_merge(['visibility' => $visibility, 'description' => $name.' does good work.', 'location' => 'Pretoria'], $complete ? [
            'trading_name' => $name, 'regions' => 'Gauteng', 'products_services' => 'Repairs', 'industries_served' => 'Retail', 'category' => 'Services',
            'business_type' => 'sole_proprietor', 'size' => '2-10', 'website' => 'https://example.test',
        ] : []));

        return $team;
    }

    public function test_the_named_businesses_come_first_then_the_most_complete_and_a_thin_profile_is_left_out(): void
    {
        [$pure, $ink] = config('homepage.network_featured');
        $complete = $this->business('Thandi Plumbing', TeamProfile::PUBLIC, true);
        $thin = $this->business('Half Done Traders', TeamProfile::PUBLIC, false);
        $inkonia = $this->business('Inkonia Tattooz', TeamProfile::PUBLIC, false, $ink);
        $pureSystems = $this->business('Pure Systems Group', TeamProfile::PUBLIC, false, $pure);

        $shown = NetworkShowcase::for(null)->pluck('name')->all();

        $this->assertSame(['Pure Systems Group', 'Inkonia Tattooz', 'Thandi Plumbing'], $shown);
        $this->assertNotContains($thin->name, $shown);
        $this->assertGreaterThanOrEqual(0.75, NetworkShowcase::completeness($complete->load('profile')));

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('On the Business Network', $html);
        $this->assertMatchesRegularExpression('/Pure Systems Group.*Inkonia Tattooz.*Thandi Plumbing/s', $html);
        $this->assertStringContainsString('href="'.route('business.show', $pureSystems).'"', $html);
        $this->assertStringContainsString('href="'.route('business.show', $inkonia).'"', $html);
    }

    public function test_a_members_only_business_is_shown_to_signed_in_visitors_only(): void
    {
        [$pure] = config('homepage.network_featured');
        $this->business('Pure Systems Group', TeamProfile::MEMBERS, true, $pure);

        $this->assertNotContains('Pure Systems Group', NetworkShowcase::for(null)->pluck('name')->all());
        $this->get('/')->assertOk()->assertDontSee('Pure Systems Group');

        $member = User::factory()->create(['email_verified_at' => now()]);
        $this->assertContains('Pure Systems Group', NetworkShowcase::for($member)->pluck('name')->all());
    }

    public function test_infodots_own_listing_and_private_businesses_are_never_shown(): void
    {
        $official = User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        $team = $this->business('InfoDot', TeamProfile::PUBLIC, true);
        $team->forceFill(['user_id' => $official->id])->save();
        $this->business('Quiet Co', TeamProfile::PRIVATE, true);

        $this->assertSame([], NetworkShowcase::for(null)->pluck('name')->all());
    }

    public function test_at_most_the_configured_number_are_shown(): void
    {
        config(['homepage.network_limit' => 2]);
        foreach (['A One', 'B Two', 'C Three'] as $name) {
            $this->business($name, TeamProfile::PUBLIC, true);
        }

        $this->assertCount(2, NetworkShowcase::for(null));
    }
}
