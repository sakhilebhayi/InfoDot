<?php

namespace Tests\Feature\DataCapture;

use App\Models\CaptureRecord;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Registration and VAT numbers on the business profile, provinces and postal codes on a location, and the page's
 * "we will save this as" preview for each. A value on record from before the checks is kept until it is changed.
 */
class NumbersAndPlacesTest extends TestCase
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

    public function test_numbers_are_saved_in_their_standard_form_and_what_was_typed_is_kept(): void
    {
        $this->save(['registration_country' => 'South Africa', 'registration_number' => '2019 123456 07', 'vat_number' => '412 345 6789'])->assertSessionHasNoErrors();

        $profile = $this->acme->profile()->first();
        $this->assertSame(['2019/123456/07', '4123456789'], [$profile->registration_number, $profile->vat_number]);
        $this->assertSame('2019 123456 07', CaptureRecord::where('field', 'registration_number')->value('typed'));
        $this->assertSame('412 345 6789', CaptureRecord::where('field', 'vat_number')->value('typed'));
    }

    public function test_the_profile_does_not_hold_a_registration_number_to_the_company_shape(): void
    {
        // A trust, partnership or NPO has its own kind of number, and the profile does not say which the business is.
        $this->save(['registration_country' => 'South Africa', 'registration_number' => 'IT  1234/2019'])->assertSessionHasNoErrors();
        $this->assertSame('IT 1234/2019', $this->acme->profile()->first()->registration_number);
    }

    public function test_a_vat_number_follows_the_registration_country(): void
    {
        $this->save(['registration_country' => 'South Africa', 'vat_number' => 'GB123456789'])->assertSessionHasErrors('vat_number');
        $this->assertSame('GB123456789', session()->getOldInput('vat_number'));

        $this->save(['registration_country' => 'United Kingdom', 'vat_number' => 'GB 123 4567 89'])->assertSessionHasNoErrors();
        $this->assertSame('GB 123 4567 89', $this->acme->profile()->first()->vat_number);
    }

    public function test_what_was_first_typed_is_kept_when_a_save_is_refused_for_another_field(): void
    {
        $this->save(['website' => 'acmeboreholes.co.za', 'registration_number' => '2019 / 123456 / 07', 'links' => ['facebook' => 'not a link at all !!']])
            ->assertSessionHasErrors('links.facebook');
        $this->assertSame(0, CaptureRecord::count(), 'Nothing is recorded from a refused save.');

        // The form comes back holding the tidied forms; the person fixes the one field and saves.
        $this->save(['website' => 'https://acmeboreholes.co.za', 'registration_number' => '2019/123456/07', 'links' => ['facebook' => 'acmeboreholes']])
            ->assertSessionHasNoErrors();

        $this->assertSame([
            'links.facebook' => 'acmeboreholes',
            'registration_number' => '2019 / 123456 / 07',
            'website' => 'acmeboreholes.co.za',
        ], CaptureRecord::orderBy('field')->pluck('typed', 'field')->all());

        // A later save of the stored values records nothing new: the note lasts one save.
        $this->save(['website' => 'https://acmeboreholes.co.za', 'registration_number' => '2019/123456/07', 'links' => ['facebook' => 'https://www.facebook.com/acmeboreholes']])
            ->assertSessionHasNoErrors();
        $this->assertSame(3, CaptureRecord::count());
    }

    public function test_a_vat_number_on_record_from_before_the_check_can_be_kept_but_not_newly_entered(): void
    {
        $this->acme->profile()->first()->forceFill(['registration_country' => 'South Africa', 'vat_number' => '4123'])->save();

        $this->save(['registration_country' => 'South Africa', 'vat_number' => '4123', 'location' => 'Mbombela'])->assertSessionHasNoErrors();
        $this->assertSame('Mbombela', $this->acme->profile()->first()->location);
        $this->save(['registration_country' => 'South Africa', 'vat_number' => '4124'])->assertSessionHasErrors('vat_number');
    }

    public function test_a_location_province_is_named_in_full_and_a_south_african_postal_code_is_four_digits(): void
    {
        $url = '/business/'.$this->acme->uuid.'/locations';
        $place = ['label' => 'Head office', 'city' => 'Durban', 'country' => 'South Africa'];

        $this->actingAs($this->owner)->from('/business/'.$this->acme->uuid.'/edit')->post($url, $place + ['postal_code' => '40011'])->assertSessionHasErrors('postal_code');

        $this->actingAs($this->owner)->post($url, $place + ['province' => 'kzn', 'postal_code' => '40 01'])->assertSessionHasNoErrors();
        $location = $this->acme->locations()->first();
        $this->assertSame(['KwaZulu-Natal', '4001'], [$location->province, $location->postal_code]);

        $this->actingAs($this->owner)->post($url, ['label' => 'London desk', 'city' => 'London', 'country' => 'United Kingdom', 'province' => 'Greater London', 'postal_code' => 'SW1A 1AA'])->assertSessionHasNoErrors();
        $this->assertSame('SW1A 1AA', $this->acme->locations()->where('city', 'London')->value('postal_code'));
    }

    public function test_a_refused_location_comes_back_as_typed_in_its_own_form_with_the_reason_beside_the_field(): void
    {
        $edit = '/business/'.$this->acme->uuid.'/edit';
        $depot = $this->acme->locations()->create(['label' => 'Depot', 'city' => 'Pinetown', 'country' => 'South Africa', 'postal_code' => '3610']);
        $page = fn () => preg_replace('/\s+/', ' ', (string) $this->actingAs($this->owner)->get($edit)->assertOk()->getContent());

        $this->actingAs($this->owner)->from($edit)->post('/business/'.$this->acme->uuid.'/locations', ['location_form' => 'new', 'label' => 'Head office', 'city' => 'Durban', 'province' => 'kzn', 'postal_code' => '40O1', 'country' => 'South Africa'])
            ->assertSessionHasErrors('postal_code');

        $html = $page();
        $this->assertStringContainsString('id="l_code_new" name="postal_code" inputmode="numeric" autocomplete="postal-code" maxlength="12" value="40O1" aria-describedby="l_code_new-hint" aria-invalid="true"', $html);
        $this->assertStringContainsString('<p class="ix-error" id="l_code_new-hint">', $html);
        $this->assertStringContainsString('id="l_prov_new" name="province" autocomplete="address-level1" maxlength="80" list="sa-provinces" value="KwaZulu-Natal"', $html);
        $this->assertStringContainsString('id="l_code_'.$depot->id.'" name="postal_code" inputmode="numeric" autocomplete="postal-code" maxlength="12" value="3610" aria-describedby="l_code_'.$depot->id.'-hint" >', $html, 'The other forms keep what is on record.');
        $this->assertStringNotContainsString('<details class="ix-itemedit" open', $html);

        $this->actingAs($this->owner)->from($edit)->post('/business/'.$this->acme->uuid.'/locations/'.$depot->id, ['location_form' => (string) $depot->id, 'label' => 'Depot', 'city' => 'Pinetown', 'postal_code' => '36 1O', 'country' => 'South Africa'])
            ->assertSessionHasErrors('postal_code');

        $html = $page();
        $this->assertStringContainsString('value="36 1O" aria-describedby="l_code_'.$depot->id.'-hint" aria-invalid="true"', $html, 'A refused edit keeps what was typed.');
        $this->assertStringContainsString('<details class="ix-itemedit" open >', $html, 'The refused edit is open, so the message is in view.');
        $this->assertStringNotContainsString('value="40O1"', $html);
        $this->assertSame('3610', $depot->fresh()->postal_code, 'Nothing is saved from a refused edit.');
    }

    public function test_the_profile_page_says_what_shape_each_number_takes_and_offers_the_provinces(): void
    {
        $this->acme->profile()->first()->forceFill(['registration_country' => 'South Africa'])->save();

        $this->actingAs($this->owner)->get('/business/'.$this->acme->uuid.'/edit')->assertOk()
            ->assertSee('data-capture="vat:ZA"', false)
            ->assertSee('data-capture="registration"', false)
            ->assertSee('Ten digits starting with 4, from your SARS VAT registration.')
            ->assertSee('<datalist id="sa-provinces">', false)
            ->assertSee('<option value="KwaZulu-Natal">', false)
            ->assertSee('Four digits in South Africa, for example 2196.');
    }

    public function test_the_page_can_ask_what_a_number_or_an_amount_will_be_saved_as(): void
    {
        $ask = fn (string $kind, string $value) => $this->actingAs($this->owner)->postJson(route('capture.preview'), ['kind' => $kind, 'value' => $value]);

        $ask('registration', '2019 123456 07')->assertOk()->assertJsonPath('shown', '2019/123456/07');
        $ask('vat:ZA', '412 345 6789')->assertOk()->assertJsonPath('shown', '4123456789');
        $ask('vat:ZA', '123')->assertOk()->assertJsonPath('ok', false);
        $ask('money', 'R1 250,5')->assertOk()->assertJsonPath('shown', 'R1 250.50');
        $ask('money', '1,250')->assertOk()->assertJsonPath('ok', false);
        $ask('registration:zz;', '1')->assertStatus(422);
    }
}
