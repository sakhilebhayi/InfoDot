<?php

namespace Tests\Feature\Perf;

use App\Console\Commands\PerfSummary;
use Tests\TestCase;

class RequestTimingTest extends TestCase
{
    public function test_no_timing_header_without_the_key(): void
    {
        config(['perf.server_timing' => false, 'perf.key' => 'secret-key']);

        $this->get('/help')->assertHeaderMissing('Server-Timing');
        $this->get('/help', ['X-Perf-Key' => 'wrong'])->assertHeaderMissing('Server-Timing');
    }

    public function test_timing_header_with_the_key(): void
    {
        config(['perf.key' => 'secret-key']);

        $r = $this->get('/help', ['X-Perf-Key' => 'secret-key']);
        $r->assertHeader('Server-Timing');
        $this->assertMatchesRegularExpression('/boot;dur=\d+, db;dur=\d+;desc="\d+ queries", total;dur=\d+/', $r->headers->get('Server-Timing'));
    }

    public function test_percentiles(): void
    {
        $this->assertSame(50, PerfSummary::pct([10, 20, 30, 40, 50, 60, 70, 80, 90, 100], 50));
        $this->assertSame(100, PerfSummary::pct([10, 20, 30, 40, 50, 60, 70, 80, 90, 100], 95));
        $this->assertSame(7, PerfSummary::pct([7], 95));
    }

    public function test_summary_reads_the_log(): void
    {
        $file = storage_path('logs/perf-2099-01-01.log');
        file_put_contents($file, '[2099-01-01 00:00:00] testing.INFO: req '.json_encode(['route' => 'help', 'method' => 'GET', 'status' => 200, 'ms' => 120, 'boot_ms' => 30, 'db_ms' => 10, 'queries' => 4, 'mem_mb' => 20, 'guest' => true])."\n");

        try {
            $this->artisan('perf:summary', ['--days' => 3650])->expectsOutputToContain('GET help')->assertSuccessful();
        } finally {
            @unlink($file);
        }
    }
}
