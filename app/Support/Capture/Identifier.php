<?php

namespace App\Support\Capture;

/**
 * Official numbers as people type them, read into one standard form where the country's shape is known.
 *
 * A South African company registration number (`2019/123456/07`, a close corporation's with `CK` in front) is read
 * with or without its slashes or spaces; a South African VAT number is ten digits starting with 4. For any other
 * country, or when the country is not known and the number does not have the South African shape, only the spacing
 * is tidied: the number is never rewritten. Passing says the number has the right shape for its country, not that it
 * is registered or that it belongs to the business that typed it.
 */
final class Identifier
{
    /** What to say under a registration number field. */
    public static function registrationHint(?string $country = null): string
    {
        return self::isHome($country)
            ? 'As it appears on your CIPC certificate, for example 2019/123456/07. Spaces instead of slashes are fine.'
            : 'As it appears on your registration certificate.';
    }

    /** What to say under a VAT number field. */
    public static function vatHint(?string $country = null): string
    {
        return self::isHome($country)
            ? 'Ten digits starting with 4, from your SARS VAT registration.'
            : 'As it appears on your VAT or tax registration.';
    }

    /**
     * A company registration number. With `$country` null the country is not known: a number with the South African
     * shape is still written the standard way, and anything else is only tidied.
     */
    public static function registration(mixed $typed, ?string $country = null): Captured
    {
        $text = self::tidy($typed);
        if ($text === '') {
            return new Captured('');
        }
        $home = self::homeRegistration($text);
        if ($home !== null) {
            return new Captured($text, $home, shown: $home);
        }
        if (self::isHome($country)) {
            return new Captured($text, message: 'A South African company registration number looks like 2019/123456/07: the year, six digits and two digits. Check the number on your CIPC certificate.');
        }

        return self::other($text, 'registration number');
    }

    /** A VAT number; see {@see registration()} for what `$country` means. */
    public static function vat(mixed $typed, ?string $country = null): Captured
    {
        $text = self::tidy($typed);
        if ($text === '') {
            return new Captured('');
        }
        $digits = preg_replace('/[\s.\-]/', '', $text) ?? '';
        if (preg_match('/^4\d{9}$/', $digits) === 1) {
            return new Captured($text, $digits, shown: $digits);
        }
        if (self::isHome($country)) {
            return new Captured($text, message: 'A South African VAT number is ten digits starting with 4. Check the number on your SARS VAT registration.');
        }

        return self::other($text, 'VAT number');
    }

    /** `2019/123456/07` (or `CK1998/012345/23`) from the same digits typed any way, or null when it is not that shape. */
    private static function homeRegistration(string $text): ?string
    {
        $compact = strtoupper(preg_replace('/[\s\/.\-]/', '', $text) ?? '');
        if (preg_match('/^(CK)?(\d{4})(\d{6})(\d{2})$/', $compact, $m) !== 1) {
            return null;
        }
        // The year a company was registered: a number with a year from the future is a typing mistake, not a company.
        $year = (int) $m[2];
        if ($year < 1850 || $year > (int) date('Y')) {
            return null;
        }

        return $m[1].$m[2].'/'.$m[3].'/'.$m[4];
    }

    /** A number for another country: spacing tidied, nothing else changed. */
    private static function other(string $text, string $what): Captured
    {
        if (mb_strlen($text) > 60 || preg_match('/^[\p{L}\p{N}][\p{L}\p{N} .\/\-]*$/u', $text) !== 1) {
            return new Captured($text, message: "That does not look like a $what. Use the letters, digits, spaces, slashes, dots or hyphens it has on the certificate.");
        }

        return new Captured($text, $text, shown: $text);
    }

    private static function tidy(mixed $typed): string
    {
        return is_string($typed) ? trim(preg_replace('/\s+/u', ' ', $typed) ?? '') : '';
    }

    private static function isHome(?string $country): bool
    {
        return strtoupper((string) $country) === Country::HOME;
    }
}
