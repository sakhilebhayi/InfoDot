<?php

namespace Tests;

use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\Passport;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->ensureOauthKeys();
        $this->closeTheEarnParts();

        // R-72 (S-03): tests never ask the real Pwned Passwords service. These few stand in for passwords found in a breach.
        $this->app->instance(UncompromisedVerifier::class, new class implements UncompromisedVerifier
        {
            public function verify($data)
            {
                return ! in_array(strtolower((string) ($data['value'] ?? '')), ['password1234', 'qwertyuiop12', 'iloveyou1234'], true);
            }
        });
    }

    /**
     * R-76: the migrations open the safe Earn parts on the live site (2026-12-02). A test starts with every Earn part closed, as the tests were
     * written, and opens the ones it needs (a test that names the parts it opens does not depend on what production has switched on).
     */
    private function closeTheEarnParts(): void
    {
        if (in_array(RefreshDatabase::class, class_uses_recursive($this), true) && Schema::hasTable('platform_features')) {
            DB::table('platform_features')->where('platform_key', 'infodot')
                ->whereIn('key', ['idea_finder', 'starter_kits', 'first_income_challenge', 'copy_a_business', 'sell_what_you_know'])
                ->update(['state' => 'development']);
        }
    }

    /**
     * R-20: the OIDC provider signs tokens with the Passport keypair. Generated once per checkout
     * into storage/ (gitignored), exactly as the deploy does on the host.
     */
    private function ensureOauthKeys(): void
    {
        if (! is_file(Passport::keyPath('oauth-private.key'))) {
            $this->artisan('passport:keys');
        }
    }
}
