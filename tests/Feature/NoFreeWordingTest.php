<?php

namespace Tests\Feature;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Owner, 2026-12-12: no page says "free". Prices are not talked about; an unpriced platform says that no price has been set and
 * nothing is charged, a licence is "included", a booking time is "available". Class names, data attributes, array keys and
 * Blade comments are not words a person reads, so they are ignored. "Free State" is the province.
 */
class NoFreeWordingTest extends TestCase
{
    public function test_no_view_shows_the_word_free(): void
    {
        $found = [];
        foreach ((new Finder)->files()->in(resource_path('views'))->name('*.blade.php')->notPath('vendor/jetstream') as $file) {
            $text = preg_replace('/\{\{--.*?--\}\}/s', '', $file->getContents());
            foreach (preg_split('/\R/', (string) $text) as $i => $line) {
                if (preg_match('/(?<![\w\'"$-])free(?![\w\'"-])/i', $line) && ! preg_match('/Free State/', $line)) {
                    $found[] = $file->getRelativePathname().':'.($i + 1).': '.trim($line);
                }
            }
        }

        $this->assertSame([], $found, "A view still says \"free\":\n".implode("\n", $found));
    }
}
