<?php

namespace Tests\Feature\DataCapture;

use App\Models\BusinessCategory;
use App\Models\CaptureRecord;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Intelligent data capture, second build: phone numbers, countries, the TikTok and WhatsApp slots, and the profile's
 * industry and category lists. A value on record from before the lists existed is kept until the person changes it.
 */
class PhoneCountryIndustryTest extends TestCase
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

    public function test_a_phone_number_is_saved_in_international_form_and_what_was_typed_is_kept(): void
    {
        $this->save(['contact_phone' => '(031) 555-0100'])->assertSessionHasNoErrors();

        $this->assertSame('+27 31 555 0100', $this->acme->profile()->first()->contact_phone);
        $this->assertSame('(031) 555-0100', CaptureRecord::where('field', 'contact_phone')->value('typed'));
    }

    public function test_a_number_without_a_code_is_read_in_the_country_the_business_is_registered_in(): void
    {
        $this->save(['registration_country' => 'United Kingdom', 'contact_phone' => '020 7946 0958'])->assertSessionHasNoErrors();
        $this->assertSame('+44 20 7946 0958', $this->acme->profile()->first()->contact_phone);

        $this->save(['registration_country' => 'South Africa', 'contact_phone' => '020 7946 0958'])->assertSessionHasErrors('contact_phone');
        $this->assertSame('020 7946 0958', session()->getOldInput('contact_phone'));
    }

    public function test_a_number_on_record_from_before_the_check_can_be_kept_but_not_newly_entered(): void
    {
        $this->acme->profile()->first()->forceFill(['contact_phone' => 'Office: ask for Thabo'])->save();

        $this->save(['contact_phone' => 'Office: ask for Thabo', 'location' => 'Mbombela'])->assertSessionHasNoErrors();
        $this->assertSame('Mbombela', $this->acme->profile()->first()->location);
        $this->save(['contact_phone' => 'Office: ask for Sipho'])->assertSessionHasErrors('contact_phone');
    }

    public function test_a_country_is_stored_under_one_name_and_text_that_names_none_is_refused(): void
    {
        $this->save(['registration_country' => 'rsa', 'billing_country' => 'GB'])->assertSessionHasNoErrors();
        $profile = $this->acme->profile()->first();
        $this->assertSame(['South Africa', 'United Kingdom'], [$profile->registration_country, $profile->billing_country]);

        $this->save(['registration_country' => 'Mzansi'])->assertSessionHasErrors('registration_country');
    }

    public function test_a_country_on_record_that_the_list_does_not_know_stays_selectable(): void
    {
        $this->acme->profile()->first()->forceFill(['registration_country' => 'Mzansi', 'billing_country' => 'south africa'])->save();

        $page = $this->actingAs($this->owner)->get('/business/'.$this->acme->uuid.'/edit')->assertOk();
        $page->assertSee('<option value="Mzansi" selected>Mzansi (as given before)</option>', false);
        $page->assertSee('<select class="ix-select" id="billing_country" name="billing_country"', false);

        $this->save(['registration_country' => 'Mzansi'])->assertSessionHasNoErrors();
        $this->assertSame('Mzansi', $this->acme->profile()->first()->registration_country);
    }

    public function test_tiktok_and_whatsapp_are_saved_and_shown_on_the_business_page(): void
    {
        $this->save(['links' => ['tiktok' => '@acme.boreholes', 'whatsapp' => '082 000 0000'], 'public_contact' => ['links' => '1']])->assertSessionHasNoErrors();

        $this->assertSame(['tiktok' => 'https://www.tiktok.com/@acme.boreholes', 'whatsapp' => 'https://wa.me/27820000000'], $this->acme->profile()->first()->links);
        $this->actingAs($this->owner)->get('/business/'.$this->acme->uuid)->assertOk()
            ->assertSee('<dt>TikTok</dt>', false)->assertSee('<dt>WhatsApp</dt>', false)->assertSee('href="https://wa.me/27820000000"', false);

        $this->save(['links' => ['whatsapp' => 'https://chat.whatsapp.com/AbCdEfGhIjK']])->assertSessionHasErrors('links.whatsapp');
    }

    public function test_industry_and_category_are_chosen_from_their_lists_and_an_old_value_is_kept(): void
    {
        $category = BusinessCategory::forceCreate(['name' => 'Drilling', 'slug' => 'drilling', 'active' => true, 'sort' => 1]);
        $this->acme->profile()->first()->forceFill(['industry' => 'Water services'])->save();

        $page = $this->actingAs($this->owner)->get('/business/'.$this->acme->uuid.'/edit')->assertOk();
        $page->assertSee('<option value="Water services" selected>Water services (as given before)</option>', false);
        $page->assertSee('<option value="Construction and property"', false);

        $this->save(['industry' => 'Water services', 'category' => $category->name])->assertSessionHasNoErrors();
        $this->assertSame(['Water services', 'Drilling'], [$this->acme->profile()->first()->industry, $this->acme->profile()->first()->category]);

        $this->save(['industry' => 'Construction and property'])->assertSessionHasNoErrors();
        $this->save(['industry' => 'Water services'])->assertSessionHasErrors('industry');
        $this->save(['category' => 'Something typed'])->assertSessionHasErrors('category');
    }

    public function test_the_page_can_ask_what_a_phone_number_will_be_saved_as(): void
    {
        $this->actingAs($this->owner)->postJson(route('capture.preview'), ['kind' => 'phone:ZA', 'value' => '0820000000'])
            ->assertOk()->assertJsonPath('shown', '+27 82 000 0000');
        $this->actingAs($this->owner)->postJson(route('capture.preview'), ['kind' => 'social:whatsapp', 'value' => '082 000 0000'])
            ->assertOk()->assertJsonPath('shown', 'wa.me/27820000000');
        $this->actingAs($this->owner)->postJson(route('capture.preview'), ['kind' => 'phone:zz;', 'value' => '1'])->assertStatus(422);
    }
}
