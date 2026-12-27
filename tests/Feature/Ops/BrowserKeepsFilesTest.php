<?php

namespace Tests\Feature\Ops;

use App\Support\VersionedAsset;
use Tests\TestCase;

/**
 * Returning visitors keep the files they already have. The rules live in two .htaccess files, and are only safe while every
 * file kept for a year has a fingerprint of its contents in its address.
 */
class BrowserKeepsFilesTest extends TestCase
{
    public function test_the_release_puts_the_rule_beside_the_built_files_and_stops_on_a_name_without_a_fingerprint(): void
    {
        $deploy = (string) file_get_contents(base_path('.github/workflows/deploy.yml'));
        $rule = (string) file_get_contents(base_path('tools/web/build-assets.htaccess'));

        $check = strpos($deploy, 'built files without a fingerprint in the name');
        $copy = strpos($deploy, 'cp tools/web/build-assets.htaccess public/build/assets/.htaccess');
        $upload = strpos($deploy, 'public/build.incoming/"');

        $this->assertNotFalse($check);
        $this->assertNotFalse($copy);
        $this->assertNotFalse($upload);
        $this->assertTrue($check < $copy && $copy < $upload, 'names checked, rule added, then the upload');
        $this->assertStringContainsString('Header set Cache-Control "public, max-age=31536000, immutable"', $rule);
        $this->assertDoesNotMatchRegularExpression('/^\s*Header always/m', $rule, 'a missing file is never remembered as missing');
    }

    public function test_the_shared_header_files_are_kept_for_a_year_only_with_their_fingerprint(): void
    {
        $deploy = (string) file_get_contents(base_path('.github/workflows/deploy.yml'));
        $rule = (string) file_get_contents(base_path('tools/web/dot-ui.htaccess'));

        $mirror = strpos($deploy, 'rsync -a --delete public/dot-ui/ "$DOTUI/"');
        $copy = strpos($deploy, 'cp -f tools/web/dot-ui.htaccess "$DOTUI/.htaccess"');
        $open = strpos($deploy, '$PHP artisan up'."\n");
        $this->assertNotFalse($mirror);
        $this->assertNotFalse($copy);
        $this->assertNotFalse($open);
        $this->assertTrue($mirror < $copy && $copy < $open, 'files in place, then the rule, before visitors return');

        $this->assertSame(1, preg_match('/immutable" "expr=%\{QUERY_STRING\} =~ m#(.+?)#"/', $rule, $m));
        $this->assertDoesNotMatchRegularExpression('/^\s*Header always/m', $rule);

        foreach (['dot-ui/css/dot-ui.min.css', 'dot-ui/js/dot-ui-core.min.js'] as $file) {
            $query = (string) parse_url(VersionedAsset::url($file), PHP_URL_QUERY);
            $this->assertMatchesRegularExpression('#'.$m[1].'#', $query, "$file is linked with the fingerprint the rule looks for");
        }
        $this->assertDoesNotMatchRegularExpression('#'.$m[1].'#', '');
    }
}
