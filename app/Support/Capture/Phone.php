<?php

namespace App\Support\Capture;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumber;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

/**
 * A phone number as people type it (`082 000 0000`, `(031) 555-0100`, `+27 31 555 0100`, `0027…`) read into one
 * international form (`+27 82 000 0000`). A number typed without a country code is read as a number in the country
 * the form names, and the field says so. A valid number says the digits fit that country's numbering, not that the
 * phone exists or who answers it.
 */
final class Phone
{
    /** What to say under a phone field before anything is typed. */
    public static function hint(?string $country = null): string
    {
        $name = Country::name($country ?? Country::HOME) ?? Country::name(Country::HOME);

        return "Type the number as you dial it. Without a country code it is read as a number in $name; for another country start with +.";
    }

    /** @param  string|null  $country  two-letter code of the country a number without a code belongs to */
    public static function resolve(mixed $typed, ?string $country = null): Captured
    {
        $text = WebAddress::clean($typed);
        if ($text === '') {
            return new Captured('');
        }
        $number = self::parse($text, $country);
        if ($number === null) {
            return new Captured($text, message: 'That does not look like a phone number. Check the digits, and for a number outside '.Country::name(self::region($country)).' start with + and the country code.');
        }
        $value = PhoneNumberUtil::getInstance()->format($number, PhoneNumberFormat::INTERNATIONAL);

        return new Captured($text, $value, shown: $value);
    }

    /** The digits of a number with its country code and nothing else (`27820000000`), or null when it cannot be read. */
    public static function digits(mixed $typed, ?string $country = null): ?string
    {
        $number = self::parse(WebAddress::clean($typed), $country);

        return $number === null ? null : ltrim(PhoneNumberUtil::getInstance()->format($number, PhoneNumberFormat::E164), '+');
    }

    private static function parse(string $text, ?string $country): ?PhoneNumber
    {
        // Letters other than an extension mark are not part of a number; the library would read them as a vanity number.
        if ($text === '' || preg_match('/[a-z]/i', (string) preg_replace('/\b(ext|extension|x)\.?\s*\d+\s*$/i', '', $text)) === 1) {
            return null;
        }
        $util = PhoneNumberUtil::getInstance();
        try {
            $number = $util->parse($text, self::region($country));
        } catch (NumberParseException) {
            return null;
        }

        return $util->isValidNumber($number) ? $number : null;
    }

    private static function region(?string $country): string
    {
        $country = strtoupper((string) $country);

        return in_array($country, PhoneNumberUtil::getInstance()->getSupportedRegions(), true) ? $country : Country::HOME;
    }
}
