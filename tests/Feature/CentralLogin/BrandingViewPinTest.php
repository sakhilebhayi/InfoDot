<?php

namespace Tests\Feature\CentralLogin;

use App\Models\DotPlatform;
use App\Models\PlatformBranding;
use App\Support\Branding\PlatformBrandingView;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Refactoring Phase 4f: pins every fallback PlatformBrandingView::build walks, field by field, so the name and colour
 * choices can move into their own small methods without a sign-in page changing.
 */
class BrandingViewPinTest extends TestCase
{
    use RefreshDatabase;

    private function platform(string $name = ''): DotPlatform
    {
        return new DotPlatform(['slug' => 'zeta', 'name' => $name]);
    }

    public function test_with_nothing_recorded_anywhere_every_field_is_its_default(): void
    {
        config(['ecosystem.platforms.zeta' => null, 'platform_branding.zeta' => null]);

        $this->assertSame([
            'slug' => 'zeta', 'name' => 'Zeta', 'headlineLogin' => 'Welcome back to Zeta', 'headlineRegister' => 'Get started with Zeta',
            'description' => null, 'promo' => null, 'ctaLogin' => 'Sign in', 'ctaRegister' => 'Create account',
            'primary' => '#2f8fd6', 'secondary' => '#2f8fd6', 'accent' => '#2f8fd6', 'onPrimary' => '#111111', 'mode' => 'light',
            'logoUrl' => null, 'heroUrl' => null, 'heroAlt' => null, 'backgroundUrl' => null, 'version' => 0, 'logoDarkUrl' => null, 'heroSet' => [],
        ], PlatformBrandingView::preview($this->platform(' '), new PlatformBranding)->toArray());
    }

    public function test_the_name_walks_row_then_registry_then_platform_then_slug_and_skips_blank_or_tag_only_words(): void
    {
        config(['platform_branding.zeta' => null]);

        config(['ecosystem.platforms.zeta' => ['name' => 'Zeta Registry']]);
        $this->assertSame('Zeta Registry', PlatformBrandingView::preview($this->platform('Zeta Platform'), new PlatformBranding(['display_name' => ' <b></b> ']))->name);

        config(['ecosystem.platforms.zeta' => ['name' => '   ']]);
        $this->assertSame('Zeta Platform', PlatformBrandingView::preview($this->platform('Zeta Platform'), new PlatformBranding)->name);

        $this->assertSame('Zeta Row', PlatformBrandingView::preview($this->platform('Zeta Platform'), new PlatformBranding(['display_name' => '<i>Zeta Row</i>']))->name);
    }

    public function test_colours_walk_row_then_identity_then_registry_and_accent_and_secondary_follow_the_primary(): void
    {
        config(['ecosystem.platforms.zeta' => ['accent' => '#00FF00'], 'platform_branding.zeta' => null]);
        $view = PlatformBrandingView::preview($this->platform(), new PlatformBranding);
        $this->assertSame(['#00ff00', '#00ff00', '#00ff00', '#111111'], [$view->primary, $view->secondary, $view->accent, $view->onPrimary]);

        config(['platform_branding.zeta' => ['primary' => '#ABCDEF', 'accent' => 'red', 'secondary' => '#123456', 'mode' => 'dark']]);
        $view = PlatformBrandingView::preview($this->platform(), new PlatformBranding);
        $this->assertSame(['#abcdef', '#123456', '#abcdef', 'dark'], [$view->primary, $view->secondary, $view->accent, $view->mode]);

        $view = PlatformBrandingView::preview($this->platform(), new PlatformBranding(['primary_color' => '#000000', 'accent_color' => '#FFFFFF', 'secondary_color' => 'nope', 'mode' => 'neon']));
        $this->assertSame(['#000000', '#123456', '#ffffff', 'dark', '#ffffff'], [$view->primary, $view->secondary, $view->accent, $view->mode, $view->onPrimary]);

        $this->assertSame('light', PlatformBrandingView::preview($this->platform(), new PlatformBranding(['mode' => 'light']))->mode);
    }

    public function test_row_words_override_the_defaults_and_the_version_is_the_rows(): void
    {
        config(['ecosystem.platforms.zeta' => null, 'platform_branding.zeta' => null]);

        $view = PlatformBrandingView::preview($this->platform(), new PlatformBranding([
            'headline_login' => 'In', 'headline_register' => 'Join', 'description' => 'About', 'promo_text' => 'Promo',
            'cta_login' => 'Go', 'cta_register' => 'Start', 'hero_alt' => 'Screens', 'version' => 7,
        ]));

        $this->assertSame(['In', 'Join', 'About', 'Promo', 'Go', 'Start', 'Screens', 7], [$view->headlineLogin, $view->headlineRegister, $view->description, $view->promo, $view->ctaLogin, $view->ctaRegister, $view->heroAlt, $view->version]);
    }
}
