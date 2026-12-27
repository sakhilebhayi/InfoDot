<?php

namespace App\Support\Capture;

/**
 * An amount in rand as people type it (`R1 250`, `1250,50`, `1,250.50`, `R 99.9`) read into one plain form with a
 * point and two decimals (`1250.50`). When a separator could mean either thousands or cents (`1,250` or `1.250` on
 * their own), the person is asked rather than guessed for. Range limits stay with each form's own rule.
 */
final class Money
{
    /** What to say under an amount field. */
    public static function hint(): string
    {
        return 'In rand, for example 1250 or 1250.50.';
    }

    public static function resolve(mixed $typed): Captured
    {
        $text = is_string($typed) ? trim(preg_replace('/\s+/u', ' ', $typed) ?? '') : '';
        if ($text === '') {
            return new Captured('');
        }
        // The currency and the spaces or apostrophes people put between thousands carry no value.
        $bare = preg_replace('/^(ZAR|R)\s*/i', '', $text) ?? '';
        $bare = preg_replace("/[\\s\u{00A0}\u{202F}']/u", '', $bare) ?? '';

        $amount = self::read($bare);
        if ($amount === 'ask') {
            return new Captured($text, message: "Did you mean $bare as a whole number of rand, or with cents? Type it without the separator (".str_replace([',', '.'], '', $bare).') or with a point before the cents ('.self::asCents($bare).').');
        }
        if ($amount === null) {
            return new Captured($text, message: 'That does not look like an amount. Type it in rand, for example 1250 or 1250.50.');
        }

        return new Captured($text, $amount, shown: 'R'.number_format((float) $amount, 2, '.', ' '));
    }

    /** `1250.50`, `ask` when the separator is unclear, or null when it is not an amount. */
    private static function read(string $bare): ?string
    {
        // Whole rand.
        if (preg_match('/^\d+$/', $bare) === 1) {
            return self::plain($bare, '');
        }
        // One separator followed by exactly three digits could be thousands or a slip in the cents.
        if (preg_match('/^\d{1,3}[.,]\d{3}$/', $bare) === 1) {
            return 'ask';
        }
        // Cents after a point or a comma, nothing else.
        if (preg_match('/^(\d+)[.,](\d{1,2})$/', $bare, $m) === 1) {
            return self::plain($m[1], $m[2]);
        }
        // Thousands with commas, cents after a point (1,250,000.50); or the other way round (1.250.000,50).
        if (preg_match('/^(\d{1,3}(?:,\d{3})+)(?:\.(\d{1,2}))?$/', $bare, $m) === 1) {
            return self::plain(str_replace(',', '', $m[1]), $m[2] ?? '');
        }
        if (preg_match('/^(\d{1,3}(?:\.\d{3})+)(?:,(\d{1,2}))?$/', $bare, $m) === 1) {
            return self::plain(str_replace('.', '', $m[1]), $m[2] ?? '');
        }

        return null;
    }

    private static function plain(string $rand, string $cents): string
    {
        return (ltrim($rand, '0') ?: '0').'.'.str_pad($cents, 2, '0');
    }

    /** The way to type `1,250` if it meant one rand and 25 cents. */
    private static function asCents(string $bare): string
    {
        [$whole, $rest] = preg_split('/[.,]/', $bare, 2) + [1 => ''];

        return $whole.'.'.substr($rest, 0, 2);
    }
}
