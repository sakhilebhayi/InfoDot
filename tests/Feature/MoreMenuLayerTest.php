<?php

namespace Tests\Feature;

use PHPUnit\Framework\TestCase;

/**
 * The header's "More" menu shows nested groups flat by forcing their hidden panels to display with !important. Tailwind 4's
 * preflight puts `[hidden] { display: none !important }` in a layer, and a layered !important beats an unlayered one, so the
 * links went missing. The override has to live in the same layer.
 */
class MoreMenuLayerTest extends TestCase
{
    public function test_the_more_menu_override_is_in_the_base_layer(): void
    {
        $css = file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css');

        $this->assertMatchesRegularExpression(
            '/@layer base\s*\{\s*\.dh-more__list \[data-dh-menu\] > \.dh-menu\[hidden\]\s*\{\s*display:\s*block !important;/',
            $css
        );
    }
}
