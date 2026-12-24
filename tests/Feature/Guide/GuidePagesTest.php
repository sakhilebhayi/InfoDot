<?php

namespace Tests\Feature\Guide;

use App\Models\Team;
use App\Models\User;
use App\Services\Guide\GuidePages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Business Guide G1: the page catalogue tells the truth. Every page it lists exists, every menu path it gives is a real menu label,
 * and for every person it offers exactly the business pages that person can open, checked by opening each page for real.
 */
class GuidePagesTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    /** @var array<string, User> */
    private array $people = [];

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('platform_features')->where('platform_key', 'infodot')->update(['state' => 'available']);

        $owner = User::factory()->create(['email_verified_at' => now()]);
        $this->team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false]);
        $owner->forceFill(['current_team_id' => $this->team->id])->save();
        $this->people['owner'] = $owner;

        foreach (['admin', 'manager', 'member'] as $role) {
            $person = User::factory()->create(['email_verified_at' => now(), 'current_team_id' => $this->team->id]);
            $this->team->users()->attach($person, ['role' => $role]);
            $this->people[$role] = $person;
        }
        $this->people['outsider'] = User::factory()->create(['email_verified_at' => now()]);
    }

    public function test_every_page_exists_and_every_menu_path_is_a_real_menu_label(): void
    {
        $menu = (string) file_get_contents(resource_path('views/navigation-menu.blade.php'));

        foreach (app(GuidePages::class)->all() as $key => $page) {
            $this->assertTrue(Route::has($page['route']), "Guide page {$key}: route {$page['route']} does not exist.");
            foreach ($page['menu'] ?? [] as $label) {
                $this->assertStringContainsString("'label' => '{$label}'", $menu, "Guide page {$key}: menu label '{$label}' is not in the navigation.");
            }
            $this->assertNotSame('', trim($page['purpose']));
        }
    }

    public function test_the_guide_offers_a_business_page_exactly_when_the_person_can_open_it(): void
    {
        $guide = app(GuidePages::class);

        foreach ($this->people as $who => $person) {
            $offered = $guide->for($person, $this->team);
            foreach ($guide->all() as $key => $page) {
                if (! $page['business']) {
                    continue;
                }
                $status = $this->actingAs($person)->get(route($page['route'], $this->team))->getStatusCode();
                $opens = $status === 200;
                $this->assertSame($opens, isset($offered[$key]),
                    "Guide page {$key} for the {$who}: the page answered {$status} but the guide ".(isset($offered[$key]) ? 'offers' : 'hides').' it.');
            }
        }
    }

    public function test_every_page_open_to_anyone_opens_for_a_person_without_a_business(): void
    {
        $person = $this->people['outsider'];
        $offered = app(GuidePages::class)->for($person, null);

        $this->assertArrayNotHasKey('processes', $offered);
        foreach ($offered as $key => $page) {
            $this->actingAs($person)->get($page['url'])->assertOk();
        }
    }

    public function test_a_page_behind_a_switched_off_feature_is_not_offered(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->update(['state' => 'development']);
        $owner = $this->people['owner'];
        $offered = app(GuidePages::class)->for($owner, $this->team);

        foreach (['journey-setup', 'journey-progress', 'goals', 'activity', 'process-insights', 'booking-settings'] as $key) {
            $this->assertArrayNotHasKey($key, $offered, "{$key} is offered with its feature switched off.");
        }
        $this->actingAs($owner)->get(route('business.journey.progress', $this->team))->assertNotFound();
    }
}
