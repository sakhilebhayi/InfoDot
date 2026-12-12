<?php

namespace App\Support\Capture;

use App\Support\Input;

/**
 * A website address as people type it (`mybusiness.co.za`, `www.mybusiness.co.za`, a full link) read into one
 * standard form. The address is only read, never opened: a well-formed address says nothing about who owns the site.
 */
final class WebAddress
{
    /** What to say under a website field before anything is typed. */
    public const HINT = 'Type the address as you know it, for example yourbusiness.co.za. We add https:// for you.';

    /** Query parameters that track a visit and are no part of the address. */
    private const TRACKING = '/^(utm_[a-z_]+|fbclid|gclid|gbraid|wbraid|msclkid|mc_cid|mc_eid|igshid|igsh|si|ref_src)$/i';

    public static function resolve(mixed $typed): Captured
    {
        $text = self::clean($typed);
        if ($text === '') {
            return new Captured('');
        }
        if (preg_match('/\s/u', $text) === 1) {
            return new Captured($text, message: 'A web address has no spaces. Type it like this: mybusiness.co.za');
        }
        $hasScheme = preg_match('#^[a-z][a-z0-9+.\-]*://#i', $text) === 1;
        if (! $hasScheme && str_contains($text, '@') && ! str_contains($text, '/')) {
            return new Captured($text, message: 'That looks like an email address. Type the website here, for example mybusiness.co.za');
        }

        $parts = parse_url($hasScheme ? $text : 'https://'.ltrim($text, '/'));
        if (! self::isPlainWebLink($parts)) {
            return new Captured(self::clean($typed), message: 'Type the website address, for example mybusiness.co.za');
        }

        $host = self::asciiHost((string) ($parts['host'] ?? ''));
        if (preg_match('/^([a-z0-9]([a-z0-9\-]*[a-z0-9])?\.)+[a-z][a-z0-9\-]*[a-z]$/', $host) !== 1) {
            return new Captured(self::clean($typed), message: 'That address is not complete. It needs an ending such as .co.za or .com');
        }

        $value = self::standard($parts, $host);

        return new Captured(self::clean($typed), $value, shown: self::shown($value));
    }

    /**
     * An http or https link with no name or password in it.
     *
     * @param  array<string, int|string>|false  $parts
     */
    private static function isPlainWebLink(array|false $parts): bool
    {
        return $parts !== false
            && in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            && ! isset($parts['user']) && ! isset($parts['pass']);
    }

    /** The host in lower case, a name in another script turned into its ascii form. */
    private static function asciiHost(string $host): string
    {
        $host = strtolower($host);

        if (preg_match('/[^\x00-\x7F]/', $host) === 1 && function_exists('idn_to_ascii')) {
            return (string) idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
        }

        return $host;
    }

    /**
     * The stored form: scheme, host, port, path and the query without tracking. A lone closing slash goes when no query follows.
     *
     * @param  array<string, int|string>  $parts
     */
    private static function standard(array $parts, string $host): string
    {
        $path = (string) ($parts['path'] ?? '');
        $query = self::withoutTracking((string) ($parts['query'] ?? ''));

        return strtolower((string) $parts['scheme']).'://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '')
            .($path === '/' && $query === '' ? '' : $path).($query === '' ? '' : '?'.$query);
    }

    /** The address without its scheme, a leading www or a closing slash: how it reads on a page. */
    public static function shown(string $value): string
    {
        return rtrim((string) preg_replace('#^https?://(www\.)?#i', '', $value), '/');
    }

    /** The query string without the parameters that only track a visit. */
    public static function withoutTracking(string $query): string
    {
        if ($query === '') {
            return '';
        }

        return implode('&', array_filter(explode('&', $query), fn (string $pair) => $pair !== '' && preg_match(self::TRACKING, explode('=', $pair)[0]) !== 1));
    }

    /** The typed text without surrounding or invisible space. */
    public static function clean(mixed $typed): string
    {
        return trim((string) preg_replace('/[\x{200B}-\x{200D}\x{FEFF}\x{00A0}]/u', ' ', Input::text($typed)));
    }
}
