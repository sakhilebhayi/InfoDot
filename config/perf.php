<?php

/*
|--------------------------------------------------------------------------
| Measuring how fast pages are
|--------------------------------------------------------------------------
| Every request is timed (framework start-up, database time and number of queries, memory). Slow requests, and a sample of the rest, are written
| to storage/logs/perf-*.log; `php artisan perf:summary` turns that into the typical (p50) and slow (p95) time for each page. Nothing about who
| asked is recorded: the page's route name, the method, the status and the numbers.
|
| The timings are also sent back in a `Server-Timing` header, visible in the browser's network tab, only when PERF_SERVER_TIMING=true or when the
| request carries the secret in PERF_KEY (header `X-Perf-Key`). Leave both empty and nobody outside sees them.
*/
return [
    'log' => (bool) env('PERF_LOG', true),
    'slow_ms' => (int) env('PERF_SLOW_MS', 800),
    // Log one request in this many besides the slow ones. Set to 1 to log every request while measuring.
    'sample' => max(1, (int) env('PERF_SAMPLE', 20)),
    'server_timing' => (bool) env('PERF_SERVER_TIMING', false),
    'key' => env('PERF_KEY'),
];
