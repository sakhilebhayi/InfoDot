<?php

namespace App\Support;

/**
 * The address of a static file in public/ with a fingerprint of its contents (`?v=` and 12 hex characters). tools/web/dot-ui.htaccess
 * tells browsers to keep these files for a year, so without the fingerprint a changed file (the shared dot-ui stylesheet, say) kept
 * showing its old version beside a new page until a hard refresh. Each file is read once per process.
 */
class VersionedAsset
{
    /** @var array<string, string> */
    private static array $fingerprints = [];

    public static function url(string $path): string
    {
        $path = ltrim($path, '/');

        if (! array_key_exists($path, self::$fingerprints)) {
            $file = public_path($path);
            self::$fingerprints[$path] = is_file($file) ? substr((string) hash_file('sha256', $file), 0, 12) : '';
        }

        return asset($path).(self::$fingerprints[$path] !== '' ? '?v='.self::$fingerprints[$path] : '');
    }
}
