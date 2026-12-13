<?php

namespace Tests\Feature;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Owner's writing rule: no em or en dashes in anything a person reads. This scans every view for a long dash outside Blade comments
 * and CSS comments. The one exception is the separator that splits a category label into its name and description before display
 * (`Str::before($label, ' — ')`): it is never shown.
 */
class NoLongDashViewsTest extends TestCase
{
    public function test_no_view_shows_a_long_dash(): void
    {
        $found = [];

        foreach ((new Finder)->files()->in(resource_path('views'))->name(['*.php', '*.css']) as $file) {
            $text = (string) preg_replace(['/\{\{--.*?--\}\}/s', '#/\*.*?\*/#s'], '', $file->getContents());
            $text = str_replace(["Str::before(\$label, ' — ')", "Str::after(\$label, ' — ')"], '', $text);

            foreach (preg_split('/\R/', $text) ?: [] as $n => $line) {
                if (preg_match('/[\x{2013}\x{2014}]/u', $line)) {
                    $found[] = $file->getRelativePathname().': '.trim(mb_substr($line, 0, 120));
                }
            }
        }

        $this->assertSame([], $found, "Long dashes in views:\n".implode("\n", $found));
    }
}
