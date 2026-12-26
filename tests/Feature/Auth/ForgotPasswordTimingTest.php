<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * "Forgot password" gives the same answer, and does not wait for the mail server, whether or not an account uses the address.
 * RequestHandled fires when the answer is ready and before it is sent, so whatever has not happened by then cannot slow the answer.
 */
class ForgotPasswordTimingTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_reset_email_is_sent_only_after_the_answer_is_ready(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $sentBeforeTheAnswer = null;
        Event::listen(RequestHandled::class, function () use ($user, &$sentBeforeTheAnswer): void {
            $sentBeforeTheAnswer = Notification::sent($user, ResetPassword::class)->count();
        });

        $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email])->assertRedirect('/forgot-password');

        $this->assertSame(0, $sentBeforeTheAnswer);
        Notification::assertSentToTimes($user, ResetPassword::class, 1);
    }

    public function test_with_the_mail_server_down_a_known_and_an_unknown_address_get_the_same_answer(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 2]);
        Log::spy();
        $user = User::factory()->create();

        foreach ([$user->email, 'nobody@example.com'] as $email) {
            $this->from('/forgot-password')->post('/forgot-password', ['email' => $email])
                ->assertRedirect('/forgot-password')->assertSessionHasNoErrors()->assertSessionHas('status', trans('passwords.sent'));
            $this->postJson('/forgot-password', ['email' => $email])->assertOk()->assertExactJson(['message' => trans('passwords.sent')]);
        }

        // Nothing was delivered, so no link is kept and the person can ask again at once. Both tries above are in the log.
        $this->assertSame(0, DB::table(config('auth.passwords.users.table'))->count());
        Log::shouldHaveReceived('error')->withArgs(fn ($message) => $message === 'account.password_reset_mail_failed')->twice();
    }
}
