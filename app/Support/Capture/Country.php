<?php

namespace App\Support\Capture;

use Giggsey\Locale\Locale;
use Illuminate\Support\Str;

/**
 * One list of countries for every form, so a country is picked and stored one way. The stored form is the country's
 * English name (`South Africa`), which is what these columns already hold and what identity matching compares.
 * A two-letter code or a common short form (`ZA`, `RSA`, `UK`) is read into that name; text that names no country
 * is asked about, never guessed.
 */
final class Country
{
    /** The country most businesses here are in: listed first, and the default for a phone number typed without a code. */
    public const HOME = 'ZA';

    /** Short forms people type that are not the list's own name. `SA` is left out: it is Saudi Arabia's code. */
    private const ALSO = [
        'rsa' => 'ZA', 'republic of south africa' => 'ZA', 'uk' => 'GB', 'great britain' => 'GB', 'britain' => 'GB', 'england' => 'GB',
        'usa' => 'US', 'united states of america' => 'US', 'america' => 'US', 'uae' => 'AE', 'drc' => 'CD', 'dr congo' => 'CD',
        'democratic republic of the congo' => 'CD', 'democratic republic of congo' => 'CD', 'republic of the congo' => 'CG', 'congo brazzaville' => 'CG',
        'congo kinshasa' => 'CD', 'ivory coast' => 'CI', 'swaziland' => 'SZ', 'holland' => 'NL', 'the netherlands' => 'NL', 'czech republic' => 'CZ',
        'turkey' => 'TR', 'burma' => 'MM', 'cape verde' => 'CV', 'east timor' => 'TL', 'macedonia' => 'MK', 'russian federation' => 'RU',
        'south korea' => 'KR', 'north korea' => 'KP', 'tanzania united republic of' => 'TZ', 'the gambia' => 'GM', 'hong kong' => 'HK', 'macau' => 'MO',
    ];

    /** @var array<string, string>|null */
    private static ?array $all = null;

    /** @var array<string, string>|null */
    private static ?array $keys = null;

    /** @return array<string, string> two-letter code => English name, home first and the rest by name */
    public static function all(): array
    {
        if (self::$all === null) {
            $names = array_filter(Locale::getAllCountriesForLocale('en'), fn (string $code) => preg_match('/^[A-Z]{2}$/', $code) === 1, ARRAY_FILTER_USE_KEY);
            asort($names, SORT_FLAG_CASE | SORT_STRING);
            self::$all = [self::HOME => $names[self::HOME]] + $names;
        }

        return self::$all;
    }

    /** @return list<string> every name a country field may store */
    public static function names(): array
    {
        return array_values(self::all());
    }

    public static function name(string $code): ?string
    {
        return self::all()[strtoupper($code)] ?? null;
    }

    /** The two-letter code of a stored name or anything else {@see resolve} can read; null when it names no country. */
    public static function code(?string $text): ?string
    {
        $text = WebAddress::clean($text);
        if ($text === '') {
            return null;
        }
        if (preg_match('/^[A-Za-z]{2}$/', $text) === 1 && isset(self::all()[strtoupper($text)])) {
            return strtoupper($text);
        }
        $key = self::key($text);

        return self::keys()[$key] ?? self::ALSO[$key] ?? null;
    }

    public static function resolve(mixed $typed): Captured
    {
        $text = WebAddress::clean($typed);
        if ($text === '') {
            return new Captured('');
        }
        $code = self::code($text);
        if ($code === null) {
            return new Captured($text, message: 'Choose the country from the list.');
        }

        return new Captured($text, self::all()[$code], shown: self::all()[$code]);
    }

    /** @return array<string, string> comparison key => code */
    private static function keys(): array
    {
        return self::$keys ??= array_flip(array_map(self::key(...), self::all()));
    }

    /** A name without case, accents or punctuation, so `Cote d'Ivoire` finds `Côte d’Ivoire`. */
    private static function key(string $name): string
    {
        return trim((string) preg_replace('/[^a-z]+/', ' ', strtolower(Str::ascii($name))));
    }
}
