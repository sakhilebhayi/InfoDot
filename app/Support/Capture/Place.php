<?php

namespace App\Support\Capture;

/**
 * Parts of a South African address: the province, read from its usual names and short forms into the official name
 * (`kzn` becomes `KwaZulu-Natal`), and the four-digit postal code. Free typing is always allowed: a province name the
 * list does not know is kept as typed, and for other countries nothing is changed but the spacing.
 */
final class Place
{
    /** @var array<string, list<string>> official name => other ways people write it, compared without case, spaces or hyphens */
    public const PROVINCES = [
        'Eastern Cape' => ['ec', 'ecape', 'ecp'],
        'Free State' => ['fs', 'ofs', 'orangefreestate', 'freestateprovince'],
        'Gauteng' => ['gp', 'gt', 'gau', 'gauteng'],
        'KwaZulu-Natal' => ['kzn', 'kn', 'natal', 'kwazulunatal'],
        'Limpopo' => ['lp', 'lim', 'limpopo'],
        'Mpumalanga' => ['mp', 'mpu', 'mpumalanga'],
        'North West' => ['nw', 'northwest', 'northwestprovince'],
        'Northern Cape' => ['nc', 'ncape', 'northerncape'],
        'Western Cape' => ['wc', 'wcape', 'westerncape'],
    ];

    /** @return list<string> the nine provinces, for a list the person may pick from */
    public static function provinces(): array
    {
        return array_keys(self::PROVINCES);
    }

    public static function province(mixed $typed, ?string $country = null): Captured
    {
        $text = self::tidy($typed);
        if ($text === '' || ! self::isHome($country)) {
            return new Captured($text, $text === '' ? null : $text);
        }
        $key = strtolower(preg_replace('/[\s\-.]/', '', $text) ?? '');
        foreach (self::PROVINCES as $name => $others) {
            if ($key === strtolower(str_replace([' ', '-'], '', $name)) || in_array($key, $others, true)) {
                return new Captured($text, $name, shown: $name);
            }
        }

        // Not one the list knows: kept as typed, never guessed into a province.
        return new Captured($text, $text);
    }

    public static function postalCode(mixed $typed, ?string $country = null): Captured
    {
        $text = self::tidy($typed);
        if ($text === '' || ! self::isHome($country)) {
            return new Captured($text, $text === '' ? null : $text);
        }
        $digits = str_replace(' ', '', $text);
        if (preg_match('/^\d{4}$/', $digits) !== 1) {
            return new Captured($text, message: 'A South African postal code is four digits, for example 2196.');
        }

        return new Captured($text, $digits, shown: $digits);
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
