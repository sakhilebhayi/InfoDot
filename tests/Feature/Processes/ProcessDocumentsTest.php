<?php

namespace Tests\Feature\Processes;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessVersion;
use App\Models\PlatformCatalogue;
use App\Models\PlatformEntitlement;
use App\Models\Team;
use App\Models\User;
use App\Services\Processes\ProcessDocuments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Knowledge to execution Phase 3 (Dot.Files), InfoDot's half: an approved process version is saved once as the
 * business's procedure document in Dot.Files, in the approver's name, and linked back to the process; each later approval
 * becomes the next version of the same document; a refusal is shown in plain words with a way to try again; nothing is
 * sent when switched off or when the business has no Dot.Files.
 */
class ProcessDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private const DOC = 'dddddddd-dddd-4ddd-8ddd-dddddddddddd';

    private Team $team;

    private User $owner;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'connect.enabled' => true,
            'connect.process_documents' => true,
            'ecosystem.platforms.files.url' => 'https://files.example.test',
            'ecosystem.trusted_domains' => ['example.test'],
        ]);

        $this->owner = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        $this->member = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($this->member, ['role' => 'member']);

        PlatformCatalogue::where('key', 'files')->update(['is_core' => false]);
        PlatformEntitlement::create(['team_id' => $this->team->id, 'platform_key' => 'files', 'status' => 'active', 'source' => 'free', 'access_mode' => 'everyone']);
        $this->fakeFiles();
    }

    private function fakeFiles(int $storeStatus = 201, array $storeBody = []): void
    {
        Http::swap(new Factory);
        Http::fake([
            'files.example.test/api/connect/v1/documents/*/links' => Http::response(['platform' => 'infodot'], 201),
            'files.example.test/api/connect/v1/documents/*/versions' => Http::response(['uuid' => self::DOC, 'version' => 2, 'open_url' => 'https://files.example.test/o/'.self::DOC], 201),
            'files.example.test/api/connect/v1/documents' => Http::response($storeBody ?: ['uuid' => self::DOC, 'version' => 1, 'open_url' => 'https://files.example.test/o/'.self::DOC], $storeStatus),
        ]);
    }

    private function approve(string $name = 'Taking on a new client', ?BusinessProcess $process = null): BusinessProcess
    {
        if ($process === null) {
            $this->actingAs($this->owner)->post(route('business.processes.store', $this->team), [
                'name' => $name,
                'purpose' => 'Every new client gets the same start.',
                'steps' => [
                    ['title' => 'Send the welcome letter', 'instructions' => "Use the letter template.\nSign it yourself.", 'needs' => 'The signed quote', 'role' => 'member', 'due_days' => 2, 'approval' => '0'],
                    ['title' => 'Approve the deposit', 'approval' => '1'],
                ],
            ])->assertRedirect();
            $process = BusinessProcess::firstOrFail();
        } else {
            $this->actingAs($this->owner)->post(route('business.processes.draft.start', [$this->team, $process]))->assertRedirect();
            $this->actingAs($this->owner)->post(route('business.processes.draft.save', [$this->team, $process]), [
                'name' => $name, 'change_summary' => 'Deposit first.',
                'steps' => [['title' => 'Approve the deposit', 'approval' => '1'], ['title' => 'Send the welcome letter', 'approval' => '0']],
            ]);
        }

        $this->actingAs($this->owner)->post(route('business.processes.draft.approve', [$this->team, $process]))->assertRedirect();

        return $process->fresh();
    }

    /** @return array<string, mixed> */
    private function claims(HttpRequest $request): array
    {
        $jwt = substr((string) $request->header('Authorization')[0], 7);

        return (array) json_decode(base64_decode(strtr(explode('.', $jwt)[1], '-_', '+/')), true);
    }

    public function test_an_approved_version_is_filed_once_in_the_approvers_name_and_linked_back(): void
    {
        $process = $this->approve();
        $this->assertSame(ProcessDocuments::SENDING, $process->currentVersion->files_status);

        $this->artisan('processes:sync-work')->assertSuccessful();
        $this->artisan('processes:sync-work')->assertSuccessful();

        Http::assertSentCount(2);
        Http::assertSent(function (HttpRequest $r) use ($process) {
            if ($r->url() !== 'https://files.example.test/api/connect/v1/documents') {
                return false;
            }

            $text = base64_decode($r['content_b64']);
            $claims = $this->claims($r);

            return $r->method() === 'POST'
                && $r['name'] === 'Taking on a new client (procedure).txt'
                && $r['folder'] === 'Procedures'
                && $r->header('Idempotency-Key')[0] === "infodot:process:{$process->uuid}:v1:new"
                && $claims['sub'] === (string) $this->owner->uuid && $claims['aud'] === 'files' && $claims['azp'] === 'infodot'
                && $claims['company'] === (string) $this->team->uuid && $claims['scope'] === 'documents.write'
                && str_contains($text, "1. Send the welcome letter\n   Done by: Member\n   Due: 2 days after the run starts")
                && str_contains($text, "   How:\n   Use the letter template.\n   Sign it yourself.")
                && str_contains($text, 'Needs approval: only the owner or an administrator marks it done')
                && str_contains($text, route('business.processes.show', [$this->team, $process]));
        });
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/documents/'.self::DOC.'/links')
            && $r['record_type'] === 'business_process' && $r['record_uuid'] === $process->uuid && $r['relation'] === 'procedure' && $r['label'] === 'Taking on a new client');

        $process->refresh();
        $this->assertSame(self::DOC, $process->files_document_uuid);
        $this->assertSame('https://files.example.test/o/'.self::DOC, $process->files_document_url);
        $this->assertSame(ProcessDocuments::FILED, $process->currentVersion->files_status);
        $this->assertSame(1, $process->currentVersion->files_version);
        $this->assertDatabaseHas('business_process_events', ['process_id' => $process->id, 'action' => 'saved_to_files']);

        $this->actingAs($this->member)->get(route('business.processes.show', [$this->team, $process]))
            ->assertOk()->assertSee("Version 1 is saved in the business's Dot.Files library", false)->assertSee('Open in Dot.Files')->assertDontSee('Try again');
    }

    public function test_the_next_approved_version_becomes_the_next_version_of_the_same_document(): void
    {
        $process = $this->approve();
        $this->artisan('processes:sync-work')->assertSuccessful();

        $this->fakeFiles();
        $process = $this->approve('Taking on a new client', $process);
        $this->artisan('processes:sync-work')->assertSuccessful();

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://files.example.test/api/connect/v1/documents/'.self::DOC.'/versions'
            && $r->header('Idempotency-Key')[0] === "infodot:process:{$process->uuid}:v2:next"
            && ! isset($r['name']) && str_contains(base64_decode($r['content_b64']), 'What changed in this version: Deposit first.'));
        Http::assertNotSent(fn (HttpRequest $r) => $r->url() === 'https://files.example.test/api/connect/v1/documents');
        $this->assertSame(2, $process->fresh()->currentVersion->files_version);
    }

    public function test_a_document_deleted_in_dot_files_is_filed_again_as_a_new_one(): void
    {
        $process = $this->approve();
        $this->artisan('processes:sync-work')->assertSuccessful();

        Http::swap(new Factory);
        Http::fake([
            'files.example.test/api/connect/v1/documents/*/links' => Http::response([], 201),
            'files.example.test/api/connect/v1/documents/*/versions' => Http::response(['error' => 'not_found'], 404),
            'files.example.test/api/connect/v1/documents' => Http::response(['uuid' => 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee', 'version' => 1], 201),
        ]);
        $process = $this->approve('Taking on a new client', $process);
        $this->artisan('processes:sync-work')->assertSuccessful();

        $this->assertSame('eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee', $process->fresh()->files_document_uuid);
        $this->assertSame(ProcessDocuments::FILED, $process->fresh()->currentVersion->files_status);
    }

    public function test_a_person_dot_files_refuses_is_told_and_someone_who_approves_can_try_again(): void
    {
        $this->fakeFiles(403, ['error' => 'no_access']);
        $process = $this->approve();
        $this->artisan('processes:sync-work')->assertSuccessful();

        $version = $process->fresh()->currentVersion;
        $this->assertSame(ProcessDocuments::REFUSED, $version->files_status);
        $this->actingAs($this->owner)->get(route('business.processes.show', [$this->team, $process]))
            ->assertOk()->assertSee('Dot.Files did not let '.e($this->owner->name).' add documents', false)->assertSee('Try again');

        // A member cannot send it again; someone who approves can.
        $this->actingAs($this->member)->post(route('business.processes.document', [$this->team, $process]))->assertForbidden();
        $this->fakeFiles();
        $this->actingAs($this->owner)->post(route('business.processes.document', [$this->team, $process]))->assertRedirect()->assertSessionHas('status');
        $this->artisan('processes:sync-work')->assertSuccessful();

        $this->assertSame(ProcessDocuments::FILED, $version->fresh()->files_status);
        $this->assertNull($version->fresh()->files_note);
    }

    public function test_a_business_that_never_opened_dot_files_is_told_to_open_it_first(): void
    {
        $this->fakeFiles(404, ['error' => 'not_found']);
        $process = $this->approve();
        $this->artisan('processes:sync-work')->assertSuccessful();

        $this->assertStringContainsString('has not opened Dot.Files yet', (string) $process->fresh()->currentVersion->files_note);
    }

    public function test_dot_files_down_is_tried_again_later(): void
    {
        $this->fakeFiles(503, ['error' => 'access_unconfirmed']);
        $process = $this->approve();
        $this->artisan('processes:sync-work')->assertSuccessful();

        $version = $process->fresh()->currentVersion;
        $this->assertSame(ProcessDocuments::SENDING, $version->files_status);
        $this->assertSame(1, $version->files_tries);
        $this->assertTrue($version->files_next_try_at->isFuture());

        $this->fakeFiles();
        $version->forceFill(['files_next_try_at' => now()->subMinute()])->save();
        $this->artisan('processes:sync-work')->assertSuccessful();
        $this->assertSame(ProcessDocuments::FILED, $version->fresh()->files_status);
    }

    public function test_nothing_is_sent_when_switched_off_or_without_dot_files_and_what_was_filed_stays_reachable(): void
    {
        config(['connect.process_documents' => false]);
        $process = $this->approve();
        $this->artisan('processes:sync-work')->assertSuccessful();

        $this->assertNull($process->currentVersion->files_status);
        Http::assertNothingSent();
        $this->actingAs($this->owner)->get(route('business.processes.show', [$this->team, $process]))->assertOk()->assertDontSee('Procedure document');

        // Filed earlier, then switched off: the link stays, no button to send.
        $process->forceFill(['files_document_uuid' => self::DOC, 'files_document_url' => 'https://files.example.test/o/'.self::DOC])->save();
        $this->actingAs($this->owner)->get(route('business.processes.show', [$this->team, $process]))->assertOk()
            ->assertSee('Open in Dot.Files')->assertDontSee('Save it to Dot.Files');

        config(['connect.process_documents' => true]);
        PlatformEntitlement::query()->delete();
        $this->actingAs($this->owner)->post(route('business.processes.document', [$this->team, $process]))->assertRedirect()
            ->assertSessionHas('status', 'Saving procedures to Dot.Files is not available for this business.');
        $this->assertNull(BusinessProcessVersion::firstOrFail()->files_status);
    }
}
