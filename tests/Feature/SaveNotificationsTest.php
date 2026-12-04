<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Toast;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A save is never silent: whatever a request leaves in the session reaches the person as a pop-up.
 */
class SaveNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_status_becomes_a_pop_up(): void
    {
        session()->flash('status', 'Your settings were saved.');

        $toast = Toast::fromSession();

        $this->assertSame('Your settings were saved.', $toast['text']);
        $this->assertSame('ok', $toast['tone']);
    }

    public function test_fortify_codes_are_put_into_words_and_unknown_codes_are_ignored(): void
    {
        session()->flash('status', 'password-updated');
        $this->assertSame('Your password was changed.', Toast::fromSession()['text']);

        session()->flash('status', 'some-internal-code');
        $this->assertNull(Toast::fromSession());
    }

    public function test_notice_keys_and_errors_use_the_right_tone(): void
    {
        session()->flash('seminar_notice', 'You are registered.');
        $this->assertSame('ok', Toast::fromSession()['tone']);

        session()->flash('licence_error', 'That seat is taken.');
        session()->forget('seminar_notice');
        $this->assertSame('warn', Toast::fromSession()['tone']);
    }

    public function test_a_failed_validation_is_announced(): void
    {
        $toast = Toast::fromSession('The name field is required.');

        $this->assertSame('warn', $toast['tone']);
        $this->assertStringContainsString('The name field is required.', $toast['text']);
    }

    public function test_a_page_that_does_not_show_a_saved_message_still_carries_the_pop_up(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->withSession(['status' => 'Your settings were saved.'])->get(route('profile.edit'));

        $response->assertOk();
        $this->assertStringContainsString('ix-toasts', $response->getContent());
    }
}
