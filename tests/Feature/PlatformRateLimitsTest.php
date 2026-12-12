<?php

namespace Tests\Feature;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * The four platform reads are limited per platform once the caller proves its secret, and per address otherwise: a wrong secret and a
 * platform named only in the query (where the Connect reads do not look) both fall back to the address. Values recorded before the
 * limits shared one helper (refactoring Phase 2c).
 */
class PlatformRateLimitsTest extends TestCase
{
    /** @return array{0: string, 1: int} */
    private function limit(string $name, string $case): array
    {
        config(['ecosystem.service_secrets.hr' => 'test-secret-hr', 'ecosystem.service_secrets_next.hr' => '']);
        $server = match ($case) {
            'proved' => ['HTTP_AUTHORIZATION' => 'Bearer test-secret-hr', 'HTTP_X_DOT_PLATFORM' => 'hr'],
            'wrong' => ['HTTP_AUTHORIZATION' => 'Bearer nope', 'HTTP_X_DOT_PLATFORM' => 'hr'],
            'query' => ['HTTP_AUTHORIZATION' => 'Bearer test-secret-hr'],
            default => [],
        };
        $request = Request::create($case === 'query' ? '/x?platform=hr' : '/x', 'GET', [], [], [], $server + ['REMOTE_ADDR' => '203.0.113.9']);
        $limit = (RateLimiter::limiter($name))($request);
        $this->assertInstanceOf(Limit::class, $limit);

        return [$limit->key, $limit->maxAttempts];
    }

    public function test_the_company_platforms_read_takes_the_platform_from_the_query_or_the_header(): void
    {
        $this->assertSame(['platform:hr', 600], $this->limit('platform-companies', 'proved'));
        $this->assertSame(['platform:hr', 600], $this->limit('platform-companies', 'query'));
        $this->assertSame(['unproven:203.0.113.9', 30], $this->limit('platform-companies', 'wrong'));
        $this->assertSame(['unproven:203.0.113.9', 30], $this->limit('platform-companies', 'plain'));
    }

    public function test_the_connect_reads_take_the_platform_from_the_header_only(): void
    {
        foreach (['connect-registry' => 120, 'connect-context' => 1200, 'connect-token' => 600] as $name => $perMinute) {
            $this->assertSame([$name.':hr', $perMinute], $this->limit($name, 'proved'), $name);
            $this->assertSame([$name.'-unproven:203.0.113.9', 20], $this->limit($name, 'query'), $name);
            $this->assertSame([$name.'-unproven:203.0.113.9', 20], $this->limit($name, 'wrong'), $name);
            $this->assertSame([$name.'-unproven:203.0.113.9', 20], $this->limit($name, 'plain'), $name);
        }
    }
}
