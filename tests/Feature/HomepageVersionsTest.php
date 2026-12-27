<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\HomepageVersions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Owner, 2026-12-26: every homepage InfoDot has had stays live, and only the official account (info@infodot.co.za) chooses which one
 * visitors see. The story page is shown until that account picks another.
 */
class HomepageVersionsTest extends TestCase
{
    use RefreshDatabase;

    private function official(): User
    {
        return User::factory()->create(['email' => config('knowledge.official.email'), 'email_verified_at' => now()]);
    }

    public function test_the_owner_chose_the_story_page(): void
    {
        $this->assertSame('story', DB::table('site_settings')->where('key', 'homepage')->value('value'));
        $this->get('/')->assertOk()->assertSee('A better, more connected way to build your business.')->assertDontSee('Your business gets an office.');
    }

    public function test_every_version_renders_for_guests_and_members_without_price_talk(): void
    {
        $member = User::factory()->create(['email_verified_at' => now()]);

        foreach (HomepageVersions::keys() as $key) {
            HomepageVersions::choose($key, null);
            Auth::forgetGuards();
            $guest = (string) $this->get('/')->assertOk()->getContent();
            $signedIn = (string) $this->actingAs($member)->get('/')->assertOk()->getContent();

            foreach (['guest' => $guest, 'member' => $signedIn] as $who => $html) {
                $text = strip_tags(preg_replace('#<(script|style)\b.*?</\1>#s', '', $html));
                $this->assertDoesNotMatchRegularExpression('/\bfree\b/i', $text, "$key ($who) mentions free");
                // The shared arrow component carries its mask address as the one style attribute the layout allows.
                $this->assertDoesNotMatchRegularExpression('/ style="(?!--ix-arrow-url)/', $html, "$key ($who) has an inline style");
            }
        }
    }

    public function test_an_unknown_stored_choice_falls_back_to_the_office(): void
    {
        DB::table('site_settings')->where('key', 'homepage')->update(['value' => 'gone']);
        cache()->flush();

        $this->get('/')->assertOk()->assertSee('Your business gets an office.');
    }

    public function test_the_official_account_switches_the_homepage(): void
    {
        $official = $this->official();

        $this->actingAs($official)->get(route('admin.homepage'))->assertOk()->assertSee('The story page')->assertSee('The digital office')->assertSee('Showing now');
        $this->actingAs($official)->post(route('admin.homepage.update'), ['version' => 'office'])->assertRedirect(route('admin.homepage'));

        $this->assertSame('office', DB::table('site_settings')->where('key', 'homepage')->value('value'));
        $this->assertSame($official->id, (int) DB::table('site_settings')->where('key', 'homepage')->value('updated_by'));
        Auth::forgetGuards();
        $this->get('/')->assertOk()->assertSee('Your business gets an office.');
    }

    public function test_the_official_account_can_look_at_a_version_before_showing_it(): void
    {
        $official = $this->official();
        $this->actingAs($official)->get(route('admin.homepage.preview', 'office'))->assertOk()->assertSee('class="hq__q"', false)->assertDontSee('A better, more connected way to build your business.');
        $this->actingAs($official)->get(route('admin.homepage.preview', 'nothing'))->assertNotFound();
        $this->assertSame('story', HomepageVersions::current());
    }

    public function test_an_unknown_version_is_refused(): void
    {
        $this->actingAs($this->official())->post(route('admin.homepage.update'), ['version' => 'nothing'])->assertSessionHasErrors('version');
        $this->assertSame('story', HomepageVersions::current());
    }

    public function test_nobody_else_may_see_or_change_it(): void
    {
        $member = User::factory()->create(['email_verified_at' => now()]);
        $admin = User::factory()->create(['email_verified_at' => now(), 'is_platform_admin' => true]);

        foreach ([$member, $admin] as $user) {
            $this->actingAs($user)->get(route('admin.homepage'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.homepage.preview', 'office'))->assertForbidden();
            $this->actingAs($user)->post(route('admin.homepage.update'), ['version' => 'office'])->assertForbidden();
        }
        Auth::forgetGuards();
        $this->get(route('admin.homepage'))->assertRedirect(route('login'));
        $this->post(route('admin.homepage.update'), ['version' => 'office'])->assertRedirect(route('login'));

        $this->assertSame('story', HomepageVersions::current());
    }

    public function test_every_photograph_a_version_names_is_in_the_build(): void
    {
        // Tests do not build assets, so a picture missing from resources/img would only fail on the live page.
        foreach (glob(resource_path('views/home/*/*.blade.php')) as $view) {
            preg_match_all('#resources/img/[A-Za-z0-9_/.-]+\\.(?:jpg|png|webp)#', (string) file_get_contents($view), $found);
            foreach ($found[0] as $image) {
                $this->assertFileExists(base_path($image), basename(dirname($view)).' names '.$image);
            }
        }
    }

    public function test_the_switch_page_lists_every_version(): void
    {
        $html = (string) $this->actingAs($this->official())->get(route('admin.homepage'))->assertOk()->getContent();

        foreach (HomepageVersions::VERSIONS as $key => $version) {
            $this->assertStringContainsString('value="'.$key.'"', $html);
            $this->assertStringContainsString(e($version['name']), $html);
            $this->assertFileExists(resource_path('img/pages/home-'.$key.'-960.jpg'), 'the switch page shows a picture of '.$key);
            $this->assertStringContainsString('alt="The first screen of '.e(Str::lower($version['name'])).'"', $html);
        }
        $this->assertStringContainsString('ix-band__code">CTRL', $html, 'the switch page sits in the admin area, with its margins');
        $this->assertSame(7, count(HomepageVersions::VERSIONS));
    }
}
