<?php

namespace App\Support\Branding;

/** The picture a chat shows for a link that leads to a platform's sign-in page: the platform's own, from config/share_pictures.php. */
final class SharePicture
{
    private function __construct(public readonly string $url, public readonly string $alt) {}

    public static function for(string $slug): ?self
    {
        $picture = config('share_pictures.'.$slug);
        $site = config('ecosystem.platforms.'.$slug.'.url');

        if (! is_array($picture) || ! is_string($picture['alt'] ?? null) || ! is_string($site) || ! str_starts_with($site, 'https://')) {
            return null;
        }

        return new self(rtrim($site, '/').'/images/'.($picture['file'] ?? 'share-'.$slug.'.png'), $picture['alt']);
    }
}
