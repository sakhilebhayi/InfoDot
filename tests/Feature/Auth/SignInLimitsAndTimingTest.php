<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Two Fortify advisories (GHSA-j2hx-42rj-gx4f and GHSA-72pr-vgpx-x986). The live database matches an email address while ignoring some
 * characters, so each way of writing one account's address must share that account's allowance. And a failed sign-in must take the same
 * time whether or not the address has an account. SQLite does not ignore characters, so the user lookup is made to here; the same limits
 * are checked on a real MySQL by tools/mysql-sign-in-limit-test.php.
 */
class SignInLimitsAndTimingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Auth::provider('ignoring', fn ($app, array $config) => new class($app['hash'], $config['model']) extends EloquentUserProvider
        {
            public function retrieveByCredentials(array $credentials)
            {
                return parent::retrieveByCredentials(array_map(fn ($value) => is_string($value) ? str_replace("\u{200B}", '', $value) : $value, $credentials));
            }
        });
        config(['auth.providers.users.driver' => 'ignoring']);
        Auth::forgetGuards();
        Sleep::fake();
    }

    /** @return array<string, array{callable(int): string}> */
    public static function spellings(): array
    {
        return [
            'the same address' => [fn (int $n): string => 'thandi@example.org'],
            'characters the database ignores' => [fn (int $n): string => 'tha'.str_repeat("\u{200B}", $n).'ndi@example.org'],
            'capitals' => [fn (int $n): string => substr_replace('thandi@example.org', strtoupper('thandi@example.org'[$n % 6]), $n % 6, 1)],
        ];
    }

    #[DataProvider('spellings')]
    public function test_five_wrong_passwords_use_up_the_allowance_however_the_address_is_written(callable $spelling): void
    {
        User::factory()->create(['email' => 'thandi@example.org']);

        foreach (range(1, 5) as $n) {
            $this->postJson('/login', ['email' => $spelling($n), 'password' => 'wrong'])->assertStatus(422);
        }

        $this->postJson('/login', ['email' => $spelling(6), 'password' => 'wrong'])->assertStatus(429);
        $this->postJson('/login', ['email' => 'thandi@example.org', 'password' => 'password'])->assertStatus(429);
        $this->assertGuest();
    }

    public function test_the_account_allowance_is_shared_by_many_machines_however_the_address_is_written(): void
    {
        User::factory()->create(['email' => 'thandi@example.org']);

        foreach (range(1, 20) as $n) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.$n])
                ->postJson('/login', ['email' => 'tha'.str_repeat("\u{200B}", $n).'ndi@example.org', 'password' => 'wrong'])->assertStatus(422);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
            ->postJson('/login', ['email' => 'thandi@example.org', 'password' => 'wrong'])->assertStatus(429);
    }

    public function test_an_address_without_an_account_is_limited_the_same_way(): void
    {
        // Otherwise the limit itself would say which addresses have an account.
        foreach (range(1, 5) as $n) {
            $this->postJson('/login', ['email' => 'no'.str_repeat("\u{200B}", $n).'body@example.org', 'password' => 'wrong'])->assertStatus(422);
        }

        $this->postJson('/login', ['email' => 'nobody@example.org', 'password' => 'wrong'])->assertStatus(429);
    }

    public function test_one_person_running_out_does_not_stop_another(): void
    {
        User::factory()->create(['email' => 'thandi@example.org']);
        User::factory()->create(['email' => 'sipho@example.org']);

        foreach (range(1, 6) as $n) {
            $this->postJson('/login', ['email' => 'thandi@example.org', 'password' => 'wrong']);
        }

        $this->postJson('/login', ['email' => 'sipho@example.org', 'password' => 'password'])->assertOk();
    }

    public function test_an_email_that_is_not_text_is_refused_without_an_error(): void
    {
        $this->postJson('/login', ['email' => ['a@example.org'], 'password' => 'wrong'])->assertStatus(422);
        $this->postJson('/login', ['password' => 'wrong'])->assertStatus(422);
        $this->postJson('/login', ['email' => "bad\xB1@example.org", 'password' => 'wrong']);
        $this->assertGuest();
    }

    #[DataProvider('mailForms')]
    public function test_the_password_reset_forms_count_every_spelling_as_one_account(string $form, array $extra): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'thandi@example.org']);

        foreach (range(1, 5) as $n) {
            $status = $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.'.$n])
                ->postJson('/'.$form, ['email' => 'tha'.str_repeat("\u{200B}", $n).'ndi@example.org'] + $extra)->status();
            $this->assertNotSame(429, $status);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.99'])->postJson('/'.$form, ['email' => 'thandi@example.org'] + $extra)->assertStatus(429);
    }

    /** @return array<string, array{string, array<string, string>}> */
    public static function mailForms(): array
    {
        return [
            'forgot password' => ['forgot-password', []],
            'reset password' => ['reset-password', ['token' => 'x', 'password' => 'A-long-pass-9!', 'password_confirmation' => 'A-long-pass-9!']],
        ];
    }

    public function test_a_failed_sign_in_takes_the_same_least_time_with_or_without_an_account(): void
    {
        User::factory()->create(['email' => 'thandi@example.org']);

        foreach (['thandi@example.org', 'nobody@example.org'] as $email) {
            Sleep::fake();
            $this->post('/login', ['email' => $email, 'password' => 'wrong'])->assertSessionHasErrors('email');
            // The least time is well above what one password check takes on the server. The framework's check and Fortify's step each keep it;
            // the faked clock counts both, a real one runs them together.
            Sleep::assertSlept(fn ($duration): bool => $duration->totalMicroseconds > 400_000, 2);
        }
    }

    public function test_a_right_password_is_not_made_to_wait(): void
    {
        User::factory()->create(['email' => 'thandi@example.org']);

        $this->post('/login', ['email' => 'thandi@example.org', 'password' => 'password'])->assertRedirect();

        $this->assertAuthenticated();
        Sleep::assertNeverSlept();
    }

    public function test_a_password_check_stays_well_inside_the_least_time(): void
    {
        // Raising the cost of a password hash without raising the least time would bring the difference back.
        $this->assertLessThanOrEqual(12, (int) (require config_path('hashing.php'))['bcrypt']['rounds'] ?: 12);
        $this->assertGreaterThanOrEqual(500_000, config('auth.timebox_duration'));
        $this->assertTrue(Hash::check('x', Hash::make('x')));
    }
}
