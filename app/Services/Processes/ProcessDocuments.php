<?php

namespace App\Services\Processes;

use App\Http\Controllers\BusinessProcessController;
use App\Models\BusinessProcess;
use App\Models\BusinessProcessEvent;
use App\Models\BusinessProcessVersion;
use App\Models\Team;
use App\Models\User;
use App\Services\Connect\TokenIssuer;
use App\Services\Departments\DepartmentAccess;
use App\Services\Platforms\PlatformAccess;
use App\Support\EcosystemHandoff;
use App\Support\Processes\ProcessShape;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Knowledge to execution Phase 3 (Dot.Files): each approved version of a process is saved as the business's procedure
 * document in its Dot.Files library, through Files' document service (POST /api/connect/v1/documents, then a new version
 * of the same document for each later approval), in the name of the person who approved it, so Dot.Files applies that
 * person's own place in the library. The document is linked back to the process ("Used in" on its page in Dot.Files).
 *
 * Each version is sent with an Idempotency-Key made from the process and the version number, so a version sent twice
 * files once. Sending happens in `processes:sync-work`, every minute; a Files that cannot be reached is tried again with
 * growing gaps, and a refusal is recorded on the version in plain words with a way to try again. InfoDot keeps the
 * document's uuid and where it opens, never a copy of what Dot.Files holds.
 */
class ProcessDocuments
{
    public const SENDING = 'sending';

    public const FILED = 'filed';

    public const REFUSED = 'refused';

    public const UNREACHABLE = 'unreachable';

    public const SKIPPED = 'skipped';

    public const MAX_TRIES = 12;

    public const FOLDER = 'Procedures';

    public function __construct(private TokenIssuer $tokens, private PlatformAccess $platforms, private DepartmentAccess $departments) {}

    /** Saving procedures to Dot.Files is switched on here, Connect is on, and InfoDot may write documents there. */
    public function isOn(): bool
    {
        return (bool) config('connect.process_documents')
            && (bool) config('connect.enabled')
            && in_array('documents.write', (array) config('connect.connections.infodot.files', []), true);
    }

    /** Switched on, and this business holds Dot.Files. */
    public function isOnFor(Team $team): bool
    {
        return $this->isOn() && $this->platforms->companyHolds($team, 'files');
    }

    /** A version was approved: send it to Dot.Files in the approver's name, if the business keeps its documents there. */
    public function queue(BusinessProcessVersion $version, User $person): bool
    {
        $team = $version->process->team;

        // Dot.Files has its own access, so a private department's procedure stays here.
        if ($version->status !== BusinessProcessVersion::APPROVED || ! $this->isOnFor($team) || $this->departments->isPrivate($team, $version->process->department)) {
            return false;
        }

        $version->forceFill([
            'files_status' => self::SENDING, 'files_person_id' => $person->id, 'files_note' => null,
            'files_tries' => 0, 'files_next_try_at' => null,
        ])->save();

        return true;
    }

    /** Send the versions waiting for Dot.Files. Returns how many it took. */
    public function flush(int $limit = 50): int
    {
        if (! $this->isOn()) {
            return 0;
        }

        $filed = 0;
        $unreachable = 0;

        $waiting = BusinessProcessVersion::where('files_status', self::SENDING)
            ->where(fn ($q) => $q->whereNull('files_next_try_at')->orWhere('files_next_try_at', '<=', now()))
            ->with('process.team')->orderBy('id')->limit($limit)->get();

        foreach ($waiting as $version) {
            $outcome = $this->send($version);

            if ($outcome === self::FILED) {
                $filed++;
            } elseif ($outcome === self::UNREACHABLE && ++$unreachable >= 3) {
                break;
            }
        }

        return $filed;
    }

    /** What the business's procedure document says right now, for the process page. */
    public function state(BusinessProcess $process): ?BusinessProcessVersion
    {
        return $process->versions()->whereNotNull('files_status')->latest('number')->first();
    }

