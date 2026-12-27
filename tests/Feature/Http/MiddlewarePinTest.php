<?php

namespace Tests\Feature\Http;

use App\Http\Middleware\Authenticate;
use App\Http\Middleware\EncryptCookies;
use App\Http\Middleware\Oidc\EnforcePlatformEntitlement;
use App\Http\Middleware\PreventRequestsDuringMaintenance;
use App\Http\Middleware\RecordUxSignals;
use App\Http\Middleware\TrimStrings;
use App\Http\Middleware\TrustProxies;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\DotPlatform;
use App\Models\User;
use App\Services\Sso\PlatformContext;
use App\Services\Ux\UxSignals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Mockery;
use Mockery\MockInterface;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Refactoring Phase 5a: pins what RecordUxSignals, EnforcePlatformEntitlement, Authenticate and the framework middleware stubs
 * (VerifyCsrfToken, TrimStrings, TrustProxies, EncryptCookies, PreventRequestsDuringMaintenance) do today, so a later change
 * cannot alter them unnoticed.
 */
class MiddlewarePinTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    /** A UxSignals double that is switched on and reports a fixed route template. */
    private function uxSignals(bool $enabled = true, ?string $template = '/pin/{id}'): MockInterface
    {
        $signals = Mockery::mock(UxSignals::class);
        $signals->shouldReceive('enabled')->andReturn($enabled);
        $signals->shouldReceive('templateOf')->andReturn($template);

        return $signals;
    }

    private function terminateWith(MockInterface $signals, Request $request, int $status): void
    {
        (new RecordUxSignals($signals))->terminate($request, new Response('', $status));
    }

    /**
     * Runs terminate() once for a method and status and returns every record() call as its argument list.
     *
     * @return list<array<int, mixed>>
     */
    private function recordedFor(string $method, int $status, ?Request $request = null): array
    {
        $calls = [];
        $signals = $this->uxSignals();
        $signals->shouldReceive('record')->andReturnUsing(function (...$args) use (&$calls) {
            $calls[] = $args;

            return true;
        });

        $this->terminateWith($signals, $request ?? Request::create('/pin/1', $method), $status);

        return $calls;
    }

    private function requestWithSession(string $method, bool $withErrors): Request
    {
        $request = Request::create('/pin/1', $method);
        $session = new Store('pin', new ArraySessionHandler(10));
        if ($withErrors) {
            $session->put('errors', (new ViewErrorBag)->put('default', new MessageBag(['email' => ['Required.']])));
        }
        $request->setLaravelSession($session);

        return $request;
    }

    public function test_ux_signals_disabled_records_nothing_and_does_not_ask_for_a_template(): void
    {
        $signals = Mockery::mock(UxSignals::class);
        $signals->shouldReceive('enabled')->once()->andReturn(false);
        $signals->shouldNotReceive('templateOf');
        $signals->shouldNotReceive('record');

        $this->terminateWith($signals, Request::create('/pin/1'), 200);
    }

    public function test_ux_signals_null_template_records_nothing(): void
    {
        $signals = $this->uxSignals(template: null);
        $signals->shouldNotReceive('record');

        $this->terminateWith($signals, Request::create('/pin/1'), 404);
    }

    public function test_ux_signals_404_is_a_not_found_nav_view_failure(): void
    {
        $this->assertSame([['nav.view', '/pin/{id}', 'failure', 'not_found']], $this->recordedFor('GET', 404));
        $this->assertSame([['nav.view', '/pin/{id}', 'failure', 'not_found']], $this->recordedFor('POST', 404));
    }

    public function test_ux_signals_403_is_a_permission_nav_view_failure(): void
    {
        $this->assertSame([['nav.view', '/pin/{id}', 'failure', 'permission']], $this->recordedFor('GET', 403));
    }

    public function test_ux_signals_429_is_a_rate_limited_request_failure(): void
    {
        $this->assertSame([['request.failed', '/pin/{id}', 'failure', 'rate_limited']], $this->recordedFor('GET', 429));
    }

    public function test_ux_signals_500_and_503_are_server_request_failures(): void
    {
        $this->assertSame([['request.failed', '/pin/{id}', 'failure', 'server']], $this->recordedFor('GET', 500));
        $this->assertSame([['request.failed', '/pin/{id}', 'failure', 'server']], $this->recordedFor('POST', 503));
    }

    public function test_ux_signals_422_is_a_form_validation_failure_on_a_form_and_a_failed_view_on_a_page(): void
    {
        $this->assertSame([['form.validation_failed', '/pin/{id}', 'failure', 'validation']], $this->recordedFor('POST', 422));
        // A page read that answers 422 (a bad filter, say) is not a form someone sent.
        $this->assertSame([['nav.view', '/pin/{id}', 'failure', 'validation']], $this->recordedFor('GET', 422));
    }

    public function test_ux_signals_post_302_with_session_errors_is_a_validation_failure(): void
    {
        $this->assertSame(
            [['form.validation_failed', '/pin/{id}', 'failure', 'validation']],
            $this->recordedFor('POST', 302, $this->requestWithSession('POST', withErrors: true)),
        );
    }

    public function test_ux_signals_post_302_without_errors_is_a_form_submit_success(): void
    {
        $this->assertSame([['form.submit', '/pin/{id}', 'success']], $this->recordedFor('POST', 302, $this->requestWithSession('POST', withErrors: false)));
        $this->assertSame([['form.submit', '/pin/{id}', 'success']], $this->recordedFor('POST', 302), 'a request with no session at all is a submit too');
    }

    public function test_ux_signals_get_200_and_302_are_nav_view_successes(): void
    {
        $this->assertSame([['nav.view', '/pin/{id}', 'success']], $this->recordedFor('GET', 200));
        $this->assertSame([['nav.view', '/pin/{id}', 'success']], $this->recordedFor('GET', 302));
        $this->assertSame([['nav.view', '/pin/{id}', 'success']], $this->recordedFor('HEAD', 200));
    }

    public function test_ux_signals_get_302_with_session_errors_is_still_a_nav_view_success(): void
    {
        $this->assertSame([['nav.view', '/pin/{id}', 'success']], $this->recordedFor('GET', 302, $this->requestWithSession('GET', withErrors: true)));
    }

    public function test_ux_signals_a_page_that_is_gone_is_a_not_found_view_and_401_records_nothing(): void
    {
        $this->assertSame([['nav.view', '/pin/{id}', 'failure', 'not_found']], $this->recordedFor('GET', 410));
        // Pages send people to sign in (302); a 401 comes only from the signed API, which is not page friction.
        $this->assertSame([], $this->recordedFor('GET', 401));
        $this->assertSame([], $this->recordedFor('POST', 401));
    }

    public function test_ux_signals_a_form_sent_after_the_page_expired_is_a_timed_out_submit(): void
    {
        $this->assertSame([['form.submit', '/pin/{id}', 'failure', 'timeout']], $this->recordedFor('POST', 419));
    }

    public function test_ux_signals_an_exception_inside_record_is_reported_and_not_thrown(): void
    {
        Exceptions::fake();

        $signals = $this->uxSignals();
        $signals->shouldReceive('record')->once()->andThrow(new RuntimeException('pin: counter down'));

        $this->terminateWith($signals, Request::create('/pin/1'), 404);

        Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'pin: counter down');
    }

    public function test_ux_signals_slow_branch_is_unreachable_in_tests_because_laravel_start_is_not_defined(): void
    {
        // LARAVEL_START is defined by public/index.php and artisan only; the PHPUnit process never defines it, so slow() returns early.
        $this->assertFalse(defined('LARAVEL_START'));

        config(['ux.slow_ms' => 0]);

        $this->assertSame([['nav.view', '/pin/{id}', 'success']], $this->recordedFor('GET', 200), 'no request.slow is recorded');
    }

    /** A platform registered for sign-in whose slug is neither governed by PlatformAccess nor listed in config('ecosystem.platforms'). */
    private function unregisteredSlugPlatform(): DotPlatform
    {
        return DotPlatform::create([
            'name' => 'Dot.Pin',
            'slug' => 'pin-not-in-registry',
            'domain' => 'https://pin.test',
            'oauth_client_id' => 'pin-client-id',
            'redirect_uris' => ['https://pin.test/sso/callback'],
            'post_logout_redirect_uris' => [],
            'scopes' => ['openid'],
            'status' => 'active',
        ]);
    }

    private function runEntitlement(Request $request, ?bool &$passed): Response
    {
        $passed = false;

        return app(EnforcePlatformEntitlement::class)->handle($request, function () use (&$passed) {
            $passed = true;

            return new Response('next');
        });
    }

    public function test_entitlement_an_unregistered_slug_is_warned_about_and_let_through(): void
    {
        $this->assertNull(config('ecosystem.platforms.pin-not-in-registry'));
        $this->unregisteredSlugPlatform();
        $user = User::factory()->create();

        Log::spy();

        $request = Request::create('/oauth/authorize', 'GET', ['client_id' => 'pin-client-id']);
        $request->setUserResolver(fn () => $user);
        $response = $this->runEntitlement($request, $passed);

        $this->assertTrue($passed, 'an unjudged platform passes through (NOT_GOVERNED)');
        $this->assertSame('next', $response->getContent());
        Log::shouldHaveReceived('warning')->once()->with('sso.authorize_unjudged', ['reason' => 'slug_not_in_registry', 'slug' => 'pin-not-in-registry']);
        Log::shouldNotHaveReceived('info');
    }

    public function test_entitlement_no_client_id_or_an_unknown_client_id_passes_through(): void
    {
        $user = User::factory()->create();
        Log::spy();

        foreach ([[], ['client_id' => ''], ['client_id' => 'nobody-registered-this']] as $query) {
            $request = Request::create('/oauth/authorize', 'GET', $query);
            $request->setUserResolver(fn () => $user);
            $this->runEntitlement($request, $passed);
            $this->assertTrue($passed);
        }

        Log::shouldNotHaveReceived('warning');
        Log::shouldNotHaveReceived('info');
    }

    public function test_entitlement_signed_out_passes_through_even_for_a_known_client(): void
    {
        $this->unregisteredSlugPlatform();
        Log::spy();

        $request = Request::create('/oauth/authorize', 'GET', ['client_id' => 'pin-client-id']);
        $request->setUserResolver(fn () => null);
        $this->runEntitlement($request, $passed);

        $this->assertTrue($passed);
        Log::shouldNotHaveReceived('warning');
    }

    private function redirectToFor(Request $request): ?string
    {
        $this->app->instance('request', $request);

        $method = new ReflectionMethod(Authenticate::class, 'redirectTo');

        return $method->invoke(app(Authenticate::class), $request);
    }

    public function test_authenticate_json_request_gets_null_and_a_401_json_response(): void
    {
        $this->assertNull($this->redirectToFor(Request::create('/home', 'GET', server: ['HTTP_ACCEPT' => 'application/json'])));

        $this->getJson('/home')->assertStatus(401)->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_authenticate_plain_request_goes_to_login(): void
    {
        $this->assertSame(route('login'), $this->redirectToFor(Request::create('/home')));

        $this->get('/home')->assertRedirect(route('login'));
    }

    public function test_authenticate_oauth_authorize_prompt_create_goes_to_register(): void
    {
        $this->assertSame(route('register'), $this->redirectToFor(Request::create('/oauth/authorize', 'GET', ['prompt' => 'create'])));
        $this->assertSame(route('login'), $this->redirectToFor(Request::create('/oauth/authorize', 'GET', ['prompt' => 'login'])));
        $this->assertSame(route('login'), $this->redirectToFor(Request::create('/home', 'GET', ['prompt' => 'create'])), 'prompt=create counts only on /oauth/authorize');
    }

    public function test_authenticate_keeps_the_platform_flow_token_on_oauth_authorize_only(): void
    {
        $this->assertSame('f', PlatformContext::FLOW_PARAM);

        $token = str_repeat('A1', 10);

        $create = Request::create('/oauth/authorize', 'GET', ['prompt' => 'create']);
        $create->attributes->set('sso.flow_token', $token);
        $this->assertSame(route('register', ['f' => $token]), $this->redirectToFor($create));

        $login = Request::create('/oauth/authorize');
        $login->attributes->set('sso.flow_token', $token);
        $this->assertSame(route('login', ['f' => $token]), $this->redirectToFor($login));

        $elsewhere = Request::create('/home');
        $elsewhere->attributes->set('sso.flow_token', $token);
        $this->assertSame(route('login'), $this->redirectToFor($elsewhere), 'the flow id is read on /oauth/authorize only');
    }

    private function defaultOf(string $class, string $property): mixed
    {
        return (new ReflectionClass($class))->getProperty($property)->getDefaultValue();
    }

    public function test_framework_stub_properties_are_exactly_as_configured(): void
    {
        $this->assertSame(['notifications/unsubscribe/*', 'journey/unsubscribe/*', 'digest/unsubscribe/*', 'csp-report'], $this->defaultOf(VerifyCsrfToken::class, 'except'));
        $this->assertSame(['current_password', 'password', 'password_confirmation'], $this->defaultOf(TrimStrings::class, 'except'));
        $this->assertNull($this->defaultOf(TrustProxies::class, 'proxies'));
        $this->assertSame(
            Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_AWS_ELB,
            $this->defaultOf(TrustProxies::class, 'headers'),
        );
        $this->assertSame([], $this->defaultOf(EncryptCookies::class, 'except'));
        $this->assertSame([], $this->defaultOf(PreventRequestsDuringMaintenance::class, 'except'));
    }

    public function test_csrf_except_list_matches_csp_report_and_unsubscribe_paths_only(): void
    {
        $middleware = app(VerifyCsrfToken::class);
        $inExcept = new ReflectionMethod(VerifyCsrfToken::class, 'inExceptArray');

        $this->assertTrue($inExcept->invoke($middleware, Request::create('/csp-report', 'POST')));
        $this->assertTrue($inExcept->invoke($middleware, Request::create('/notifications/unsubscribe/abc', 'POST')));
        $this->assertTrue($inExcept->invoke($middleware, Request::create('/journey/unsubscribe/abc', 'POST')));
        $this->assertFalse($inExcept->invoke($middleware, Request::create('/login', 'POST')));
        $this->assertFalse($inExcept->invoke($middleware, Request::create('/csp-report/extra', 'POST')));
    }

    public function test_a_post_to_csp_report_without_a_token_is_accepted_with_204(): void
    {
        $this->call('POST', '/csp-report', content: json_encode(['csp-report' => ['effective-directive' => 'img-src', 'blocked-uri' => 'https://x.test/a.png']]))
            ->assertNoContent();
    }

    public function test_trim_strings_leaves_passwords_alone_and_trims_everything_else(): void
    {
        $request = Request::create('/pin', 'POST', [
            'name' => '  Pin  ',
            'password' => '  secret  ',
            'password_confirmation' => '  secret  ',
            'current_password' => '  old  ',
        ]);

        $seen = null;
        app(TrimStrings::class)->handle($request, function (Request $r) use (&$seen) {
            $seen = $r->all();

            return new Response;
        });

        $this->assertSame('Pin', $seen['name']);
        $this->assertSame('  secret  ', $seen['password']);
        $this->assertSame('  secret  ', $seen['password_confirmation']);
        $this->assertSame('  old  ', $seen['current_password']);
    }
}
