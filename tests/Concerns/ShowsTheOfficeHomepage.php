<?php

namespace Tests\Concerns;

use App\Support\HomepageVersions;

/**
 * For tests written about the digital office homepage: since 2026-12-26 the official account chooses which homepage visitors see,
 * and the story page is the stored choice. These tests keep checking the office page they were written for.
 */
trait ShowsTheOfficeHomepage
{
    protected function setUpShowsTheOfficeHomepage(): void
    {
        HomepageVersions::choose('office', null);
    }
}
