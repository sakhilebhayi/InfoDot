<?php

namespace Tests\Feature\Phase5f;

use App\Livewire\Profile\UpdateProfileInformationForm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Jetstream\Http\Livewire\UpdateProfileInformationForm as JetstreamForm;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Refactoring Phase 5f: pins the app's profile information form as it is today: without a picture it saves and dispatches saved and
 * refresh-navigation-menu with no redirect; with a picture it saves both and returns to the account page without those events; a
 * validation failure dispatches nothing, and the error bag is cleared at the start of the next save.
 */
class UpdateProfileInformationFormPinTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        Storage::fake('public');
    }

    private function person(): User
    {
        return User::factory()->withPersonalTeam()->create(['name' => 'Zodwa Dlamini', 'email' => 'zodwa@example.org']);
    }

    public function test_the_component_extends_jetstreams_form(): void
    {
        $this->assertTrue(is_subclass_of(UpdateProfileInformationForm::class, JetstreamForm::class));
    }

    public function test_a_save_without_a_picture_dispatches_saved_and_refresh_and_does_not_redirect(): void
    {
        $user = $this->person();

        Livewire::actingAs($user)->test('profile.update-profile-information-form')
            ->set('state.name', 'Zodwa Mthembu')
            ->call('updateProfileInformation')
            ->assertHasNoErrors()
            ->assertDispatched('saved')
            ->assertDispatched('refresh-navigation-menu')
            ->assertNoRedirect();

        $this->assertSame('Zodwa Mthembu', $user->fresh()->name);
        $this->assertNull($user->fresh()->profile_photo_path);
    }

    public function test_a_save_with_a_picture_saves_the_name_too_and_redirects_without_the_events(): void
    {
        $user = $this->person();

        Livewire::actingAs($user)->test('profile.update-profile-information-form')
            ->set('state.name', 'Zodwa Mthembu')
            ->set('photo', UploadedFile::fake()->image('me.jpg', 300, 300))
            ->call('updateProfileInformation')
            ->assertHasNoErrors()
            ->assertRedirect(route('profile.edit'))
            ->assertNotDispatched('saved')
            ->assertNotDispatched('refresh-navigation-menu');

        $fresh = $user->fresh();
        $this->assertSame('Zodwa Mthembu', $fresh->name);
        $this->assertNotNull($fresh->profile_photo_path);
        Storage::disk('public')->assertExists($fresh->profile_photo_path);
    }

    public function test_a_validation_failure_dispatches_nothing_and_saves_nothing(): void
    {
        $user = $this->person();

        Livewire::actingAs($user)->test('profile.update-profile-information-form')
            ->set('state.name', '')
            ->call('updateProfileInformation')
            ->assertHasErrors(['name'])
            ->assertNotDispatched('saved')
            ->assertNotDispatched('refresh-navigation-menu')
            ->assertNoRedirect();

        $this->assertSame('Zodwa Dlamini', $user->fresh()->name);
    }

    public function test_a_rejected_picture_keeps_the_page_and_the_message(): void
    {
        $user = $this->person();

        Livewire::actingAs($user)->test('profile.update-profile-information-form')
            ->set('photo', UploadedFile::fake()->create('notes.pdf', 20, 'application/pdf'))
            ->call('updateProfileInformation')
            ->assertHasErrors(['photo'])
            ->assertNoRedirect()
            ->assertNotDispatched('saved');

        $this->assertNull($user->fresh()->profile_photo_path);
    }

    public function test_errors_from_a_failed_save_are_cleared_by_the_next_good_save(): void
    {
        $user = $this->person();

        Livewire::actingAs($user)->test('profile.update-profile-information-form')
            ->set('state.name', '')
            ->call('updateProfileInformation')
            ->assertHasErrors(['name'])
            ->set('state.name', 'Zodwa Dlamini')
            ->call('updateProfileInformation')
            ->assertHasNoErrors()
            ->assertDispatched('saved');
    }

    public function test_changing_the_email_without_the_current_password_is_refused_with_its_message(): void
    {
        $user = $this->person();

        $component = Livewire::actingAs($user)->test('profile.update-profile-information-form')
            ->set('state.email', 'new@example.org')
            ->call('updateProfileInformation')
            ->assertHasErrors(['current_password'])
            ->assertNotDispatched('saved');

        $this->assertSame(['Enter your current password to change your email address.'], $component->errors()->get('current_password'));
        $this->assertSame('zodwa@example.org', $user->fresh()->email);
    }
}
