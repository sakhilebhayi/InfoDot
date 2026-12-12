<?php

namespace Tests\Feature;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * The owner's writing rule: no long dashes (em or en) in anything people read. NoLongDashViewsTest covers the views; this covers
 * every string written in app/ (messages, labels, notices, console output). Comments are not strings, so they are not read.
 * The one exception is a pattern that matches dashes in documents people upload, which has to name them.
 */
class NoLongDashInAppStringsTest extends TestCase
{
    /** Strings that match dashes in text people give us, rather than show one. */
    private const PATTERNS = ['app/Services/Onboarding/DocumentExtractor.php'];

    public function test_no_string_in_app_has_a_long_dash(): void
    {
        $found = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path()));

        foreach ($files as $file) {
            $path = str_replace(base_path().'/', '', $file->getPathname());
            if ($file->getExtension() !== 'php' || in_array($path, self::PATTERNS, true)) {
                continue;
            }
            foreach (token_get_all((string) file_get_contents($file->getPathname())) as $token) {
                if (is_array($token) && in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true) && preg_match('/[\x{2013}\x{2014}]/u', $token[1]) === 1) {
                    $found[] = $path.':'.$token[2];
                }
            }
        }

        $this->assertSame([], $found, 'Long dashes in strings people read');
    }
}
