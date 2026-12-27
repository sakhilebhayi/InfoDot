<?php

namespace Tests\Feature;

use App\Models\Associates;
use App\Models\File;
use App\Models\Like;
use App\Models\Obj;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Owner request: remove the unused code the Phase 4 and 5 reviews reported. Each piece here had no caller in the
 * application and was either broken or meant nothing for its model, so it was removed rather than kept.
 */
class UnusedCodeRemovedTest extends TestCase
{
    public function test_the_unused_model_methods_are_gone(): void
    {
        // belongsToMany on a link table that does not exist: calling it threw.
        $this->assertFalse(method_exists(Associates::class, 'user'));
        // Never called; labelled petabytes "pd".
        $this->assertFalse(method_exists(File::class, 'sizeForHumans'));
        // Likes are not threaded: these were copied from comments.
        $this->assertFalse(method_exists(Like::class, 'scopeParent'));
        $this->assertFalse(method_exists(Like::class, 'children'));
        // The trait's only scope was never called and threw when nobody was signed in.
        $this->assertFalse(trait_exists('App\Models\Traits\RelatesToTeams'));
        $this->assertNotContains('App\Models\Traits\RelatesToTeams', class_uses(Obj::class));
    }

    public function test_the_unused_class_command_and_views_are_gone(): void
    {
        $this->assertFalse(class_exists('App\Support\Broadcasting\WebsocketStrategy'));
        $this->assertArrayNotHasKey('inspire', Artisan::all());

        $this->assertFileDoesNotExist(resource_path('views/vendor/jetstream/components/welcome.blade.php'));
    }

    /**
     * TrustHosts was written but never switched on. Host-header poisoning is handled by CanonicalUrl instead (pinned in
     * SecurityFixesTest): on the live site a foreign Host gets every link fixed to APP_URL, without refusing the request.
     */
    public function test_trust_hosts_is_gone_because_canonical_url_covers_the_host_header(): void
    {
        $this->assertFalse(class_exists('App\Http\Middleware\TrustHosts'));
        $this->assertStringNotContainsString('TrustHosts', (string) file_get_contents(app_path('Http/Kernel.php')));
    }

    /**
     * Owner asked for a decision, 2026-12-12: Laravel Cashier (Stripe) is removed. InfoDot takes no Stripe payments (payments are
     * Dot.Finance's, and the commercial plan uses Paystack). Only Cashier 16 was ever installed, which never runs its migrations
     * itself and was never published here, so no Cashier table or Stripe column was created.
     */
    public function test_laravel_cashier_is_gone(): void
    {
        $composer = json_decode((string) file_get_contents(base_path('composer.json')), true);

        $this->assertArrayNotHasKey('laravel/cashier', $composer['require']);
        $this->assertNotContains('Laravel\\Cashier\\Billable', class_uses(User::class));
        $this->assertStringNotContainsString('Cashier', (string) file_get_contents(app_path('Providers/AppServiceProvider.php')));
    }
}
