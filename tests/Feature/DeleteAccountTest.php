<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Jetstream\Contracts\DeletesUsers;
use Laravel\Jetstream\Features;
use Laravel\Jetstream\Http\Livewire\DeleteUserForm;
use Livewire\Livewire;
use Tests\TestCase;

class DeleteAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_accounts_can_be_deleted()
    {
        if (! Features::hasAccountDeletionFeatures()) {
            return $this->markTestSkipped('Account deletion is not enabled.');
        }

        $this->actingAs($user = User::factory()->create());

        $component = Livewire::test(DeleteUserForm::class)
            ->set('password', 'password')
            ->call('deleteUser');

        $this->assertNull($user->fresh());
    }

    public function test_deleting_an_account_queues_one_points_closure_event_naming_only_the_uuid()
    {
        if (! Features::hasAccountDeletionFeatures()) {
            return $this->markTestSkipped('Account deletion is not enabled.');
        }

        $this->actingAs($user = User::factory()->create());
        $uuid = (string) $user->uuid;

        app(DeletesUsers::class)->delete($user);

        $row = DB::table('reward_outbox')->where('type', 'infodot.user.closed')->sole();
        $payload = json_decode($row->payload, true);
        $this->assertSame('infodot.user.closed:'.$uuid, $row->event_id);
        $this->assertSame($uuid, $payload['user_uuid']);
        $this->assertSame('account:'.$uuid, $payload['contribution_ref']);
        $this->assertSame(['event_id', 'type', 'occurred_at', 'user_uuid', 'contribution_ref'], array_keys($payload), 'nothing but the uuid identifies the person');
    }

    public function test_correct_password_must_be_provided_before_account_can_be_deleted()
    {
        if (! Features::hasAccountDeletionFeatures()) {
            return $this->markTestSkipped('Account deletion is not enabled.');
        }

        $this->actingAs($user = User::factory()->create());

        Livewire::test(DeleteUserForm::class)
            ->set('password', 'wrong-password')
            ->call('deleteUser')
            ->assertHasErrors(['password']);

        $this->assertNotNull($user->fresh());
    }
}
