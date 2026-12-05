<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Tests\TestCase;

class AuthAuditTrailTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_failed_sign_in_is_recorded_without_the_email_or_password(): void
    {
        $captured = [];
        Log::shouldReceive('channel')->with('auth_audit')->andReturnSelf();
        Log::shouldReceive('info')->andReturnUsing(function ($event, $context = []) use (&$captured) {
            $captured[] = [$event, $context];
        });

        event(new Failed('web', null, ['email' => 'Someone@Example.com', 'password' => 'hunter2']));

        $this->assertSame('login.failed', $captured[0][0]);
        $json = json_encode($captured[0][1]);
        $this->assertStringNotContainsString('hunter2', $json);
        $this->assertStringNotContainsString('example.com', strtolower($json));
        $this->assertSame(12, strlen($captured[0][1]['email_hash']));
    }

    public function test_sign_in_and_two_factor_failure_record_the_account(): void
    {
        $user = User::factory()->create();
        $captured = [];
        Log::shouldReceive('channel')->with('auth_audit')->andReturnSelf();
        Log::shouldReceive('info')->andReturnUsing(function ($event, $context = []) use (&$captured) {
            $captured[$event] = $context;
        });

        event(new Login('web', $user, false));
        event(new TwoFactorAuthenticationFailed($user));

        $this->assertSame($user->id, $captured['login.success']['user']);
        $this->assertSame($user->id, $captured['two_factor.failed']['user']);
    }

    public function test_a_logging_failure_never_breaks_sign_in(): void
    {
        $this->expectNotToPerformAssertions();
        $user = User::factory()->create();
        Log::shouldReceive('channel')->with('auth_audit')->andThrow(new \RuntimeException('disk full'));

        event(new Login('web', $user, false));
    }
}