    /** One version to Dot.Files: file it (or add it as the next version), then link it to the process. */
    private function send(BusinessProcessVersion $version): string
    {
        $process = $version->process;
        $team = $process->team;

        // A newer version was approved before this one went: the newer one is the procedure now.
        if ((int) $process->current_version_id !== (int) $version->id) {
            return $this->finish($version, self::SKIPPED, 'A later version was approved before this one reached Dot.Files.');
        }

        // Its department became private while this waited.
        if ($this->departments->isPrivate($team, $process->department)) {
            return $this->finish($version, self::SKIPPED, 'This process is in a private department, so its procedure stays in InfoDot.');
        }

        $person = $version->files_person_id !== null ? User::find($version->files_person_id) : null;

        if ($person === null || ! $person->belongsToTeam($team)) {
            return $this->finish($version, self::REFUSED, 'The person who approved this version has left the business, so it was not saved to Dot.Files. Someone who approves processes can try again.');
        }

        if (! $this->platforms->companyHolds($team, 'files')) {
            return $this->finish($version, self::REFUSED, 'This business no longer has Dot.Files, so the procedure was not saved there.');
        }

        $existing = $process->files_document_uuid;
        $url = EcosystemHandoff::apiUrlFor('files', $existing === null ? '/api/connect/v1/documents' : '/api/connect/v1/documents/'.rawurlencode($existing).'/versions');

        if ($url === null) {
            return $this->retry($version, 'no trusted address for Dot.Files');
        }

        $body = ['content_b64' => base64_encode($this->document($version))];

        if ($existing === null) {
            $body += ['name' => $this->fileName($version), 'folder' => self::FOLDER];
        }

        try {
            $response = $this->client($person, $team)
                ->withHeaders(['Idempotency-Key' => "infodot:process:{$process->uuid}:v{$version->number}".($existing === null ? ':new' : ':next')])
                ->post($url, $body);
        } catch (ConnectionException) {
            return $this->retry($version, 'unreachable');
        }

        // The document was deleted in Dot.Files since the last version: file this one as a new document.
        if ($existing !== null && $response->status() === 404) {
            $process->forceFill(['files_document_uuid' => null, 'files_document_url' => null])->save();

            return $this->send($version->refresh());
        }

        if (! $response->successful()) {
            return $this->failed($version, $response, $person);
        }

        $uuid = (string) $response->json('uuid', $existing ?? '');

        if (preg_match('/^[A-Za-z0-9-]{1,64}$/', $uuid) !== 1) {
            Log::warning('Dot.Files filed a process document but did not say which.', ['version' => $version->id]);

            return $this->retry($version, 'no document uuid in the answer');
        }

        $process->forceFill(['files_document_uuid' => $uuid, 'files_document_url' => EcosystemHandoff::apiUrlFor('files', '/o/'.rawurlencode($uuid))])->save();
        $this->link($process, $person, $team, $uuid);

        $version->forceFill(['files_version' => (int) ($response->json('version') ?? $response->json('current_version') ?? 1)])->save();
        BusinessProcessEvent::record($process, $person, 'saved_to_files', ['version' => $version->number]);

        return $this->finish($version, self::FILED, null);
    }

    /** "Used in" on the document's page in Dot.Files. A failure here leaves the document filed; the next version links again. */
    private function link(BusinessProcess $process, User $person, Team $team, string $uuid): void
    {
        $url = EcosystemHandoff::apiUrlFor('files', '/api/connect/v1/documents/'.rawurlencode($uuid).'/links');

        if ($url === null) {
            return;
        }

        try {
            $response = $this->client($person, $team)->put($url, [
                'record_type' => 'business_process', 'record_uuid' => $process->uuid, 'relation' => 'procedure', 'label' => Str::limit($process->name, 250, ''),
            ]);

            if (! $response->successful()) {
                Log::info('Dot.Files did not link a procedure document to its process.', ['process' => $process->id, 'status' => $response->status()]);
            }
        } catch (ConnectionException) {
            // The document is filed; the link is made again with the next version.
        }
    }

