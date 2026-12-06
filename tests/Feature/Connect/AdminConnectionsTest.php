<?php

namespace Tests\Feature\Connect;

use App\Models\ConnectCallStat;
use App\Models\PlatformCatalogueEvent;
use App\Services\Connect\EventOutbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Platforms\AdminCentreTestCase;

/**
 * The staff Connections view (R-81): which platform may call which, the passes issued and refused, and the people and
 * company changes waiting to be told. Only facts InfoDot recorded; only for platform administrators (who may not open
 * it at all is covered for every admin route in AdminCentreAccessTest).
 */
class AdminConnectionsTest extends AdminCentreTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['connect.enabled' => true, 'connect.event_platforms' => ['forms']]);
        Http::fake(['*' => Http::response('', 503)]);
    }

    private function page(array $query = []): string
    {
        return (string) $this->actingAs($this->administrator())->get('/admin/platforms/connections?'.http_build_query($query))->assertOk()->getContent();
    }

    private function row(string $html, string $pair): string
    {
        $this->assertSame(1, preg_match('/<tr data-pair="'.preg_quote($pair, '/').'">(.*?)<\/tr>/s', $html, $m), "no row for $pair");

        return trim(preg_replace('/\s+/', ' ', strip_tags($m[1])));
    }

    public function test_every_allowed_pair_has_a_row_in_plain_words_and_nothing_is_invented(): void
    {
        $html = $this->page();

        foreach (config('connect.connections') as $caller => $receivers) {
            foreach (array_keys($receivers) as $receiver) {
                $this->assertStringContainsString('data-pair="'.$caller.'>'.$receiver.'"', $html);
            }
        }

        $row = $this->row($html, 'sheet>files');
        $this->assertStringContainsString('Dot.Sheet', $row);
        $this->assertStringContainsString('Dot.Files', $row);
        $this->assertStringContainsString('Open documents, Save documents', $row);
        $this->assertStringContainsString('None yet', $row);
        $this->assertStringContainsString('None recorded', $row);
        $this->assertStringContainsString('data-connect-state="on"', $html);
    }

    public function test_it_says_when_connect_is_switched_off(): void
    {
        config(['connect.enabled' => false]);

        $html = $this->page();

        $this->assertStringContainsString('data-connect-state="off"', $html);
        $this->assertStringContainsString('Dot Connect is switched off on this server', $html);
    }

    public function test_passes_and_refusals_are_counted_per_pair(): void
    {
        ConnectCallStat::issued('sheet', 'files', ConnectCallStat::SERVICE);
        ConnectCallStat::issued('sheet', 'files', ConnectCallStat::ON_BEHALF);
        ConnectCallStat::issued('sheet', 'files', ConnectCallStat::ON_BEHALF);
        ConnectCallStat::refused('sheet', 'files', ConnectCallStat::ON_BEHALF, 'person is not in that company');

        $row = $this->row($this->page(), 'sheet>files');

        $this->assertStringContainsString('3 1 as itself, 2 for a person', $row);
        $this->assertStringContainsString('1 refused', $row);
        $this->assertStringContainsString('Last reason: person is not in that company', $row);
    }

    public function test_a_pair_that_asked_without_being_connected_is_shown_as_refused(): void
    {
        ConnectCallStat::refused('hr', 'finance', ConnectCallStat::SERVICE, 'pair not connected');

        $row = $this->row($this->page(), 'hr>finance');

        $this->assertStringContainsString('Not connected', $row);
        $this->assertStringContainsString('1 refused', $row);
    }

    public function test_counts_older_than_the_period_are_left_out(): void
    {
        ConnectCallStat::issued('sheet', 'files', ConnectCallStat::SERVICE);
        DB::table('connect_call_stats')->update(['day' => now()->subDays(8)->toDateString()]);

        $this->assertStringContainsString('None yet', $this->row($this->page(), 'sheet>files'));
    }

    public function test_waiting_changes_are_listed_by_what_happened_and_can_be_retried(): void
    {
        $team = $this->company('Northwind Freight');
        $this->activatePlatforms($team, 'forms');
        DB::table('connect_outbox')->delete();
        app(EventOutbox::class)->record(EventOutbox::MEMBER_REMOVED, $team, $this->memberOf($team), []);
        DB::table('connect_outbox')->where('type', '!=', EventOutbox::MEMBER_REMOVED)->delete();
        DB::table('connect_outbox')->update(['failed_at' => now(), 'attempts' => 4, 'last_error' => 'HTTP 422']);
        $id = (int) DB::table('connect_outbox')->value('id');

        $html = $this->page(['state' => 'parked']);
        $this->assertStringContainsString('Someone was removed', $html);
        $this->assertStringContainsString('Northwind Freight', $html);
        $this->assertStringContainsString('HTTP 422', $html);
        $this->assertStringContainsString('1 platform is told: Dot.Forms', preg_replace('/\s+/', ' ', strip_tags($html)));

        $admin = $this->administrator();
        $this->actingAs($admin)->post('/admin/platforms/connections/events/'.$id.'/retry', ['state' => 'parked'])
            ->assertRedirect('/admin/platforms/connections?state=parked')->assertSessionHas('status');

        $row = DB::table('connect_outbox')->where('id', $id)->first();
        $this->assertNull($row->failed_at);
        // The count starts again; the try that follows the response may already have used the first one.
        $this->assertLessThan(2, (int) $row->attempts);
        $this->assertSame(1, PlatformCatalogueEvent::where('subject_type', 'connect_outbox')->where('actor_id', $admin->id)->where('type', 'delivery_retried')->count());
    }

    public function test_a_delivered_change_is_left_alone(): void
    {
        $id = (int) DB::table('connect_outbox')->insertGetId(['event_id' => (string) Str::uuid(), 'platform_key' => 'forms', 'type' => 'company.updated', 'order_key' => (string) Str::uuid(), 'payload' => '{}', 'sent_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($this->administrator())->post('/admin/platforms/connections/events/'.$id.'/retry')->assertRedirect()->assertSessionHas('status', 'That event has already been delivered. Nothing was changed.');
        $this->actingAs($this->administrator())->post('/admin/platforms/connections/events/999999/retry')->assertNotFound();
    }

    public function test_nothing_secret_is_on_the_page(): void
    {
        config(['ecosystem.service_secrets' => ['sheet' => 'sheet-secret-value-that-must-not-show']]);

        $this->assertStringNotContainsString('sheet-secret-value-that-must-not-show', $this->page());
    }
}
