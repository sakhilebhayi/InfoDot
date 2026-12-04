<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Times every request: how long the framework took to start, how long the database took and how many queries ran, how much memory was used, and
 * the total. Slow requests (and one in `perf.sample` of the others) are logged to the `perf` channel; the numbers go back in a Server-Timing
 * header only for someone who holds PERF_KEY (or when PERF_SERVER_TIMING is on). Nothing about the person or the address is kept.
 */
class RequestTiming
{
    /** @var array{db_ms: float, queries: int, start: float, boot_ms: float} */
    private array $m = ['db_ms' => 0.0, 'queries' => 0, 'start' => 0.0, 'boot_ms' => 0.0];

    public function handle(Request $request, Closure $next): Response
    {
        $now = microtime(true);
        $this->m['start'] = defined('LARAVEL_START') ? (float) LARAVEL_START : $now;
        $this->m['boot_ms'] = max(0.0, ($now - $this->m['start']) * 1000);

        try {
            DB::listen(function ($query) {
                $this->m['db_ms'] += (float) $query->time;
                $this->m['queries']++;
            });
        } catch (\Throwable) {
            // measuring must never be the reason a page fails (the database may be unreachable or replaced in a test)
        }

        $response = $next($request);

        if ($this->mayShow($request)) {
            $total = (microtime(true) - $this->m['start']) * 1000;
            $response->headers->set('Server-Timing', sprintf(
                'boot;dur=%.0f, db;dur=%.0f;desc="%d queries", total;dur=%.0f',
                $this->m['boot_ms'], $this->m['db_ms'], $this->m['queries'], $total
            ));
        }

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! config('perf.log') || $request->isMethod('OPTIONS')) {
            return;
        }

        $total = (microtime(true) - $this->m['start']) * 1000;

        if ($total < (int) config('perf.slow_ms') && random_int(1, (int) config('perf.sample', 20)) !== 1) {
            return;
        }

        try {
            Log::channel('perf')->info('req '.json_encode([
                'route' => $request->route()?->getName() ?? ($request->route() ? 'unnamed:'.$request->route()->uri() : 'none'),
                'method' => $request->method(),
                'status' => $response->getStatusCode(),
                'ms' => (int) round($total),
                'boot_ms' => (int) round($this->m['boot_ms']),
                'db_ms' => (int) round($this->m['db_ms']),
                'queries' => $this->m['queries'],
                'mem_mb' => (int) round(memory_get_peak_usage(true) / 1048576),
                'guest' => $request->user() === null,
            ]));
        } catch (\Throwable) {
            // measuring must never be the reason a page fails
        }
    }

    private function mayShow(Request $request): bool
    {
        if (config('perf.server_timing')) {
            return true;
        }

        $key = (string) config('perf.key', '');

        return $key !== '' && hash_equals($key, (string) $request->headers->get('X-Perf-Key', ''));
    }
}