    private function failed(BusinessProcessVersion $version, Response $response, User $person): string
    {
        $error = (string) $response->json('error', '');

        if ($response->status() === 404) {
            return $this->finish($version, self::REFUSED, 'This business has not opened Dot.Files yet, so there is no library to save the procedure in. Open Dot.Files once, then try again.');
        }

        if ($response->status() === 403 && $error === 'no_access') {
            return $this->finish($version, self::REFUSED, "Dot.Files did not let {$person->name} add documents to this business's library. They may need to open Dot.Files once, or have a role there that can add documents. Then try again.");
        }

        if (in_array($response->status(), [413, 422], true)) {
            Log::warning('Dot.Files did not accept a procedure document.', ['version' => $version->id, 'error' => $error]);

            return $this->finish($version, self::REFUSED, 'Dot.Files did not accept the procedure document as it is written.');
        }

        if (in_array($response->status(), [401, 403], true)) {
            Log::error('Dot.Files refused InfoDot\'s pass for a procedure document.', ['status' => $response->status(), 'error' => $error]);
        }

        // 409 in_progress, 429, 503 access_unconfirmed and server errors: try later.
        return $this->retry($version, 'HTTP '.$response->status().($error !== '' ? ' '.$error : ''));
    }

    private function retry(BusinessProcessVersion $version, string $why): string
    {
        $tries = $version->files_tries + 1;

        if ($tries >= self::MAX_TRIES) {
            Log::warning('A process document could not reach Dot.Files and was given up.', ['version' => $version->id, 'why' => $why]);
            $version->forceFill(['files_tries' => $tries])->save();

            return $this->finish($version, self::UNREACHABLE, 'Dot.Files could not be reached, so the procedure was not saved there. Try again later.');
        }

        // 1, 2, 4 ... minutes, at most an hour.
        $version->forceFill(['files_tries' => $tries, 'files_next_try_at' => now()->addSeconds(min(3600, 60 * (2 ** ($tries - 1))))])->save();

        return self::UNREACHABLE;
    }

    private function finish(BusinessProcessVersion $version, string $status, ?string $note): string
    {
        $version->forceFill(['files_status' => $status, 'files_note' => $note, 'files_next_try_at' => null])->save();

        return $status;
    }

    private function client(User $person, Team $team): PendingRequest
    {
        return Http::withToken($this->tokens->onBehalf('infodot', 'files', ['documents.write'], $person, $team))
            ->acceptJson()->asJson()->timeout(10);
    }

    private function fileName(BusinessProcessVersion $version): string
    {
        $name = trim((string) preg_replace('/[^\pL\pN ,()&\'_-]+/u', ' ', $version->name));
        $name = trim((string) preg_replace('/\s+/', ' ', $name));

        return Str::limit($name !== '' ? $name : 'Process', 200, '').' (procedure).txt';
    }

    /** The procedure as a plain text document: what it is for, its steps, and where it lives in InfoDot. */
    public function document(BusinessProcessVersion $version): string
    {
        $process = $version->process;
        $roles = BusinessProcessController::roles();

        $lines = $this->heading($version);
        array_push($lines, ...$this->sections($version, ['purpose', 'trigger', 'prerequisites', 'required_information', 'resources', 'involved', 'approvers', 'duration', 'documents']));

        array_push($lines, '', 'Steps', '-----');
        foreach ($version->stepsForLevel() as $i => $step) {
            array_push($lines, ...$this->step($i + 1, $step, $roles));
        }

        array_push($lines, ...$this->sections($version, ['expected_outcome', 'completion_criteria', 'measures', 'common_mistakes', ...ProcessShape::EXTRA_SECTIONS]));
        array_push($lines, ...$this->indicators($version), ...$this->platforms($version));

        array_push($lines, '', 'This document is saved from InfoDot each time a version is approved. Change the process in InfoDot, not here:',
            route('business.processes.show', [$process->team, $process]), '');

        return implode("\n", $lines);
    }

