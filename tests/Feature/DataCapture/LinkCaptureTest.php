<?php

namespace Tests\Feature\DataCapture;

use App\Models\CaptureRecord;
use App\Models\Team;
use App\Models\User;
use App\Rules\DeliverableEmailDomain;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * Intelligent data capture, first build: a website and a social profile are accepted the way people type them, saved in
 * one standard form, and what was typed is kept beside it. A value that cannot be read is refused and nothing is made up.
 */
class LinkCaptureTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Team $acme;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->withPersonalTeam()->create();
        $this->acme = Team::forceCreate(['user_id' => $this->owner->id, 'name' => 'Acme Boreholes', 'personal_team' => false]);
        $this->owner->switchTeam($this->acme);
        $this->acme->profileOrNew()->forceFill(['visibility' => 'members'])->save();
    }

    private function save(array $fields)
    {
        return $this->actingAs($this->owner)->from('/business/'.$this->acme->uuid.'/edit')
            ->post('/business/'.$this->acme->uuid.'/profile', $fields + ['description' => 'We drill and equip boreholes.']);
    }

    public function test_a_username_and_a_bare_domain_are_saved_as_full_links_and_what_was_typed_is_kept(): void
    {
        $this->save(['website' => 'www.AcmeBoreholes.co.za', 'links' => ['instagram' => '@acme.boreholes', 'x' => 'twitter.com/acmedrills?ref_src=abc', 'linkedin' => 'https://za.linkedin.com/company/acme-boreholes']])
            ->assertRedirect()->assertSessionHasNoErrors();

        $profile = $this->acme->profile()->first();
        $this->assertSame('https://www.acmeboreholes.co.za', $profile->website);
        $this->assertSame([
            'linkedin' => 'https://www.linkedin.com/company/acme-boreholes/',
            'instagram' => 'https://www.instagram.com/acme.boreholes/',
            'x' => 'https://x.com/acmedrills',
        ], $profile->links);

        $kept = CaptureRecord::where('team_id', $this->acme->id)->pluck('typed', 'field')->all();
        $this->assertSame('@acme.boreholes', $kept['links.instagram']);
        $this->assertSame('twitter.com/acmedrills?ref_src=abc', $kept['links.x']);
        $this->assertSame('www.AcmeBoreholes.co.za', $kept['website']);
        $this->assertSame('https://www.instagram.com/acme.boreholes/', CaptureRecord::where('field', 'links.instagram')->value('stored'));
        $this->assertSame(['business.profile'], CaptureRecord::distinct()->pluck('form')->all());
    }

    public function test_a_value_already_in_its_standard_form_writes_no_record(): void
    {
        $this->save(['website' => 'https://acmeboreholes.co.za', 'links' => ['instagram' => 'https://www.instagram.com/acme/']])->assertSessionHasNoErrors();

        $this->assertSame(0, CaptureRecord::count());
    }

    public function test_a_link_for_another_platform_is_refused_with_what_was_typed_kept_and_nothing_saved(): void
    {
        $response = $this->save(['industry' => 'Water services', 'links' => ['instagram' => 'https://www.facebook.com/acmeboreholes', 'facebook' => 'acmeboreholes']]);

        $response->assertRedirect('/business/'.$this->acme->uuid.'/edit')->assertSessionHasErrors(['links.instagram' => 'That is a Facebook link. Put it in the Facebook box, and type your Instagram username here.']);
        $this->assertSame('https://www.facebook.com/acmeboreholes', session()->getOldInput('links')['instagram']);
        $this->assertNull($this->acme->profile()->first()->industry);
        $this->assertSame(0, CaptureRecord::count());
    }

    public function test_text_that_cannot_be_read_is_asked_about_and_never_guessed(): void
    {
        $this->save(['links' => ['linkedin' => 'Acme Boreholes']])->assertSessionHasErrors('links.linkedin');
        $this->save(['links' => ['x' => 'https://x.com/acme/status/12345678901234567890']])->assertSessionHasNoErrors();
        $this->assertSame('https://x.com/acme', $this->acme->profile()->first()->links['x']);
        $this->save(['links' => ['instagram' => 'https://www.instagram.com/p/Cabc123/']])->assertSessionHasErrors('links.instagram');
        $this->save(['website' => 'acme@gmail.com'])->assertSessionHasErrors('website');
        $this->save(['website' => 'javascript:alert(1)'])->assertSessionHasErrors('website');
        $this->save(['website' => 'http://192.168.0.1/admin'])->assertSessionHasErrors('website');
    }

    public function test_a_slot_the_profile_does_not_offer_and_a_value_that_is_not_text_are_dropped_or_refused(): void
    {
        $this->save(['links' => ['threads' => 'https://www.threads.net/@acme', 'instagram' => ['a', 'b']]])->assertSessionHasErrors('links.instagram');
        $this->save(['links' => ['threads' => 'https://www.threads.net/@acme']])->assertSessionHasNoErrors();

        $this->assertSame([], $this->acme->profile()->first()->links ?? []);
    }

    public function test_the_edit_page_tells_people_what_to_type_and_ties_the_hint_to_the_field(): void
    {
        $this->actingAs($this->owner)->get('/business/'.$this->acme->uuid.'/edit')->assertOk()
            ->assertSee('Type your Instagram username or paste the link. We will format it for you.')
            ->assertSee('aria-describedby="links_instagram-hint"', false)
            ->assertSee('data-capture="social:instagram"', false)
            ->assertSee('id="website-hint"', false)
            ->assertDontSee('type="url"', false);
    }

    public function test_the_page_can_ask_what_a_field_will_be_saved_as_and_nothing_is_stored(): void
    {
        $this->actingAs($this->owner)->postJson(route('capture.preview'), ['kind' => 'social:instagram', 'value' => '@acme'])
            ->assertOk()->assertExactJson(['ok' => true, 'empty' => false, 'shown' => 'instagram.com/acme', 'message' => null]);
        $this->actingAs($this->owner)->postJson(route('capture.preview'), ['kind' => 'web', 'value' => 'acme boreholes'])
            ->assertOk()->assertJsonPath('ok', false)->assertJsonPath('shown', null);
        $this->actingAs($this->owner)->postJson(route('capture.preview'), ['kind' => 'social:threads', 'value' => 'acme'])->assertStatus(422);

        $this->assertSame(0, CaptureRecord::count());
        Auth::forgetGuards();
        $this->postJson(route('capture.preview'), ['kind' => 'web', 'value' => 'acme.co.za'])->assertUnauthorized();
    }

    public function test_setting_up_a_company_reads_links_the_same_way_and_refuses_a_reserved_email_domain(): void
    {
        $user = User::factory()->withPersonalTeam()->create();
        config(['auth.block_reserved_email_domains' => true]);
        $about = ['name' => 'Dlamini Freight', 'industry' => 'logistics', 'description' => 'We move freight.', 'visibility' => 'private'];

        $this->actingAs($user)->post(route('onboarding.business.store'), $about + ['contact_email' => 'info@example.com'])
            ->assertSessionHasErrors(['contact_email' => DeliverableEmailDomain::MESSAGE]);
        $this->assertNull(Team::where('name', 'Dlamini Freight')->first());

        $this->actingAs($user)->post(route('onboarding.business.store'), $about + ['website' => 'dlaminifreight.co.za/', 'links' => ['facebook' => 'fb.com/dlaminifreight', 'youtube' => 'youtu.be/dQw4w9WgXcQ']])
            ->assertSessionHasErrors('links.youtube');
        $this->actingAs($user)->post(route('onboarding.business.store'), $about + ['website' => 'dlaminifreight.co.za/', 'links' => ['facebook' => 'fb.com/dlaminifreight']])
            ->assertRedirect()->assertSessionHasNoErrors();

        $team = Team::where('name', 'Dlamini Freight')->firstOrFail();
        $profile = $team->profile()->first();
        $this->assertSame('https://dlaminifreight.co.za', $profile->website);
        $this->assertSame(['facebook' => 'https://www.facebook.com/dlaminifreight'], $profile->links);
        $this->assertSame(['links.facebook', 'website'], CaptureRecord::where('team_id', $team->id)->where('form', 'onboarding.business')->orderBy('field')->pluck('field')->all());
    }
}
