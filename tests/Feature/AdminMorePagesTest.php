<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Admin pages with no other link are listed on the platform admin catalogue, for the official account only (owner 2026-12-26).
 */
class AdminMorePagesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $email, bool $moderator = false): User
    {
        $user = User::factory()->create(['email' => $email]);
        $user->forceFill(['is_platform_admin' => true, 'is_moderator' => $moderator, 'two_factor_secret' => encrypt('test-secret'), 'two_factor_confirmed_at' => now()])->save();

        return $user;
    }

    public function test_the_official_account_sees_every_unlinked_admin_page(): void
    {
        $html = (string) $this->actingAs($this->admin((string) config('knowledge.official.email')))
            ->get(route('admin.platforms'))->assertOk()->getContent();

        $this->assertStringContainsString('More admin pages', $html);
        $this->assertStringContainsString('href="'.route('admin.homepage').'"', $html);
        foreach (['Gig reviews', 'Business models review', 'Score appeals', 'Seminar payments'] as $page) {
            $this->assertStringContainsString($page, $html);
        }
        // Without the moderator role and two-factor the moderation pages are named, not linked.
        $this->assertStringNotContainsString('href="'.route('moderation.gigs').'"', $html);
        $this->assertStringContainsString('two-factor sign-in', $html);
    }

    public function test_a_moderating_official_account_gets_links_to_the_moderation_pages(): void
    {
        $html = (string) $this->actingAs($this->admin((string) config('knowledge.official.email'), moderator: true))
            ->get(route('admin.platforms'))->assertOk()->getContent();

        foreach (['moderation.gigs', 'earn.models.review', 'moderation.reputation', 'moderation.seminar-payments'] as $name) {
            $this->assertStringContainsString('href="'.route($name).'"', $html);
        }
        $this->assertStringNotContainsString('two-factor sign-in', $html);
    }

    public function test_another_platform_admin_does_not_see_the_list(): void
    {
        $this->actingAs($this->admin('someone@example.com'))->get(route('admin.platforms'))
            ->assertOk()->assertDontSee('More admin pages')->assertDontSee(route('admin.homepage'));
    }

    public function test_every_listed_page_has_no_other_link_in_the_views(): void
    {
        // If one of these gains a link elsewhere it can leave the list; if a new admin page has no link, it belongs here.
        foreach (['admin.homepage', 'moderation.gigs', 'earn.models.review', 'moderation.reputation', 'moderation.seminar-payments'] as $name) {
            $this->assertStringContainsString("route('".$name."')", (string) file_get_contents(resource_path('views/admin/platforms/_more-pages.blade.php')));
        }
    }
}
