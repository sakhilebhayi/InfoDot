<?php

namespace Tests\Support;

/**
 * The homepage view's source as one text. Since refactoring 4m, resources/views/welcome.blade.php includes each
 * section from resources/views/partials/home/, so a test that reads the view for something it contains reads the page
 * with each of those partials put back where it is included. Before the split it is the file itself.
 */
final class HomepageSource
{
    public static function source(): string
    {
        $page = (string) file_get_contents(resource_path('views/welcome.blade.php'));

        return (string) preg_replace_callback(
            "#@include\\('partials\\.home\\.([a-z-]+)'\\)#",
            static fn (array $m): string => (string) file_get_contents(resource_path('views/partials/home/'.$m[1].'.blade.php')),
            $page,
        );
    }
}
