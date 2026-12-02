<?php

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Dot.Press receives InfoDot's signed membership webhook since its EA-1 (POST /api/ecosystem/membership), and its OIDC
 * sign-in no longer syncs companies, so it must be on the default list or removals never reach it.
 */
class MembershipPlatformsDefaultTest extends TestCase
{
    public function test_press_is_told_about_membership_changes_by_default(): void
    {
        putenv('ECOSYSTEM_MEMBERSHIP_PLATFORMS');
        unset($_ENV['ECOSYSTEM_MEMBERSHIP_PLATFORMS'], $_SERVER['ECOSYSTEM_MEMBERSHIP_PLATFORMS']);

        $platforms = (require base_path('config/ecosystem.php'))['membership_platforms'];

        $this->assertSame(['files', 'docs', 'press'], $platforms);
    }
}
