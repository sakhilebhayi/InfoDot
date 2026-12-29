<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * The picture a chat or a feed shows when an InfoDot link is passed on. One file, one partial, and the deploy has to copy
 * the file to the web root or the address answers "not found" on the live site.
 */
class ShareImageTest extends TestCase
{
    use RefreshDatabase;

    private const FILE = 'infodot-share.jpg';

    public function test_the_file_is_a_picture_of_the_stated_size_and_light_enough_for_a_chat(): void
    {
        $info = getimagesize(public_path(self::FILE));

        $this->assertNotFalse($info);
        $this->assertSame([1200, 630, IMAGETYPE_JPEG], [$info[0], $info[1], $info[2]]);
        $this->assertLessThan(300 * 1024, filesize(public_path(self::FILE)));
    }

    public function test_the_deploy_copies_the_file_to_the_web_root(): void
    {
        $this->assertMatchesRegularExpression(
            '/for F in [^;]*\b'.preg_quote(self::FILE, '/').'\b[^;]*; do/',
            (string) file_get_contents(base_path('.github/workflows/deploy.yml')),
        );
    }

    public function test_the_public_pages_people_pass_on_carry_the_picture_once(): void
    {
        foreach (['/', '/about', '/faqs', '/businesses', '/login', '/register'] as $path) {
            $html = (string) $this->get($path)->assertOk()->getContent();

            $this->assertSame(1, substr_count($html, 'property="og:image"'), $path);
            $this->assertStringContainsString('<meta property="og:image" content="'.url(self::FILE).'">', $html, $path);
            $this->assertStringContainsString("content=\"InfoDot: Our biggest WHY is because you're struggling at doing business\"", $html, $path);
            $this->assertSame(1, substr_count($html, 'name="twitter:card"'), $path);
            $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $html, $path);
            $this->assertSame(1, substr_count($html, 'property="og:title"'), $path);
        }
    }

    public function test_an_address_that_carries_a_token_is_not_repeated_in_the_share_tags(): void
    {
        $html = (string) $this->get('/reset-password/SECRET-TOKEN')->assertOk()->getContent();

        $this->assertStringContainsString('property="og:image"', $html);
        $this->assertStringNotContainsString('property="og:url"', $html);
    }

    public function test_only_the_shared_partial_names_the_file(): void
    {
        foreach ((new Finder)->files()->in(resource_path('views'))->name('*.blade.php') as $file) {
            if ($file->getRelativePathname() !== 'partials/share-image.blade.php') {
                $this->assertStringNotContainsString(self::FILE, $file->getContents(), $file->getRelativePathname());
            }
        }
    }
}
