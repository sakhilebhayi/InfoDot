<?php

namespace Tests\Feature\Seminars;

use App\Services\Seminars\MeetingLinkCheck;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Refactoring Phase 3e: the redirect cases SeminarLinksTest does not reach, pinned before the redirect rule in
 * MeetingLinkCheck::reach() becomes its own step. Every address resolves to a public one; nothing real is contacted.
 */
class MeetingLinkRedirectGapsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['seminars.link_check.enabled' => true]);
        MeetingLinkCheck::$resolver = fn (string $host) => ['93.184.216.34'];
    }

    protected function tearDown(): void
    {
        MeetingLinkCheck::$resolver = null;
        parent::tearDown();
    }

    /** @param array<string, string> $locations path => where it redirects; any other path answers 200 */
    private function redirects(array $locations): void
    {
        Http::swap(new Factory);
        Http::fake(function (Request $request) use ($locations) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            return isset($locations[$path]) ? Http::response('', 302, ['Location' => $locations[$path]]) : Http::response('', 200);
        });
    }

    /** @return array{status: string, message: string, service: ?string} */
    private function check(string $url): array
    {
        return app(MeetingLinkCheck::class)->check($url);
    }

    public function test_a_redirect_to_a_path_on_the_same_site_is_followed_over_https(): void
    {
        $this->redirects(['/start' => '/room']);

        $this->assertSame('ok', $this->check('https://a.example.test/start')['status']);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://a.example.test/room');
    }

    public function test_a_redirect_to_a_bare_relative_path_is_not_followed(): void
    {
        $this->redirects(['/start' => 'room']);

        $this->assertSame([
            'status' => 'warn',
            'message' => 'The link sent us somewhere we could not follow. If you are sure it is right you can continue.',
            'service' => null,
        ], $this->check('https://a.example.test/start'));
    }

    public function test_a_redirect_written_in_capitals_is_not_followed(): void
    {
        $this->redirects(['/start' => 'HTTPS://b.example.test/x']);

        $this->assertSame('warn', $this->check('https://a.example.test/start')['status']);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'b.example.test'));
    }

    public function test_each_refused_redirect_gives_the_same_words(): void
    {
        foreach (['http://b.example.test/x', 'https://b.example.test:8443/x', 'https://u:p@b.example.test/x', 'https://93.184.216.34/x', 'ftp://b.example.test/x', 'room'] as $target) {
            Cache::flush();
            $this->redirects(['/start' => $target]);

            $this->assertSame('The link sent us somewhere we could not follow. If you are sure it is right you can continue.', $this->check('https://a.example.test/start')['message'], $target);
        }
    }

    public function test_two_hops_are_followed_and_each_is_checked(): void
    {
        $this->redirects(['/start' => 'https://b.example.test/middle', '/middle' => '/end']);

        $this->assertSame('ok', $this->check('https://a.example.test/start')['status']);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://b.example.test/end');
    }
}
