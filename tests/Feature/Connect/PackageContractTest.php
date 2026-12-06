<?php

namespace Tests\Feature\Connect;

use App\Models\DotPlatform;
use App\Models\SsoPlatformSession;
use App\Models\Team;
use App\Models\User;
use App\Services\Connect\EventOutbox;
use Dot\Connect\DotConnectServiceProvider;
use Dot\Connect\Events\ConnectEventReceived;
use Dot\Connect\Exceptions\ConnectUnavailable;
use Dot\Connect\Exceptions\PassRejected;
use Dot\Connect\Hub\Passes;
use Dot\Connect\Hub\PersonContext;
use Dot\Connect\Hub\Registry;
use Dot\Connect\Jwt\PassVerifier;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Platforms\PlatformTestCase;

/**
 * The platform package against the real InfoDot (R-81): nothing here is a stand-in. The package's requests are handed
 * to this application's own routes, so the pass it verifies was signed by the real issuer with the real key and read
 * from the real JWKS, and the change it receives was sent by the real outbox. This is the test that says the two halves
 * of Dot Connect agree with each other.
 */
class PackageContractTest extends PlatformTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'connect.enabled' => true,
            'connect.event_platforms' => ['forms'],
            'ecosystem.service_secrets' => ['sheet' => 'sheet-secret', 'files' => 'files-secret', 'forms' => 'forms-secret'],
            'ecosystem.service_secrets_next' => [],
        ]);

        $this->app->register(DotConnectServiceProvider::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->app['router']->getRoutes()->refreshActionLookups();

        if (! Schema::hasTable('dotconnect_events')) {
            $this->artisan('migrate', ['--path' => base_path('packages/dot-connect/database/migrations'), '--realpath' => true, '--no-interaction' => true]);
        }

        // Every outgoing request, to InfoDot or to a platform, is answered by this application itself.
        Http::fake(function (Sent $sent) {
            $request = Request::create((string) parse_url($sent->url(), PHP_URL_PATH).(parse_url($sent->url(), PHP_URL_QUERY) ? '?'.parse_url($sent->url(), PHP_URL_QUERY) : ''), $sent->method(), $sent->isForm() ? $sent->data() : [], [], [], [], $sent->isForm() ? null : $sent->body());

            foreach ($sent->headers() as $name => $values) {
                $request->headers->set($name, $values);
            }

            // One process plays both sides here, so put the outer request back once the inner one is answered.
            $outer = app('request');
            $response = app(Kernel::class)->handle($request);
            app()->instance('request', $outer);
            Facade::clearResolvedInstance('request');

            return Http::response((string) $response->getContent(), $response->getStatusCode(), array_map(fn ($v) => $v[0] ?? '', $response->headers->all()));
        });
    }

    private function actAs(string $platform): void
    {
        config(['dotconnect.enabled' => true, 'dotconnect.platform' => $platform, 'dotconnect.hub' => rtrim((string) config('app.url'), '/'), 'dotconnect.secret' => $platform.'-secret']);
    }

    /** @return array{0: Team, 1: User} */
    private function memberSignedInToSheet(): array
    {
        $team = $this->company('Northwind Freight');
        $this->activatePlatforms($team, 'sheet', 'forms');
        $member = $this->memberOf($team);
        $platform = DotPlatform::firstOrCreate(['slug' => 'sheet'], ['name' => 'Dot.Sheet', 'domain' => 'https://sheet.test', 'oauth_client_id' => 'client-sheet', 'redirect_uris' => [], 'scopes' => ['openid'], 'status' => 'active']);
        SsoPlatformSession::updateOrCreate(['user_id' => $member->id, 'dot_platform_id' => $platform->id], ['last_issued_at' => now()]);

        return [$team, $member];
    }

    public function test_a_pass_infodot_issues_to_sheet_is_accepted_by_files_and_by_nobody_else(): void
    {
        $this->actAs('sheet');
        $pass = app(Passes::class)->service('files', ['documents.read']);

        $this->actAs('files');
        $read = app(PassVerifier::class)->verify($pass);
        $this->assertSame(['sheet', 'service', ['documents.read']], [$read->caller, $read->use, $read->scopes]);

        $this->flushHeaders()->withHeaders(['Authorization' => 'Bearer '.$pass])->getJson('/api/connect/v1/health')->assertOk()->assertJsonPath('platform', 'files');

        $this->actAs('finance');
        $this->expectException(PassRejected::class);
        app(PassVerifier::class)->verify($pass);
    }

    public function test_a_pass_for_a_person_carries_what_infodot_knows_about_them(): void
    {
        [$team, $member] = $this->memberSignedInToSheet();

        $this->actAs('sheet');
        $pass = app(Passes::class)->onBehalf('files', ['documents.read'], (string) $member->uuid, (string) $team->uuid);

        $this->actAs('files');
        $read = app(PassVerifier::class)->verify($pass);

        $this->assertTrue($read->isForPerson());
        $this->assertSame([(string) $member->uuid, (string) $team->uuid, 'sheet'], [$read->personUuid, $read->companyUuid, $read->caller]);
        $this->assertNotNull($read->role);
        $this->assertNotNull($read->infodotRole);
    }

    public function test_infodots_refusal_reaches_the_platform_with_its_reason(): void
    {
        [$team] = $this->memberSignedInToSheet();
        $stranger = User::factory()->create();

        $this->actAs('sheet');

        foreach ([
            'invalid_grant' => fn () => app(Passes::class)->onBehalf('files', ['documents.read'], (string) $stranger->uuid, (string) $team->uuid),
            'invalid_scope' => fn () => app(Passes::class)->service('files', ['records.import']),
            'invalid_target' => fn () => app(Passes::class)->service('hr', ['documents.read']),
        ] as $reason => $ask) {
            try {
                $ask();
                $this->fail("a pass was issued where InfoDot should refuse with $reason");
            } catch (ConnectUnavailable $e) {
                $this->assertSame($reason, $e->reason);
            }
        }
    }

    public function test_the_package_reads_the_real_registry_and_a_persons_real_context(): void
    {
        [$team, $member] = $this->memberSignedInToSheet();

        $this->actAs('sheet');

        $registry = app(Registry::class);
        $this->assertSame(rtrim((string) config('ecosystem.platforms.files.url'), '/'), $registry->url('files'));
        $this->assertSame(config('connect.connections.sheet.files'), $registry->scopesFor('sheet', 'files'));
        $this->assertArrayNotHasKey('bundled', $registry->platform('files'));

        $context = app(PersonContext::class);
        $this->assertTrue($context->mayWorkIn((string) $member->uuid, (string) $team->uuid));
        $this->assertSame('Northwind Freight', $context->company((string) $member->uuid, (string) $team->uuid)['name']);
        $this->assertNull($context->for('00000000-0000-0000-0000-000000000000'));
    }

    public function test_a_change_in_infodot_arrives_at_the_platform_once(): void
    {
        [$team, $member] = $this->memberSignedInToSheet();
        $this->actAs('forms');
        Cache::flush();

        $heard = [];
        Event::listen(ConnectEventReceived::class, function (ConnectEventReceived $event) use (&$heard) {
            $heard[] = $event;
        });

        DB::table('connect_outbox')->delete();
        $outbox = app(EventOutbox::class);
        $id = $outbox->record(EventOutbox::MEMBER_REMOVED, $team, $member, []);
        $this->assertNotNull($id);

        $sent = $outbox->flush();
        $this->assertSame(1, $sent, json_encode(DB::table('connect_outbox')->get(['platform_key', 'type', 'attempts', 'last_error', 'sent_at'])));

        $this->assertCount(1, $heard);
        $this->assertSame([$id, 'member.removed', (string) $team->uuid, (string) $member->uuid], [$heard[0]->id, $heard[0]->type, $heard[0]->companyUuid, $heard[0]->personUuid]);
        $this->assertNotNull(DB::table('connect_outbox')->where('event_id', $id)->value('sent_at'));
        $this->assertSame(1, DB::table('dotconnect_events')->where('event_id', $id)->count());

        // Sent a second time (the retry button, a lost acknowledgement): acknowledged, not applied again.
        DB::table('connect_outbox')->where('event_id', $id)->update(['sent_at' => null, 'next_attempt_at' => now()]);
        $this->assertSame(1, $outbox->flush());
        $this->assertCount(1, $heard);
    }

    public function test_the_list_shipped_with_the_package_matches_infodots_own(): void
    {
        $bundled = json_decode((string) file_get_contents(base_path('packages/dot-connect/resources/registry.json')), true);

        $this->assertSame(
            collect((array) config('ecosystem.platforms'))->map(fn ($entry, $key) => ['key' => (string) $key, 'name' => (string) ($entry['name'] ?? $key), 'url' => rtrim((string) ($entry['url'] ?? ''), '/')])->values()->all(),
            $bundled,
            'config/ecosystem.php changed: regenerate packages/dot-connect/resources/registry.json and bump the package VERSION',
        );
    }
}
