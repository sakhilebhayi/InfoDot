<?php

namespace Tests\Support;

/**
 * The source of InfoDot's design system as one text. Since refactoring 2k, resources/css/infodot.css only imports its
 * sections from resources/css/infodot/, so a test that reads the stylesheet for a rule reads the sections it imports,
 * joined in import order: exactly the text the single file held.
 */
final class InfodotCss
{
    public static function source(): string
    {
        $entry = (string) file_get_contents(resource_path('css/infodot.css'));
        preg_match_all("#^@import '\\./(infodot/[^']+\\.css)';$#m", $entry, $imports);

        return implode('', array_map(
            static fn (string $part): string => (string) file_get_contents(resource_path('css/'.$part)),
            $imports[1],
        ));
    }
}
