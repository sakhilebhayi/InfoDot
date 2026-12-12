<?php

namespace Tests\Feature\Growth;

use App\Services\Growth\Acquisition;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Refactoring Phase 4g: pins Acquisition::fromCookie at every edge (the age window to the second, each field's limit),
 * so the checks can move into small methods without a visit being read differently.
 */
class AcquisitionCookiePinTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-12 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<string, mixed>|string $value */
    private function read(array|string $value): ?array
    {
        $raw = is_string($value) ? $value : (string) json_encode($value);

        return app(Acquisition::class)->fromCookie(Request::create('/', 'GET', [], [(string) config('acquisition.cookie') => $raw]));
    }

    public function test_a_good_visit_comes_back_exactly_with_its_tags_cut_and_in_the_order_given(): void
    {
        $at = time();

        $this->assertSame(
            ['r' => 'GOOD-CODE', 'u' => ['campaign' => str_repeat('a', 80), 'source' => 'news letter'], 'h' => 'www.google.com', 'p' => '/pricing?x=1', 'at' => $at],
            $this->read(['r' => 'GOOD-CODE', 'u' => ['campaign' => str_repeat('a', 90), 'source' => ' news letter ', 'term' => ''], 'h' => 'www.google.com', 'p' => '/pricing?x=1', 'at' => $at]),
        );
    }

    public function test_the_age_window_is_exact_to_the_second(): void
    {
        $oldest = time() - 30 * 86400;

        $this->assertSame($oldest, $this->read(['at' => $oldest])['at']);
        $this->assertNull($this->read(['at' => $oldest - 1]));
        $this->assertSame(time() + 60, $this->read(['at' => time() + 60])['at']);
        $this->assertNull($this->read(['at' => time() + 61]));
        $this->assertNull($this->read(['at' => (string) time()]));
        $this->assertNull($this->read(['r' => 'GOOD-CODE']));
    }

    public function test_every_field_missing_reads_as_nothing_for_that_field(): void
    {
        $this->assertSame(['r' => null, 'u' => [], 'h' => null, 'p' => null, 'at' => time()], $this->read(['at' => time(), 'u' => 'not a list']));
    }

    public function test_each_field_at_its_limit(): void
    {
        $at = time();

        $this->assertSame('abc', $this->read(['h' => 'abc', 'at' => $at])['h']);
        $this->assertNull($this->read(['h' => 'ab', 'at' => $at])['h']);
        $this->assertSame(str_repeat('a', 120), $this->read(['h' => str_repeat('a', 120), 'at' => $at])['h']);
        $this->assertNull($this->read(['h' => str_repeat('a', 121), 'at' => $at])['h']);
        $this->assertSame('/'.str_repeat('p', 189), $this->read(['p' => '/'.str_repeat('p', 189), 'at' => $at])['p']);
        $this->assertNull($this->read(['p' => '/'.str_repeat('p', 190), 'at' => $at])['p']);
        $this->assertNull($this->read(['p' => 17, 'at' => $at])['p']);
        $this->assertSame('ABCD', $this->read(['r' => 'ABCD', 'at' => $at])['r']);
        $this->assertNull($this->read(['r' => 'ABC', 'at' => $at])['r']);
    }

    public function test_the_raw_cookie_length_limit_and_an_empty_cookie(): void
    {
        $this->assertNull($this->read(''));
        $this->assertNull($this->read(str_pad('{"at":'.time().'}', 1201)));
        $this->assertSame(time(), $this->read(str_pad('{"at":'.time().'}', 1200))['at']);
    }
}
