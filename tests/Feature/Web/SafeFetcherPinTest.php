<?php

namespace Tests\Feature\Web;

use App\Services\Web\FetchFailed;
use App\Services\Web\SafeFetcher;
use App\Services\Web\UnsafeUrl;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Refactoring Phase 4g: pins the current behaviour of App\Services\Web\SafeFetcher, the guard against fetching private or internal
 * addresses. Every refusal's exact wording and the order of the checks are locked, along with how vet() rebuilds the address, what
 * isPublicIp() treats as public, and how get() handles redirects, the redirect limit, the size cap and time limits. No DNS look-up
 * is made: the static resolver is replaced for every test.
 */
class SafeFetcherPinTest extends TestCase
{
    /** @var list<string> */
    private array $lookedUp = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->lookedUp = [];
        SafeFetcher::$resolver = function (string $host): array {
            $this->lookedUp[] = $host;

            return match ($host) {
                'pin.co.za', 'www.pin.co.za', 'next.pin.co.za' => ['203.0.114.10'],
                'nothing.pin.co.za' => [],
                'mixed.pin.co.za' => ['203.0.114.10', '10.0.0.5'],
                'mixed-last.pin.co.za' => ['2606:4700:4700::1111', '203.0.114.10', '127.0.0.1'],
                'both.pin.co.za' => ['2606:4700:4700::1111', '203.0.114.20'],
                'v6only.pin.co.za' => ['2606:4700:4700::1111', '2606:4700:4700::1001'],
                'loop.pin.co.za' => ['127.0.0.1'],
                'linklocal.pin.co.za' => ['169.254.169.254'],
                'cgnat.pin.co.za' => ['100.64.0.1'],
                'ula.pin.co.za' => ['fd00::1'],
                'mapped.pin.co.za' => ['::ffff:192.168.0.1'],
                'garbage.pin.co.za' => ['not-an-ip'],
                'keyed.pin.co.za' => ['a' => '203.0.114.30'],
                'xn--bcher-kva.de' => ['203.0.114.40'],
                default => ['203.0.114.99'],
            };
        };
        $this->swap(Factory::class, new Factory);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        SafeFetcher::$resolver = null;
        parent::tearDown();
    }

    private function refusal(string $url): string
    {
        try {
            (new SafeFetcher)->vet($url);
        } catch (UnsafeUrl $e) {
            return $e->getMessage();
        }

        $this->fail('vet() accepted '.$url);
    }

    private function failure(SafeFetcher $fetcher, string $url): FetchFailed
    {
        try {
            $fetcher->get($url);
        } catch (FetchFailed $e) {
            return $e;
        }

        $this->fail('get() did not fail for '.$url);
    }

    // vet(): refusals, in the order the checks run

    public function test_vet_refuses_an_address_over_2048_characters_but_takes_one_of_exactly_2048(): void
    {
        $base = 'https://pin.co.za/';
        $this->assertSame('That is not a web address.', $this->refusal($base.str_repeat('a', 2049 - strlen($base))));
        $this->assertSame(2048, strlen($ok = $base.str_repeat('a', 2048 - strlen($base))));
        $this->assertSame($ok, (new SafeFetcher)->vet($ok)['url']);
        $this->assertSame($ok, (new SafeFetcher)->vet('  '.$ok.'  ')['url'], 'the length is measured after trimming');
    }

    public function test_vet_refuses_an_address_with_no_scheme_or_no_host(): void
    {
        $this->assertSame('That is not a web address.', $this->refusal('pin.co.za/about'));
        $this->assertSame('That is not a web address.', $this->refusal('//pin.co.za/about'));
        $this->assertSame('That is not a web address.', $this->refusal('https:///about'));
        $this->assertSame('That is not a web address.', $this->refusal('mailto:someone@pin.co.za'));
        $this->assertSame('That is not a web address.', $this->refusal(''));
        $this->assertSame('That is not a web address.', $this->refusal('http://pin.co.za:65536/'), 'an out of range port makes parse_url fail');
    }

    public function test_vet_refuses_schemes_other_than_http_and_https_before_anything_else(): void
    {
        $this->assertSame('Only http and https addresses can be read.', $this->refusal('ftp://pin.co.za/'));
        $this->assertSame('Only http and https addresses can be read.', $this->refusal('file://pin.co.za/etc/passwd'));
        $this->assertSame('Only http and https addresses can be read.', $this->refusal('gopher://user:pw@127.0.0.1:70/'), 'scheme is checked before credentials, port and host');
        $this->assertSame([], $this->lookedUp);
        $this->assertSame('https', (new SafeFetcher)->vet('HTTPS://pin.co.za/')['scheme'], 'the scheme is lower-cased');
    }

    public function test_vet_refuses_a_user_or_password_before_the_port_and_host(): void
    {
        $this->assertSame('An address with a name or password in it cannot be read.', $this->refusal('https://user:pass@pin.co.za/'));
        $this->assertSame('An address with a name or password in it cannot be read.', $this->refusal('https://user@pin.co.za/'));
        $this->assertSame('An address with a name or password in it cannot be read.', $this->refusal('https://:pass@pin.co.za/'));
        $this->assertSame('An address with a name or password in it cannot be read.', $this->refusal('https://user@127.0.0.1:8080/'));
    }

    public function test_vet_refuses_a_port_other_than_80_or_443_before_the_host(): void
    {
        $this->assertSame('Only the usual web ports can be read.', $this->refusal('https://pin.co.za:8443/'));
        $this->assertSame('Only the usual web ports can be read.', $this->refusal('http://pin.co.za:22/'));
        $this->assertSame('Only the usual web ports can be read.', $this->refusal('http://pin.co.za:0/'));
        $this->assertSame('Only the usual web ports can be read.', $this->refusal('http://localhost:6379/'), 'port is checked before the host name');
        $this->assertSame([], $this->lookedUp);
    }

    public function test_vet_takes_the_usual_ports_and_keeps_an_explicit_port_in_the_rebuilt_url(): void
    {
        $v = (new SafeFetcher)->vet('http://pin.co.za/');
        $this->assertSame(80, $v['port']);
        $this->assertSame('http://pin.co.za/', $v['url']);

        $v = (new SafeFetcher)->vet('https://pin.co.za/');
        $this->assertSame(443, $v['port']);
        $this->assertSame('https://pin.co.za/', $v['url']);

        $v = (new SafeFetcher)->vet('https://pin.co.za:443/a');
        $this->assertSame(443, $v['port']);
        $this->assertSame('https://pin.co.za:443/a', $v['url'], 'an explicit :443 is kept');

        $v = (new SafeFetcher)->vet('http://pin.co.za:80/a');
        $this->assertSame('http://pin.co.za:80/a', $v['url']);
    }

    public function test_vet_does_not_tie_the_port_to_the_scheme(): void
    {
        $v = (new SafeFetcher)->vet('https://pin.co.za:80/');
        $this->assertSame(['host' => 'pin.co.za', 'port' => 80, 'scheme' => 'https', 'ip' => '203.0.114.10', 'url' => 'https://pin.co.za:80/'], $v);

        $v = (new SafeFetcher)->vet('http://pin.co.za:443/');
        $this->assertSame(443, $v['port']);
        $this->assertSame('http', $v['scheme']);
    }

    public function test_vet_refuses_a_host_that_resolves_to_nothing(): void
    {
        $this->assertSame('We could not find that site.', $this->refusal('https://nothing.pin.co.za/'));
        $this->assertSame(['nothing.pin.co.za'], $this->lookedUp);
    }

    public function test_vet_refuses_a_host_where_any_resolved_address_is_private(): void
    {
        $this->assertSame('That address points inside a private or reserved network.', $this->refusal('https://mixed.pin.co.za/'));
        $this->assertSame('That address points inside a private or reserved network.', $this->refusal('https://mixed-last.pin.co.za/'));
        $this->assertSame('That address points inside a private or reserved network.', $this->refusal('https://garbage.pin.co.za/'), 'a resolver answer that is not an IP counts as not public');
    }

    public static function privateHosts(): array
    {
        return [
            'name to loopback' => ['https://loop.pin.co.za/'],
            'name to link-local' => ['https://linklocal.pin.co.za/'],
            'name to carrier-grade NAT' => ['https://cgnat.pin.co.za/'],
            'name to IPv6 unique-local' => ['https://ula.pin.co.za/'],
            'name to IPv4-mapped private' => ['https://mapped.pin.co.za/'],
            'IPv4 loopback literal' => ['http://127.0.0.1/'],
            'IPv4 link-local literal' => ['http://169.254.169.254/latest/meta-data/'],
            'carrier-grade NAT literal' => ['http://100.64.0.1/'],
            'IPv6 loopback literal' => ['http://[::1]/'],
            'IPv6 unique-local literal' => ['http://[fd00::1]/'],
            'IPv6 link-local literal' => ['http://[fe80::1]/'],
            'IPv4-mapped loopback literal' => ['http://[::ffff:127.0.0.1]/'],
            'IPv4-mapped hex literal' => ['http://[::ffff:7f00:1]/'],
            'unspecified literal' => ['http://0.0.0.0/'],
        ];
    }

    #[DataProvider('privateHosts')]
    public function test_vet_refuses_private_and_reserved_addresses_by_name_or_literal(string $url): void
    {
        $this->assertSame('That address points inside a private or reserved network.', $this->refusal($url));
    }

    public function test_an_ip_literal_is_not_looked_up(): void
    {
        $v = (new SafeFetcher)->vet('http://8.8.8.8/x');
        $this->assertSame('8.8.8.8', $v['ip']);
        $this->assertSame('http://8.8.8.8/x', $v['url']);
        $this->assertSame([], $this->lookedUp);
    }

    // vet(): how the address is rebuilt

    public function test_vet_drops_a_trailing_dot_and_lower_cases_the_host(): void
    {
        $v = (new SafeFetcher)->vet('https://WWW.Pin.CO.ZA./About?Q=1');
        $this->assertSame('www.pin.co.za', $v['host']);
        $this->assertSame('https://www.pin.co.za/About?Q=1', $v['url'], 'path and query keep their case');
        $this->assertSame(['www.pin.co.za'], $this->lookedUp, 'the normalised host is what is looked up');

        $this->assertSame('pin.co.za', (new SafeFetcher)->vet('https://pin.co.za.../')['host'], 'every trailing dot is dropped');
    }

    public function test_vet_rebuilds_an_ipv6_literal_with_brackets(): void
    {
        $v = (new SafeFetcher)->vet('https://[2606:4700:4700::1111]:443/dns?x=1');
        $this->assertSame('2606:4700:4700::1111', $v['host']);
        $this->assertSame('2606:4700:4700::1111', $v['ip']);
        $this->assertSame('https://[2606:4700:4700::1111]:443/dns?x=1', $v['url']);

        $v = (new SafeFetcher)->vet('http://[2606:4700:4700::ABCD]');
        $this->assertSame('2606:4700:4700::abcd', $v['host'], 'an IPv6 literal is lower-cased');
        $this->assertSame('http://[2606:4700:4700::abcd]/', $v['url']);
    }

    public function test_vet_prefers_ipv4_when_both_are_returned_and_otherwise_takes_the_first(): void
    {
        $this->assertSame('203.0.114.20', (new SafeFetcher)->vet('https://both.pin.co.za/')['ip']);
        $this->assertSame('2606:4700:4700::1111', (new SafeFetcher)->vet('https://v6only.pin.co.za/')['ip']);
        $this->assertSame('203.0.114.30', (new SafeFetcher)->vet('https://keyed.pin.co.za/')['ip'], 'resolver keys are discarded');
    }

    public function test_vet_makes_an_empty_path_a_slash_drops_the_fragment_and_keeps_the_query(): void
    {
        $this->assertSame('https://pin.co.za/', (new SafeFetcher)->vet('https://pin.co.za')['url']);
        $this->assertSame('https://pin.co.za/', (new SafeFetcher)->vet('https://pin.co.za#top')['url']);
        $this->assertSame('https://pin.co.za/a/b?x=1&y=two', (new SafeFetcher)->vet('https://pin.co.za/a/b?x=1&y=two#frag')['url']);
        $this->assertSame('https://pin.co.za/?q=1', (new SafeFetcher)->vet('https://pin.co.za?q=1')['url']);
        $this->assertSame('https://pin.co.za/?', (new SafeFetcher)->vet('https://pin.co.za/?')['url'], 'an empty query keeps its question mark');
    }

    // normaliseHost(), driven through vet()

    public static function hostRefusals(): array
    {
        return [
            'only dots' => ['https://./', 'That is not a web address.'],
            'decimal ip' => ['http://2130706433/', 'That is not a web address.'],
            'hex ip' => ['http://0x7f000001/', 'That is not a web address.'],
            'octal ip' => ['http://0177.0.0.1/', 'That is not a web address.'],
            'zero padded ip' => ['http://127.000.000.001/', 'That is not a web address.'],
            'short ip' => ['http://127.1/', 'That is not a web address.'],
            'single label' => ['http://intranet/', 'That is not a web address.'],
            'underscore' => ['http://my_site.co.za/', 'That is not a web address.'],
            'leading hyphen' => ['http://-pin.co.za/', 'That is not a web address.'],
            'label over 63' => ['http://'.str_repeat('a', 64).'.co.za/', 'That is not a web address.'],
            'host over 253' => ['http://'.implode('.', array_fill(0, 5, str_repeat('g', 60))).'.za/', 'That is not a web address.'],
            'ipv6 zone id' => ['http://[fe80::1%25eth0]/', 'That is not a web address.'],
            'bare localhost fails the dotted-name rule first' => ['http://localhost/', 'That is not a web address.'],
            'sub of localhost' => ['http://app.localhost/', 'That address is not on the public internet.'],
            'dot local' => ['http://printer.local/', 'That address is not on the public internet.'],
            'localdomain' => ['http://box.localdomain/', 'That address is not on the public internet.'],
            'internal' => ['http://db.internal/', 'That address is not on the public internet.'],
            'lan' => ['http://nas.lan/', 'That address is not on the public internet.'],
            'home' => ['http://router.home/', 'That address is not on the public internet.'],
            'corp' => ['http://wiki.corp/', 'That address is not on the public internet.'],
            'intranet suffix' => ['http://portal.intranet/', 'That address is not on the public internet.'],
            'test' => ['http://app.test/', 'That address is not on the public internet.'],
            'example' => ['http://www.example/', 'That address is not on the public internet.'],
            'invalid' => ['http://x.invalid/', 'That address is not on the public internet.'],
            'onion' => ['http://abc.onion/', 'That address is not on the public internet.'],
            'uppercase reserved with trailing dot' => ['http://Printer.LOCAL./', 'That address is not on the public internet.'],
        ];
    }

    #[DataProvider('hostRefusals')]
    public function test_vet_refuses_host_names_that_are_not_real_public_names(string $url, string $message): void
    {
        $this->assertSame($message, $this->refusal($url));
        $this->assertSame([], $this->lookedUp, 'a refused name is never looked up');
    }

    public function test_reserved_words_only_match_whole_labels(): void
    {
        $this->assertSame('mylocal.co.za', (new SafeFetcher)->vet('https://mylocal.co.za/')['host']);
        $this->assertSame('local.co.za', (new SafeFetcher)->vet('https://local.co.za/')['host']);
        $this->assertSame('example.com', (new SafeFetcher)->vet('https://example.com/')['host']);
    }

    public function test_an_international_name_is_converted_to_its_ascii_form(): void
    {
        $v = (new SafeFetcher)->vet('https://Bücher.de/katalog');
        $this->assertSame('xn--bcher-kva.de', $v['host']);
        $this->assertSame('203.0.114.40', $v['ip']);
        $this->assertSame('https://xn--bcher-kva.de/katalog', $v['url']);
        $this->assertSame(['xn--bcher-kva.de'], $this->lookedUp);
    }

    // isPublicIp()

    public static function addresses(): array
    {
        return [
            '8.8.8.8' => ['8.8.8.8', true],
            '1.1.1.1' => ['1.1.1.1', true],
            '203.0.114.10 just past TEST-NET-3' => ['203.0.114.10', true],
            '100.63.255.255 just below CGNAT' => ['100.63.255.255', true],
            '100.128.0.0 just above CGNAT' => ['100.128.0.0', true],
            '172.15.255.255 just below 172.16/12' => ['172.15.255.255', true],
            '172.32.0.0 just above 172.16/12' => ['172.32.0.0', true],
            '198.20.0.0 just past benchmarking' => ['198.20.0.0', true],
            '223.255.255.255 last before multicast' => ['223.255.255.255', true],
            '0.0.0.0' => ['0.0.0.0', false],
            '0.1.2.3 this network' => ['0.1.2.3', false],
            '10.0.0.1' => ['10.0.0.1', false],
            '100.64.0.1 CGNAT' => ['100.64.0.1', false],
            '100.127.255.255 CGNAT end' => ['100.127.255.255', false],
            '127.0.0.1' => ['127.0.0.1', false],
            '169.254.169.254' => ['169.254.169.254', false],
            '172.16.0.1' => ['172.16.0.1', false],
            '172.31.255.255' => ['172.31.255.255', false],
            '192.0.0.8 IETF protocol' => ['192.0.0.8', false],
            '192.0.2.1 TEST-NET-1' => ['192.0.2.1', false],
            '192.88.99.1 6to4 relay' => ['192.88.99.1', false],
            '192.168.1.1' => ['192.168.1.1', false],
            '198.18.0.1 benchmarking' => ['198.18.0.1', false],
            '198.19.255.255 benchmarking end' => ['198.19.255.255', false],
            '198.51.100.1 TEST-NET-2' => ['198.51.100.1', false],
            '203.0.113.1 TEST-NET-3' => ['203.0.113.1', false],
            '224.0.0.1 multicast' => ['224.0.0.1', false],
            '239.255.255.255 multicast end' => ['239.255.255.255', false],
            '240.0.0.1 reserved' => ['240.0.0.1', false],
            '255.255.255.255 broadcast' => ['255.255.255.255', false],
            '2606:4700:4700::1111' => ['2606:4700:4700::1111', true],
            '2001:4860:4860::8888' => ['2001:4860:4860::8888', true],
            '2001:200::1 just past 2001::/23' => ['2001:200::1', true],
            '2a00:1450::1' => ['2a00:1450::1', true],
            '3ffe::1 former 6bone' => ['3ffe::1', true],
            '3fff:1000::1 just past 3fff::/20' => ['3fff:1000::1', true],
            'uppercase global v6' => ['2606:4700:4700::ABCD', true],
            '::ffff:8.8.8.8' => ['::ffff:8.8.8.8', true],
            '::ffff:808:808 mapped in hex' => ['::ffff:808:808', true],
            '::' => ['::', false],
            '::1' => ['::1', false],
            '::8.8.8.8 IPv4-compatible' => ['::8.8.8.8', false],
            '::ffff:10.0.0.1' => ['::ffff:10.0.0.1', false],
            '::ffff:100.64.0.1' => ['::ffff:100.64.0.1', false],
            '::ffff:169.254.169.254' => ['::ffff:169.254.169.254', false],
            '64:ff9b::808:808 NAT64' => ['64:ff9b::808:808', false],
            '100:: discard' => ['100::1', false],
            '1fff:ffff::1 just below 2000::/3' => ['1fff:ffff::1', false],
            '2001::1 Teredo' => ['2001::1', false],
            '2001:1ff::1 end of 2001::/23' => ['2001:1ff::1', false],
            '2001:db8::1 documentation' => ['2001:db8::1', false],
            '2002::1 6to4' => ['2002::1', false],
            '3fff::1 documentation' => ['3fff::1', false],
            '3fff:fff::1 end of 3fff::/20' => ['3fff:fff::1', false],
            '4000::1 unallocated' => ['4000::1', false],
            'fc00::1 unique-local' => ['fc00::1', false],
            'fd00::1 unique-local' => ['fd00::1', false],
            'fe80::1 link-local' => ['fe80::1', false],
            'fec0::1 site-local' => ['fec0::1', false],
            'ff02::1 multicast' => ['ff02::1', false],
            'empty string' => ['', false],
            'a host name' => ['pin.co.za', false],
            'bracketed v6' => ['[2606:4700:4700::1111]', false],
            'cidr' => ['8.8.8.0/24', false],
            'decimal integer' => ['134744072', false],
            'zero padded' => ['008.008.008.008', false],
        ];
    }

    #[DataProvider('addresses')]
    public function test_is_public_ip(string $ip, bool $expected): void
    {
        $this->assertSame($expected, SafeFetcher::isPublicIp($ip));
    }

    // requestOptions()

    public function test_request_options_cut_the_connect_timeout_to_the_request_timeout(): void
    {
        $o = (new SafeFetcher)->requestOptions('pin.co.za', 443, '203.0.114.10', 10);
        $this->assertSame(10, $o['timeout']);
        $this->assertSame(5, $o['connect_timeout']);
        $this->assertFalse($o['curl'][CURLOPT_FOLLOWLOCATION]);
        $this->assertSame(1024, $o['curl'][CURLOPT_LOW_SPEED_LIMIT]);
        $this->assertSame(5, $o['curl'][CURLOPT_LOW_SPEED_TIME]);

        $this->assertSame(2, (new SafeFetcher)->requestOptions('pin.co.za', 80, '203.0.114.10', 2)['connect_timeout']);
        $this->assertSame(7, (new SafeFetcher(connectTimeout: 7))->requestOptions('pin.co.za', 80, '203.0.114.10', 20)['connect_timeout']);
    }

    // get()

    public function test_get_returns_the_rebuilt_url_status_type_and_body_and_sends_the_headers(): void
    {
        Http::fake(['*' => Http::response('<p>hi</p>', 200, ['Content-Type' => 'Text/HTML ; charset=utf-8'])]);

        $page = (new SafeFetcher)->get('https://Pin.co.za./about#x');

        $this->assertSame(['url' => 'https://pin.co.za/about', 'status' => 200, 'type' => 'text/html', 'body' => '<p>hi</p>'], $page);
        Http::assertSent(fn ($r) => $r->url() === 'https://pin.co.za/about'
            && $r->header('User-Agent') === [SafeFetcher::USER_AGENT]
            && $r->header('Accept') === ['text/html,application/xhtml+xml']);
        Http::assertSentCount(1);
    }

    public function test_get_passes_the_pinned_address_and_time_limits_to_the_client(): void
    {
        $seen = [];
        Http::fake(function ($request, $options) use (&$seen) {
            $seen[] = $options;

            return Http::response('<p>ok</p>', 200, ['Content-Type' => 'text/html']);
        });

        (new SafeFetcher(timeout: 8, connectTimeout: 3))->get('https://both.pin.co.za/');

        $this->assertCount(1, $seen);
        $this->assertSame(8, $seen[0]['timeout']);
        $this->assertSame(3, $seen[0]['connect_timeout']);
        $this->assertSame(['both.pin.co.za:443:203.0.114.20'], $seen[0]['curl'][CURLOPT_RESOLVE]);
        $this->assertArrayHasKey(CURLOPT_WRITEFUNCTION, $seen[0]['curl']);
        $this->assertFalse($seen[0]['allow_redirects']);
    }

    public function test_get_cuts_the_request_timeout_to_what_is_left_of_the_shared_clock(): void
    {
        $seen = [];
        Http::fake(function ($request, $options) use (&$seen) {
            $seen[] = $options['timeout'];

            return Http::response('<p>ok</p>', 200, ['Content-Type' => 'text/html']);
        });

        $f = new SafeFetcher(timeout: 10);
        $f->startClock(3);
        $f->get('https://pin.co.za/');

        $f2 = new SafeFetcher(timeout: 10);
        $f2->startClock(60);
        $f2->get('https://pin.co.za/');

        $this->assertSame([3, 10], $seen);
    }

    public function test_get_refuses_once_the_shared_clock_is_spent_before_any_request(): void
    {
        Http::fake();
        $f = new SafeFetcher;
        $f->startClock(0);

        $e = $this->failure($f, 'https://pin.co.za/');
        $this->assertSame('Reading the site took too long.', $e->getMessage());
        Http::assertNothingSent();
    }

    public function test_get_vets_before_the_clock_so_an_unsafe_address_wins_over_a_spent_clock(): void
    {
        Http::fake();
        $f = new SafeFetcher;
        $f->startClock(-1);

        $this->expectException(UnsafeUrl::class);
        $this->expectExceptionMessage('That address points inside a private or reserved network.');
        $f->get('http://127.0.0.1/');
    }

    public function test_get_reports_a_connection_failure_as_a_timeout(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));

        $e = $this->failure(new SafeFetcher, 'https://pin.co.za/');
        $this->assertSame('The site did not answer in time.', $e->getMessage());
        $this->assertNull($e->status);
    }

    public function test_get_reports_any_other_client_error_as_unreachable_not_as_a_timeout(): void
    {
        Http::fake(fn () => throw new \RuntimeException('SSL certificate problem'));
        $this->assertSame('The site could not be reached.', $this->failure(new SafeFetcher, 'https://pin.co.za/')->getMessage());

        Http::fake(fn () => throw new ConnectionException('cURL error 7: Failed to connect'));
        $this->assertSame('The site could not be reached.', $this->failure(new SafeFetcher, 'https://pin.co.za/')->getMessage());
    }

    public function test_a_real_name_made_of_the_letters_a_to_f_is_a_web_address(): void
    {
        foreach (['https://cafe.de/', 'https://bad.cafe/', 'https://face.be/', 'https://1.2.3.cafe/'] as $url) {
            $this->assertSame($url, (new SafeFetcher)->vet($url)['url'], $url);
        }
        foreach (['http://cafe.0x1/', 'http://a.b.0xff/', 'http://cafe.de.1/'] as $url) {
            $this->assertSame('That is not a web address.', $this->refusal($url), 'a name ending in a number is read as an IP address by browsers: '.$url);
        }
    }

    public function test_every_redirect_hop_is_vetted_again_with_a_fresh_look_up(): void
    {
        Http::fake([
            'https://pin.co.za/a' => Http::response('', 301, ['Location' => 'https://www.pin.co.za/b']),
            'https://www.pin.co.za/b' => Http::response('', 302, ['Location' => '/c?x=1']),
            'https://www.pin.co.za/c?x=1' => Http::response('', 307, ['Location' => 'd']),
            'https://www.pin.co.za/d' => Http::response('<p>end</p>', 200, ['Content-Type' => 'text/html']),
        ]);

        $page = (new SafeFetcher)->get('https://pin.co.za/a');

        $this->assertSame('https://www.pin.co.za/d', $page['url']);
        $this->assertSame(['pin.co.za', 'www.pin.co.za', 'www.pin.co.za', 'www.pin.co.za'], $this->lookedUp);
        Http::assertSentCount(4);
    }

    public function test_a_redirect_to_a_private_name_is_refused_with_the_vet_message(): void
    {
        Http::fake(['https://pin.co.za/*' => Http::response('', 308, ['Location' => 'https://mixed.pin.co.za/'])]);

        try {
            (new SafeFetcher)->get('https://pin.co.za/go');
            $this->fail('A redirect to a private address was followed.');
        } catch (UnsafeUrl $e) {
            $this->assertSame('That address points inside a private or reserved network.', $e->getMessage());
        }

        Http::assertSentCount(1);
    }

    public function test_relative_redirects_are_resolved_against_the_page_that_sent_them(): void
    {
        Http::fake([
            'https://pin.co.za/dir/page' => Http::response('', 302, ['Location' => 'other']),
            'https://pin.co.za/dir/other' => Http::response('', 302, ['Location' => '//next.pin.co.za/n']),
            'https://next.pin.co.za/n' => Http::response('<p>n</p>', 200, ['Content-Type' => 'text/html']),
        ]);

        $this->assertSame('https://next.pin.co.za/n', (new SafeFetcher)->get('https://pin.co.za:443/dir/page')['url']);
        Http::assertSent(fn ($r) => $r->url() === 'https://pin.co.za/dir/other');
        $this->assertSame(['pin.co.za', 'pin.co.za', 'next.pin.co.za'], $this->lookedUp, 'the explicit :443 reaches the client, which drops it as the default port');
    }

    public function test_an_http_page_may_redirect_up_to_https_but_not_back_down(): void
    {
        Http::fake([
            'http://pin.co.za/' => Http::response('', 301, ['Location' => 'https://pin.co.za/']),
            'https://pin.co.za/' => Http::response('', 301, ['Location' => 'http://www.pin.co.za/']),
        ]);

        $e = $this->failure(new SafeFetcher, 'http://pin.co.za/');
        $this->assertSame('The site redirected from a secure page to an unencrypted one.', $e->getMessage());
        Http::assertSentCount(2);
    }

    public function test_a_redirect_with_no_location_is_refused(): void
    {
        Http::fake(['*' => Http::response('', 302, ['Location' => '   '])]);

        $e = $this->failure(new SafeFetcher, 'https://pin.co.za/');
        $this->assertSame('The site sent a redirect with nowhere to go.', $e->getMessage());
        $this->assertSame(302, $e->status);
    }

    public function test_the_redirect_limit_allows_max_redirects_hops_and_no_more(): void
    {
        Http::fake([
            'https://pin.co.za/1' => Http::response('', 302, ['Location' => '/2']),
            'https://pin.co.za/2' => Http::response('', 302, ['Location' => '/3']),
            'https://pin.co.za/3' => Http::response('', 302, ['Location' => '/4']),
            'https://pin.co.za/4' => Http::response('<p>4</p>', 200, ['Content-Type' => 'text/html']),
        ]);

        $this->assertSame('https://pin.co.za/4', (new SafeFetcher)->get('https://pin.co.za/1')['url'], 'three redirects are followed by default');
        Http::assertSentCount(4);

        $e = $this->failure(new SafeFetcher(maxRedirects: 2), 'https://pin.co.za/1');
        $this->assertSame('The site redirected too many times.', $e->getMessage());
        $this->assertNull($e->status);

        $e = $this->failure(new SafeFetcher(maxRedirects: 0), 'https://pin.co.za/1');
        $this->assertSame('The site redirected too many times.', $e->getMessage());
    }

    public function test_status_and_content_type_refusals(): void
    {
        Http::fake([
            'https://pin.co.za/304' => Http::response('', 304),
            'https://pin.co.za/204' => Http::response('', 204, ['Content-Type' => 'text/html']),
            'https://pin.co.za/none' => Http::response('x', 200),
            'https://pin.co.za/json' => Http::response('{}', 200, ['Content-Type' => 'application/json']),
            'https://pin.co.za/text' => Http::response('User-agent: *', 200, ['Content-Type' => 'text/plain']),
        ]);

        $e = $this->failure(new SafeFetcher, 'https://pin.co.za/304');
        $this->assertSame('The site answered with an error (304).', $e->getMessage());
        $this->assertSame(304, $e->status);

        $e = $this->failure(new SafeFetcher, 'https://pin.co.za/204');
        $this->assertSame('The site answered with an error (204).', $e->getMessage());

        $e = $this->failure(new SafeFetcher, 'https://pin.co.za/none');
        $this->assertSame('That address is not a web page.', $e->getMessage());
        $this->assertSame(200, $e->status);

        $this->assertSame('That address is not a web page.', $this->failure(new SafeFetcher, 'https://pin.co.za/json')->getMessage());

        $page = (new SafeFetcher)->get('https://pin.co.za/text', ['text/plain']);
        $this->assertSame('text/plain', $page['type']);
        $this->assertSame('User-agent: *', $page['body']);
        Http::assertSent(fn ($r) => $r->url() === 'https://pin.co.za/text' && $r->header('Accept') === ['text/plain']);
    }

    public function test_the_body_cap_allows_exactly_max_bytes_and_refuses_one_more(): void
    {
        Http::fake([
            'https://pin.co.za/exact' => Http::response(str_repeat('a', 100), 200, ['Content-Type' => 'text/html']),
            'https://pin.co.za/over' => Http::response(str_repeat('a', 101), 200, ['Content-Type' => 'text/html']),
            'https://pin.co.za/big' => Http::response(str_repeat('b', 20000), 200, ['Content-Type' => 'text/html']),
        ]);

        $this->assertSame(100, strlen((new SafeFetcher(maxBytes: 100))->get('https://pin.co.za/exact')['body']));
        $over = $this->failure(new SafeFetcher(maxBytes: 100), 'https://pin.co.za/over');
        $this->assertSame('That page is too large to read.', $over->getMessage());
        $this->assertNull($over->status);
        $this->assertSame('That page is too large to read.', $this->failure(new SafeFetcher(maxBytes: 10000), 'https://pin.co.za/big')->getMessage());
    }

    public function test_an_unsafe_first_address_sends_nothing(): void
    {
        Http::fake();

        foreach (['ftp://pin.co.za/', 'https://pin.co.za:8080/', 'https://nothing.pin.co.za/', 'http://[::ffff:10.0.0.1]/'] as $url) {
            try {
                (new SafeFetcher)->get($url);
                $this->fail('Fetched '.$url);
            } catch (UnsafeUrl) {
                $this->assertTrue(true);
            }
        }

        Http::assertNothingSent();
    }
}
