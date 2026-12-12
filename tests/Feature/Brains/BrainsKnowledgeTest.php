<?php

namespace Tests\Feature\Brains;

use App\Models\BusinessProcess;
use App\Models\Solutions;
use App\Models\Steps;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Jetstream\Contracts\DeletesTeams;
use Tests\TestCase;

/**
 * What a pilot company adopted reaches Dot.Brains' knowledge store, what it withdraws is removed there, and a closed company is
 * erased. Nothing at all while Brains is off or for a company outside the pilot.
 */
class BrainsKnowledgeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Team $team;

    private int $brainsStatus = 200;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withPersonalTeam()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->team->users()->attach($this->owner, ['role' => 'admin']);
        config(['connect.companions.brain.enabled' => true, 'connect.companions.brain.url' => 'https://brains.example.test', 'connect.companions.brain.pilot_companies' => [$this->team->uuid]]);
        Http::fake(['brains.example.test/*' => fn () => Http::response(['ok' => true], $this->brainsStatus)]);
    }

    private function adopt(): BusinessProcess
    {
        $this->actingAs($this->owner)->post(route('business.processes.store', $this->team), [
            'name' => 'Handling a customer complaint',
            'purpose' => 'Every complaint answered within two days.',
            'steps' => [['title' => 'Log the complaint', 'instructions' => 'Write down who, what and when.', 'due_days' => 1, 'approval' => '0']],
        ])->assertRedirect();
        $process = BusinessProcess::firstOrFail();
        $this->actingAs($this->owner)->post(route('business.processes.draft.approve', [$this->team, $process]))->assertRedirect();

        return $process->fresh();
    }

    private function flush(): void
    {
        $this->artisan('connect:flush-events')->assertSuccessful();
    }

    public function test_an_adopted_procedure_is_sent_as_established_knowledge_and_nothing_while_it_is_a_draft(): void
    {
        $process = $this->adopt();
        $this->flush();

        Http::assertSent(function (Request $r) use ($process) {
            $claims = json_decode(base64_decode(strtr(explode('.', explode(' ', $r->header('Authorization')[0])[1])[1], '-_', '+/')), true);

            return $r->url() === 'https://brains.example.test/v1/knowledge/upsert'
                && $r['company_uuid'] === $this->team->uuid && $r['ref'] === 'process:'.$process->uuid && $r['trust'] === 'established'
                && str_contains($r['text'], '1. Log the complaint') && str_contains($r['text'], 'Purpose: Every complaint')
                && $claims['aud'] === 'brain' && $claims['use'] === 'service' && $claims['scope'] === 'brain.knowledge';
        });
        $this->assertSame(1, DB::table('brains_outbox')->whereNotNull('sent_at')->count(), 'A draft is never sent: only the adopted version.');
    }

    public function test_retiring_a_procedure_removes_it_and_closing_the_company_erases_it(): void
    {
        $process = $this->adopt();
        $this->actingAs($this->owner)->post(route('business.processes.retire', [$this->team, $process]))->assertRedirect();
        $this->flush();
        Http::assertSent(fn (Request $r) => $r->url() === 'https://brains.example.test/v1/knowledge/remove' && $r['ref'] === 'process:'.$process->uuid);
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/upsert'));

        app(DeletesTeams::class)->delete($this->team);
        $this->flush();
        Http::assertSent(fn (Request $r) => $r->url() === 'https://brains.example.test/v1/businesses/'.$this->team->uuid.'/erase');
    }

    public function test_nothing_is_recorded_while_brains_is_off_or_for_a_company_outside_the_pilot(): void
    {
        config(['connect.companions.brain.pilot_companies' => []]);
        $this->adopt();
        config(['connect.companions.brain.enabled' => false, 'connect.companions.brain.pilot_companies' => [$this->team->uuid]]);
        BusinessProcess::firstOrFail()->update(['status' => BusinessProcess::RETIRED]);
        $this->flush();

        $this->assertSame(0, DB::table('brains_outbox')->count());
        Http::assertNothingSent();
    }

    public function test_brains_unreachable_keeps_the_change_for_later(): void
    {
        $this->adopt();
        $this->brainsStatus = 503;
        $this->flush();

        $row = DB::table('brains_outbox')->first();
        $this->assertNull($row->sent_at);
        $this->assertNull($row->failed_at);
        $this->assertSame('HTTP 503', $row->last_error);
    }

    public function test_a_verified_solution_of_the_company_is_sent_and_unverifying_it_removes_it(): void
    {
        $solution = Solutions::withoutSyncingToSearch(fn () => Solutions::create([
            'user_id' => $this->owner->id, 'team_id' => $this->team->id, 'visibility' => 'private', 'solution_title' => 'Answering complaints',
            'solution_description' => '<p>Reply within two days.</p>', 'tags' => 'service', 'duration' => 2, 'duration_type' => 'days', 'steps' => 0,
        ]));
        $this->assertSame(0, DB::table('brains_outbox')->where('op', 'upsert')->count(), 'Not verified yet: nothing to send.');

        Solutions::withoutSyncingToSearch(fn () => $solution->forceFill(['verified_at' => now()])->save());
        $this->flush();
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/v1/knowledge/upsert') && $r['ref'] === 'solution:'.$solution->id
            && $r['text'] === 'Reply within two days.' && $r['title'] === 'Solution: Answering complaints');

        Solutions::withoutSyncingToSearch(fn () => $solution->forceFill(['verified_at' => null])->save());
        $this->flush();
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/v1/knowledge/remove') && $r['ref'] === 'solution:'.$solution->id);
    }

    public function test_switching_on_later_sends_what_the_company_already_adopted(): void
    {
        config(['connect.companions.brain.enabled' => false]);
        $process = $this->adopt();
        $this->assertSame(0, DB::table('brains_outbox')->count());

        config(['connect.companions.brain.enabled' => true]);
        $this->artisan('brains:sync-knowledge')->expectsOutputToContain('1 change(s) queued')->assertSuccessful();
        $this->artisan('brains:sync-knowledge')->assertSuccessful();
        $this->assertSame(1, DB::table('brains_outbox')->whereNull('sent_at')->count(), 'Running it twice queues once.');

        $this->flush();
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/upsert') && $r['ref'] === 'process:'.$process->uuid);
    }

    public function test_a_refused_token_is_kept_and_retried_not_parked(): void
    {
        $this->adopt();
        $this->brainsStatus = 401;
        $this->flush();

        $row = DB::table('brains_outbox')->first();
        $this->assertNull($row->failed_at);
        $this->assertStringContainsString('refused the token', $row->last_error);
    }

    public function test_a_draft_never_reaches_brains_and_editing_a_step_of_a_verified_solution_updates_it(): void
    {
        $this->actingAs($this->owner)->post(route('business.processes.store', $this->team), [
            'name' => 'Draft only', 'steps' => [['title' => 'One', 'due_days' => 1, 'approval' => '0']],
        ])->assertRedirect();
        $this->assertSame(0, DB::table('brains_outbox')->count(), 'A draft queues nothing, not even a removal.');

        $solution = Solutions::withoutSyncingToSearch(fn () => Solutions::create([
            'user_id' => $this->owner->id, 'team_id' => $this->team->id, 'visibility' => 'private', 'solution_title' => 'Opening up',
            'solution_description' => 'Before 8.', 'tags' => 'ops', 'duration' => 1, 'duration_type' => 'hours', 'steps' => 1,
        ]));
        Solutions::withoutSyncingToSearch(fn () => $solution->forceFill(['verified_at' => now()])->save());
        $this->flush();

        Steps::create(['user_id' => $this->owner->id, 'solution_id' => $solution->id, 'solution_heading' => 'Switch on the ovens', 'solution_body' => '<b>First</b> thing.']);
        $this->flush();
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/upsert') && str_contains((string) $r['text'], '1. Switch on the ovens: First thing.'));
    }
}
