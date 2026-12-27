<?php

namespace Tests\Unit\Capture;

use App\Support\Capture\Identifier;
use App\Support\Capture\Money;
use App\Support\Capture\Place;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Registration and VAT numbers, amounts in rand, and South African provinces and postal codes: read into one form, or asked about. */
class IdentifierMoneyPlaceTest extends TestCase
{
    /** @return array<string, array{string, ?string, string}> */
    public static function registrations(): array
    {
        return [
            'already standard' => ['2019/123456/07', 'ZA', '2019/123456/07'],
            'spaces instead of slashes' => ['2019 123456 07', 'ZA', '2019/123456/07'],
            'no separators' => ['201912345607', 'ZA', '2019/123456/07'],
            'hyphens and stray spaces' => [' 2019-123456-07 ', 'ZA', '2019/123456/07'],
            'a close corporation, lower case' => ['ck1998/012345/23', 'ZA', 'CK1998/012345/23'],
            'the company shape with no country chosen' => ['2019 123456 07', null, '2019/123456/07'],
            'a trust number with no country chosen is only tidied' => ['IT  1234/2019', null, 'IT 1234/2019'],
            'another country keeps its own form' => ['HRB  12345', 'DE', 'HRB 12345'],
        ];
    }

    #[DataProvider('registrations')]
    public function test_a_registration_number_is_read_into_its_standard_form(string $typed, ?string $country, string $stored): void
    {
        $result = Identifier::registration($typed, $country);

        $this->assertTrue($result->ok(), (string) $result->message);
        $this->assertSame($stored, $result->value);
    }

    /** @return array<string, array{string}> */
    public static function notSouthAfricanCompanyNumbers(): array
    {
        return ['too few digits' => ['2019/12345/07'], 'a year from the future' => ['2999/123456/07'], 'an ID number' => ['8001015009087'], 'words' => ['pending']];
    }

    #[DataProvider('notSouthAfricanCompanyNumbers')]
    public function test_a_south_african_company_number_must_have_the_company_shape(string $typed): void
    {
        $result = Identifier::registration($typed, 'ZA');

        $this->assertFalse($result->ok());
        $this->assertStringContainsString('2019/123456/07', (string) $result->message);
        $this->assertSame($typed, $result->typed);
    }

    public function test_a_vat_number_is_read_into_ten_digits_in_south_africa_and_tidied_elsewhere(): void
    {
        $this->assertSame('4123456789', Identifier::vat('412 345 6789', 'ZA')->value);
        $this->assertSame('4123456789', Identifier::vat('4123-456-789', null)->value);
        $this->assertFalse(Identifier::vat('3123456789', 'ZA')->ok());
        $this->assertFalse(Identifier::vat('412345678', 'ZA')->ok());
        $this->assertSame('GB 123 4567 89', Identifier::vat('GB 123  4567 89', 'GB')->value);
        $this->assertFalse(Identifier::vat('<b>1</b>', 'GB')->ok());
        $this->assertTrue(Identifier::vat('', 'ZA')->isEmpty());
    }

    /** @return array<string, array{string, string}> */
    public static function amounts(): array
    {
        return [
            'whole rand' => ['250', '250.00'],
            'with the currency' => ['R250', '250.00'],
            'currency code and spaces' => ['ZAR 1 250', '1250.00'],
            'a comma before the cents' => ['1250,5', '1250.50'],
            'a point before the cents' => ['R 99.9', '99.90'],
            'thousands with commas and cents' => ['1,250,000.50', '1250000.50'],
            'thousands with points and cents after a comma' => ['1.250.000,50', '1250000.50'],
            'two thousands groups' => ['1,250,000', '1250000.00'],
            'leading zeros' => ['007', '7.00'],
        ];
    }

    #[DataProvider('amounts')]
    public function test_an_amount_is_read_into_rand_with_two_decimals(string $typed, string $stored): void
    {
        $result = Money::resolve($typed);

        $this->assertTrue($result->ok(), (string) $result->message);
        $this->assertSame($stored, $result->value);
    }

    public function test_an_amount_that_could_mean_thousands_or_cents_is_asked_about(): void
    {
        foreach (['1,250', '1.250', 'R 12,500'] as $typed) {
            $result = Money::resolve($typed);
            $this->assertFalse($result->ok(), $typed);
            $this->assertStringStartsWith('Did you mean', (string) $result->message);
        }
        $this->assertStringContainsString('(1250)', (string) Money::resolve('1,250')->message);
        $this->assertStringContainsString('(1.25)', (string) Money::resolve('1,250')->message);
    }

    public function test_text_that_is_not_an_amount_is_refused(): void
    {
        foreach (['free', '-50', '12.345.6', 'R', '1,2,3'] as $typed) {
            $this->assertFalse(Money::resolve($typed)->ok(), $typed);
        }
    }

    public function test_a_province_is_read_from_its_short_forms_and_an_unknown_one_is_kept(): void
    {
        $this->assertSame('KwaZulu-Natal', Place::province('kzn', 'ZA')->value);
        $this->assertSame('KwaZulu-Natal', Place::province('Kwazulu Natal', 'ZA')->value);
        $this->assertSame('Western Cape', Place::province(' W.C. ', 'ZA')->value);
        $this->assertSame('North West', Place::province('north-west', 'ZA')->value);
        $this->assertSame('Lowveld', Place::province('Lowveld', 'ZA')->value);
        $this->assertSame('kzn', Place::province('kzn', 'GB')->value);
        $this->assertCount(9, Place::provinces());
    }

    public function test_a_south_african_postal_code_is_four_digits_and_others_are_kept(): void
    {
        $this->assertSame('2196', Place::postalCode(' 21 96 ', 'ZA')->value);
        $this->assertFalse(Place::postalCode('21960', 'ZA')->ok());
        $this->assertFalse(Place::postalCode('Sandton', 'ZA')->ok());
        $this->assertSame('SW1A 1AA', Place::postalCode('SW1A 1AA', 'GB')->value);
        $this->assertSame('SW1A 1AA', Place::postalCode('SW1A 1AA', null)->value);
    }
}
