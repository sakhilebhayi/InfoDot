<?php

namespace Tests\Unit\Capture;

use App\Support\Capture\Country;
use App\Support\Capture\Phone;
use App\Support\Capture\SocialProfile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Phone numbers, countries, and the TikTok and WhatsApp slots: read into one form, or asked about. */
class PhoneAndCountryTest extends TestCase
{
    /** @return array<string, array{string, ?string, string}> */
    public static function numbers(): array
    {
        return [
            'a local mobile number' => ['082 000 0000', null, '+27 82 000 0000'],
            'a landline with punctuation' => ['(031) 555-0100', 'ZA', '+27 31 555 0100'],
            'already international' => ['+27820000000', null, '+27 82 000 0000'],
            'the 00 prefix' => ['0027 82 000 0000', null, '+27 82 000 0000'],
            'another country by its own code, whatever the form says' => ['+44 20 7946 0958', 'ZA', '+44 20 7946 0958'],
            'a national number read in the country the form names' => ['020 7946 0958', 'GB', '+44 20 7946 0958'],
            'an unknown country falls back to the home country' => ['0820000000', 'XX', '+27 82 000 0000'],
        ];
    }

    #[DataProvider('numbers')]
    public function test_a_number_is_read_into_international_form(string $typed, ?string $country, string $stored): void
    {
        $result = Phone::resolve($typed, $country);

        $this->assertTrue($result->ok(), (string) $result->message);
        $this->assertSame($stored, $result->value);
    }

    /** @return array<string, array{string}> */
    public static function notNumbers(): array
    {
        return ['too short' => ['0820'], 'too long' => ['082 000 0000 0000'], 'words' => ['ask for Thabo'], 'a vanity number' => ['0800 FLOWERS'], 'not a real prefix' => ['099 999 9999'], 'a UK number with no code on a South African form' => ['020 7946 0958']];
    }

    #[DataProvider('notNumbers')]
    public function test_text_that_is_not_a_valid_number_is_asked_about(string $typed): void
    {
        $result = Phone::resolve($typed);

        $this->assertFalse($result->ok());
        $this->assertNull($result->value);
        $this->assertStringContainsString('South Africa', (string) $result->message);
    }

    public function test_nothing_typed_is_not_an_error(): void
    {
        $this->assertTrue(Phone::resolve('  ')->isEmpty());
        $this->assertTrue(Phone::resolve(null)->ok());
        $this->assertTrue(Country::resolve('')->ok());
    }

    public function test_the_country_list_puts_home_first_and_holds_each_country_once(): void
    {
        $names = Country::names();

        $this->assertSame('South Africa', $names[0]);
        $this->assertSame(count($names), count(array_unique($names)));
        $this->assertGreaterThan(200, count($names));
        $this->assertSame('ZA', Country::code('South Africa'));
    }

    /** @return array<string, array{string, string}> */
    public static function countries(): array
    {
        return [
            'the name' => ['South Africa', 'South Africa'], 'any case' => ['south africa', 'South Africa'], 'its code' => ['ZA', 'South Africa'], 'lower-case code' => ['za', 'South Africa'],
            'a short form' => ['RSA', 'South Africa'], 'another short form' => ['UK', 'United Kingdom'], 'without the accent' => ["Cote d'Ivoire", 'Côte d’Ivoire'],
            'an older name' => ['Swaziland', 'Eswatini'], 'spaces around it' => ['  Namibia ', 'Namibia'],
        ];
    }

    #[DataProvider('countries')]
    public function test_a_country_is_read_into_its_one_name(string $typed, string $stored): void
    {
        $this->assertSame($stored, Country::resolve($typed)->value);
    }

    public function test_text_that_names_no_country_is_asked_about_and_sa_is_not_guessed_as_south_africa(): void
    {
        $this->assertFalse(Country::resolve('Mzansi')->ok());
        $this->assertFalse(Country::resolve('Africa')->ok());
        $this->assertSame('Saudi Arabia', Country::resolve('SA')->value);
    }

    /** @return array<string, array{string, string, string}> */
    public static function slots(): array
    {
        return [
            'a TikTok username' => ['tiktok', '@acme.boreholes', 'https://www.tiktok.com/@acme.boreholes'],
            'a TikTok link' => ['tiktok', 'https://www.tiktok.com/@acme?lang=en', 'https://www.tiktok.com/@acme'],
            'a TikTok video link keeps only the profile' => ['tiktok', 'tiktok.com/@acme/video/7300000000000000000', 'https://www.tiktok.com/@acme'],
            'a local WhatsApp number' => ['whatsapp', '082 000 0000', 'https://wa.me/27820000000'],
            'an international WhatsApp number' => ['whatsapp', '+44 7400 123456', 'https://wa.me/447400123456'],
            'a wa.me link' => ['whatsapp', 'wa.me/27820000000', 'https://wa.me/27820000000'],
            'a click-to-chat link' => ['whatsapp', 'https://api.whatsapp.com/send?phone=27820000000&text=Hi', 'https://wa.me/27820000000'],
            'a business short link' => ['whatsapp', 'https://wa.me/message/ABCDEFGH123456', 'https://wa.me/message/ABCDEFGH123456'],
        ];
    }

    #[DataProvider('slots')]
    public function test_tiktok_and_whatsapp_are_read_like_the_other_slots(string $platform, string $typed, string $stored): void
    {
        $result = SocialProfile::resolve($platform, $typed, 'ZA');

        $this->assertTrue($result->ok(), (string) $result->message);
        $this->assertSame($stored, $result->value);
    }

    public function test_tiktok_and_whatsapp_refuse_what_is_not_a_profile_or_a_number(): void
    {
        $this->assertFalse(SocialProfile::resolve('tiktok', 'https://vm.tiktok.com/ZMabc123/')->ok());
        $this->assertFalse(SocialProfile::resolve('tiktok', 'https://www.tiktok.com/tag/boreholes')->ok());
        $this->assertFalse(SocialProfile::resolve('whatsapp', 'https://chat.whatsapp.com/AbCdEfGhIjK')->ok());
        $this->assertFalse(SocialProfile::resolve('whatsapp', 'acmeboreholes')->ok());
        $this->assertFalse(SocialProfile::resolve('whatsapp', 'wa.me/12345')->ok());
        $this->assertStringContainsString('WhatsApp link', (string) SocialProfile::resolve('instagram', 'wa.me/27820000000')->message);
        $this->assertStringContainsString('type the number the business uses on WhatsApp here', (string) SocialProfile::resolve('whatsapp', 'instagram.com/acme')->message);
    }
}
