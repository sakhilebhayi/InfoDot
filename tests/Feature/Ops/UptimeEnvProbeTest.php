<?php

namespace Tests\Feature\Ops;

use Tests\TestCase;

/**
 * Owner, 2026-12-12: the uptime probe twice reported /.env answering 200 on every host at once, then 403 again minutes later. The probe
 * only kept the status code, so a real leak could not be told from a page the host's firewall serves for every address. It now looks at
 * what came back, inside the runner, and reports only yes or no for a real settings line: the body is never printed, kept or uploaded.
 */
class UptimeEnvProbeTest extends TestCase
{
    private function uptime(): string
    {
        return (string) file_get_contents(base_path('.github/workflows/uptime.yml'));
    }

    public function test_a_200_for_env_is_checked_for_real_settings_lines_without_printing_them(): void
    {
        $uptime = $this->uptime();

        $this->assertStringContainsString("grep -qE '^(APP_KEY|APP_ENV|DB_PASSWORD|DB_USERNAME|MAIL_PASSWORD)='", $uptime);
        $this->assertStringContainsString('served /.env with 200 and it holds settings lines: exposure', $uptime);
        $this->assertStringContainsString('rm -f "$body"', $uptime);
        // The body goes to a private temporary file, never to the log or the summary.
        $this->assertStringContainsString('body="$(mktemp)"', $uptime);
        $this->assertDoesNotMatchRegularExpression('/(cat|head|tail|less|more|echo)\s+"?\$body"?/', $uptime);
        $this->assertDoesNotMatchRegularExpression('/upload-artifact/', $uptime);
        $this->assertStringNotContainsString('set -x', $uptime);
    }

    public function test_a_200_page_without_settings_is_a_warning_with_its_type_and_size(): void
    {
        $uptime = $this->uptime();

        $this->assertStringContainsString('::warning::$h answered /.env with 200 but no settings lines', $uptime);
        $this->assertStringContainsString("-w '%{http_code} %{content_type} %{size_download}'", $uptime);
    }

    public function test_anything_the_probe_cannot_read_still_fails(): void
    {
        // A 200 whose body could not be fetched again is treated as an exposure until someone looks.
        $this->assertStringContainsString('served /.env with 200 and the second read failed: treat as exposure', $this->uptime());
    }
}
