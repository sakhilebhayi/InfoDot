<?php

namespace Tests\Feature\Connect;

use Tests\TestCase;

/** The dot-ui pattern for the Dot Connect platform package: one source here, copied by sync.sh, guarded by a manifest. */
class ConnectPackageSyncTest extends TestCase
{
    private string $repo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repo = sys_get_temp_dir().'/dotconnect-sync-'.bin2hex(random_bytes(4));
        mkdir($this->repo.'/bootstrap', 0777, true);
        file_put_contents($this->repo.'/composer.json', json_encode(['name' => 'x/y', 'autoload' => ['psr-4' => ['App\\' => 'app/']]]));
        file_put_contents($this->repo.'/bootstrap/providers.php', "<?php\n\nreturn [\n    App\\Providers\\AppServiceProvider::class,\n];\n");
        file_put_contents($this->repo.'/phpunit.xml', "<phpunit>\n    <testsuites>\n        <testsuite name=\"Feature\"><directory>tests/Feature</directory></testsuite>\n    </testsuites>\n</phpunit>\n");
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->repo));
        parent::tearDown();
    }

    private function sync(): string
    {
        exec(escapeshellarg(base_path('packages/dot-connect/sync.sh')).' '.escapeshellarg($this->repo).' 2>&1', $out, $code);
        $this->assertSame(0, $code, implode("\n", $out));

        return implode("\n", $out);
    }

    public function test_sync_copies_the_package_and_writes_version_manifest_and_drift_test(): void
    {
        $this->sync();

        $this->assertFileExists($this->repo.'/packages/dot-connect/src/Jwt/PassVerifier.php');
        $this->assertFileExists($this->repo.'/tests/Feature/DotConnectDriftTest.php');
        $this->assertFileDoesNotExist($this->repo.'/packages/dot-connect/sync.sh');
        $this->assertFileDoesNotExist($this->repo.'/packages/dot-connect/sync/DotConnectDriftTest.php');

        $version = explode("\n", trim(file_get_contents($this->repo.'/packages/dot-connect/VERSION')));
        $this->assertSame(trim(file_get_contents(base_path('packages/dot-connect/VERSION'))), $version[1]);

        // The manifest verifies with the system tool.
        exec('cd '.escapeshellarg($this->repo.'/packages/dot-connect').' && shasum -a 256 -c MANIFEST.sha256 2>&1', $out, $code);
        $this->assertSame(0, $code, implode("\n", $out));
    }

    public function test_sync_adds_the_host_wiring_once_and_rerunning_changes_nothing(): void
    {
        $this->sync();
        $first = [file_get_contents($this->repo.'/composer.json'), file_get_contents($this->repo.'/bootstrap/providers.php'), file_get_contents($this->repo.'/phpunit.xml')];
        $this->sync();
        $second = [file_get_contents($this->repo.'/composer.json'), file_get_contents($this->repo.'/bootstrap/providers.php'), file_get_contents($this->repo.'/phpunit.xml')];

        $this->assertSame($first, $second);
        $composer = json_decode($first[0], true);
        $this->assertSame('packages/dot-connect/src/', $composer['autoload']['psr-4']['Dot\\Connect\\']);
        $this->assertSame('app/', $composer['autoload']['psr-4']['App\\'], 'existing mappings survive');
        $this->assertSame(1, substr_count($first[1], 'DotConnectServiceProvider'));
        $this->assertSame(1, substr_count($first[2], 'DotConnect'));
    }

    public function test_sync_finds_psr4_when_the_autoload_block_lists_other_keys_first(): void
    {
        // Dot.Finance's composer.json: "files" before "psr-4" in autoload, and an autoload-dev block of its own.
        file_put_contents($this->repo.'/composer.json', json_encode([
            'name' => 'x/y',
            'autoload' => ['files' => ['app/Support/helpers.php'], 'psr-4' => ['App\\' => 'app/']],
            'autoload-dev' => ['psr-4' => ['Tests\\' => 'tests/']],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $this->sync();

        $composer = json_decode(file_get_contents($this->repo.'/composer.json'), true);
        $this->assertSame('packages/dot-connect/src/', $composer['autoload']['psr-4']['Dot\\Connect\\']);
        $this->assertSame('packages/dot-connect/tests/', $composer['autoload-dev']['psr-4']['Dot\\Connect\\Tests\\']);
        $this->assertSame(['app/Support/helpers.php'], $composer['autoload']['files']);
        $this->assertSame('app/', $composer['autoload']['psr-4']['App\\']);
        $this->assertSame('tests/', $composer['autoload-dev']['psr-4']['Tests\\']);
    }

    public function test_a_hand_edit_in_the_copy_no_longer_matches_the_manifest(): void
    {
        $this->sync();
        file_put_contents($this->repo.'/packages/dot-connect/src/Support/Connect.php', "\n// hand edit", FILE_APPEND);

        exec('cd '.escapeshellarg($this->repo.'/packages/dot-connect').' && shasum -a 256 -c MANIFEST.sha256 2>&1', $out, $code);
        $this->assertNotSame(0, $code);
    }

    public function test_the_packaged_source_has_nothing_that_belongs_to_a_single_platform(): void
    {
        $all = '';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('packages/dot-connect/src'))) as $file) {
            $all .= $file->isFile() ? file_get_contents($file->getPathname()) : '';
        }

        $this->assertStringNotContainsString('App\\Models\\', $all, 'the package knows no platform model');
        $this->assertStringNotContainsString('infodot.co.za/', preg_replace('#https://infodot\.co\.za\'#', '', $all) ?? '', 'no hard-coded provider endpoints');
    }
}
