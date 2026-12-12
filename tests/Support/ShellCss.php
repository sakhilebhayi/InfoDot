<?php

namespace Tests\Support;

/**
 * The source of resources/css/shell.css (the shared Dot header on InfoDot) as one text. Since refactoring 4k the file
 * only imports its sections from resources/css/shell/, so a test that reads it for a rule reads the sections it
 * imports, joined in import order: exactly the text the single file held. Before the split it is the file itself.
 */
final class ShellCss
{
    public static function source(): string
    {
        $entry = (string) file_get_contents(resource_path('css/shell.css'));
        preg_match_all("#^@import '\\./(shell/[^']+\\.css)';$#m", $entry, $imports);

        if ($imports[1] === []) {
            return $entry;
        }

        return implode('', array_map(
            static fn (string $part): string => (string) file_get_contents(resource_path('css/'.$part)),
            $imports[1],
        ));
    }
}