    /**
     * The name, underlined, then the version, who approved it, the owner, what changed and the level.
     *
     * @return list<string>
     */
    private function heading(BusinessProcessVersion $version): array
    {
        $lines = [$version->name, str_repeat('=', min(80, max(3, mb_strlen($version->name)))), ''];
        $lines[] = 'Version '.$version->number.', approved '.$version->approved_at?->format('j F Y').($version->approver ? ' by '.$version->approver->name : '').'.';

        if ($version->process->owner) {
            $lines[] = 'Owner: '.$version->process->owner->name.'.';
        }

        if ($version->change_summary) {
            $lines[] = 'What changed in this version: '.$version->change_summary;
        }

        $lines[] = 'Level: '.ProcessShape::levelName($version->level).'.';

        return $lines;
    }

    /**
     * Each filled section under its heading, underlined; an empty section is left out.
     *
     * @param  list<string>  $fields
     * @return list<string>
     */
    private function sections(BusinessProcessVersion $version, array $fields): array
    {
        $lines = [];

        foreach ($fields as $field) {
            $heading = ProcessShape::SECTIONS[$field]['label'];
            if (filled($text = $version->getAttribute($field))) {
                array_push($lines, '', $heading, str_repeat('-', mb_strlen($heading)), trim((string) $text));
            }
        }

        return $lines;
    }

    /**
     * One step: its number and title, then its facts, then what to have ready and how, indented.
     *
     * @param  array<string, mixed>  $step
     * @param  array<string, string>  $roles
     * @return list<string>
     */
    private function step(int $number, array $step, array $roles): array
    {
        $lines = ['', $number.'. '.$step['title']];

        foreach ($this->facts($step, $roles) as $fact) {
            $lines[] = '   '.$fact;
        }

        foreach (['Have ready' => $step['needs'] ?? null, 'How' => $step['instructions'] ?? null] as $label => $text) {
            if (filled($text)) {
                $lines[] = '   '.$label.':';

                foreach (preg_split('/\R/', trim((string) $text)) ?: [] as $line) {
                    $lines[] = '   '.$line;
                }
            }
        }

        return $lines;
    }

    /**
     * Who does the step, when it is due, whether it needs approval, and where it is done; only those it says.
     *
     * @param  array<string, mixed>  $step
     * @param  array<string, string>  $roles
     * @return array<int, string>
     */
    private function facts(array $step, array $roles): array
    {
        $who = isset($step['role']) && isset($roles[$step['role']]) ? $roles[$step['role']] : null;
        $days = isset($step['due_days']) ? (int) $step['due_days'] : null;

        return array_filter([
            $who ? 'Done by: '.$who : null,
            $days !== null ? 'Due: '.($days === 0 ? 'the day the run starts' : $days.' '.Str::plural('day', $days).' after the run starts') : null,
            ! empty($step['approval']) ? 'Needs approval: only the owner or an administrator marks it done' : null,
            isset($step['tool']) && $step['tool'] !== '' ? 'Done in: '.config("connect.work_labels.{$step['tool']}", 'Dot.'.Str::title((string) $step['tool'])).(isset($step['tool_kind']) ? ', as '.StepWork::record($step['tool_kind']) : '') : null,
        ]);
    }

    /** @return list<string> */
    private function indicators(BusinessProcessVersion $version): array
    {
        if (($indicators = $version->indicators ?? []) === []) {
            return [];
        }

        $lines = ['', 'What to measure', '---------------'];
        foreach ($indicators as $row) {
            $lines[] = '- '.$row['name'].(filled($row['unit'] ?? null) ? ' ('.$row['unit'].')' : '').(filled($row['how'] ?? null) ? ': '.$row['how'] : '');
        }

        return $lines;
    }

    /** @return list<string> */
    private function platforms(BusinessProcessVersion $version): array
    {
        $names = ProcessShape::platformChoices();
        $platforms = array_values(array_filter(array_map(fn ($k) => $names[$k] ?? null, $version->platforms ?? [])));

        return $platforms === [] ? [] : ['', 'Dot platforms that help', '-----------------------', implode(', ', $platforms)];
    }
}
