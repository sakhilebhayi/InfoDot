<?php

namespace App\Services\Processes;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessEvent;
use App\Models\ProcessRun;
use App\Models\Team;
use App\Models\User;
use App\Services\Connect\TokenIssuer;
use App\Services\Platforms\PlatformAccess;
use App\Support\EcosystemHandoff;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A business process started by a form (knowledge to execution, Phase 3, Dot.Forms).
 *
 * An owner or administrator picks one of the business's forms in Dot.Forms. InfoDot asks Dot.Forms, in that person's
 * name, to report each new copy; Dot.Forms checks that they may manage the form. Each copy reported starts one run of
 * the process in the linker's name, holding a link to the copy and never the answers. A copy reported twice starts one
 * run. When the linker may no longer start runs, or the version in use needs a person chosen for a step, nothing starts
 * and the history says why.
 */
class ProcessFormStarts
{
    public const PLATFORM = 'forms';

    public const SOURCE_PREFIX = 'forms:submission:';

    public function __construct(private TokenIssuer $tokens, private PlatformAccess $platforms, private ProcessService $processes, private ProcessAccess $access) {}

    /** Switched on here, Connect is on, and InfoDot may switch form starts in Dot.Forms. */
    public function isOn(): bool
    {
        return (bool) config('connect.form_starts')
            && (bool) config('connect.enabled')
            && in_array('starts.manage', (array) config('connect.connections.infodot.'.self::PLATFORM, []), true);
    }

    public function isOnFor(Team $team): bool
    {
        return $this->isOn() && $this->platforms->companyHolds($team, self::PLATFORM);
    }

    /**
     * The business's published forms this person may manage in Dot.Forms. Null when Dot.Forms could not be asked.
     *
     * @return list<array{id: string, title: string}>|null
     */
    public function forms(User $person, Team $team): ?array
    {
        $url = EcosystemHandoff::apiUrlFor(self::PLATFORM, '/api/connect/v1/records');

        if ($url === null) {
            return null;
        }

        try {
            $response = $this->client($person, $team, 'records.read')->get($url, ['type' => 'form', 'limit' => 50]);
        } catch (ConnectionException) {
            return null;
        }

        if (! $response->successful() || ! is_array($response->json('records'))) {
            return null;
        }

        $forms = [];

        foreach ($response->json('records') as $record) {
            if (is_array($record) && is_string($record['uuid'] ?? null) && is_string($record['label'] ?? null)) {
                $forms[] = ['id' => mb_substr($record['uuid'], 0, 40), 'title' => mb_substr($record['label'], 0, 200)];
            }
        }

        return $forms;
    }

    /**
     * Link the process to a form: Dot.Forms is asked to report its copies, in this person's name. Returns null when it
     * worked, or the sentence to show.
     */
    public function link(BusinessProcess $process, User $person, string $formId): ?string
    {
        $team = $process->team;
        $url = EcosystemHandoff::apiUrlFor(self::PLATFORM, '/api/connect/v1/process-start/forms/'.rawurlencode($formId));

        if ($url === null) {
            return 'Dot.Forms is not connected here yet, so no form can be linked. Try again later.';
        }

        // Dot.Forms forms have number ids: its record list sends the number as text in the field called "uuid", and its link
        // endpoint accepts digits only. Anything else did not come from that list (decided 2026-12-12).
        if (! ctype_digit($formId)) {
            return 'That form could not be linked. Choose it again from the list.';
        }

        try {
            $response = $this->client($person, $team, 'starts.manage')->put($url);
        } catch (ConnectionException) {
            return 'Dot.Forms could not be reached. Try again in a minute.';
        }

        if (! $response->successful()) {
            return match ($response->json('error')) {
                'no_access' => 'Dot.Forms says you cannot manage that form\'s copies, so it cannot start this process.',
                'not_found' => 'Dot.Forms does not have that form for this business any more.',
                default => 'Dot.Forms did not link the form. Try again in a minute.',
            };
        }

        $previous = $process->start_form_id;
        $process->forceFill([
            'start_form_id' => $formId,
            'start_form_title' => mb_substr((string) $response->json('label', 'a form'), 0, 200),
            'start_form_linked_by' => $person->id,
        ])->save();

        // A different form was linked before: Dot.Forms stops reporting it, unless another process still uses it.
        if ($previous !== null && $previous !== $formId) {
            $this->release($process, $person, $previous);
        }

        BusinessProcessEvent::record($process, $person, 'form_linked', ['form' => $process->start_form_title]);

        return null;
    }

    public function unlink(BusinessProcess $process, User $person): void
    {
        $formId = $process->start_form_id;

        if ($formId === null) {
            return;
        }

        $title = $process->start_form_title;
        $process->forceFill(['start_form_id' => null, 'start_form_title' => null, 'start_form_linked_by' => null])->save();
        $this->release($process, $person, $formId);
        BusinessProcessEvent::record($process, $person, 'form_unlinked', ['form' => $title]);
    }

    /**
     * Dot.Forms reported a copy. Starts one run for each process of the business linked to that form.
     *
     * @param  array{form: string, submission: string, form_title: string, link: ?string}  $copy
     * @return array{started: int, refused: int}
     */
    public function start(Team $team, array $copy): array
    {
        $started = 0;
        $refused = 0;

        $processes = BusinessProcess::where('team_id', $team->id)->where('start_form_id', $copy['form'])->get();

        foreach ($processes as $process) {
            $source = self::SOURCE_PREFIX.$copy['submission'].':process:'.$process->id;

            if (ProcessRun::where('source', $source)->exists()) {
                continue;
            }

            $linker = $process->start_form_linked_by !== null ? User::find($process->start_form_linked_by) : null;

            if ($linker === null || ! $this->access->canStartRun($linker, $process)) {
                $refused++;
                BusinessProcessEvent::record($process, null, 'form_start_refused', ['form' => $copy['form_title'], 'why' => 'The person who linked the form can no longer start this process. Link the form again.']);

                continue;
            }

            try {
                $run = $this->processes->startRun($process, $linker, 'Form copy '.$copy['submission'], []);
            } catch (ValidationException $refusal) {
                $refused++;
                BusinessProcessEvent::record($process, null, 'form_start_refused', ['form' => $copy['form_title'], 'why' => (string) collect($refusal->errors())->flatten()->first()]);

                continue;
            }

            try {
                $run->forceFill(['source' => $source, 'source_label' => $copy['form_title'], 'source_url' => $this->safeLink($copy['link'])])->save();
            } catch (QueryException) {
                // The same copy, reported twice at once: the other report already started its run.
                $run->steps()->delete();
                $run->delete();

                continue;
            }

            BusinessProcessEvent::record($process, null, 'run_started_by_form', ['form' => $copy['form_title']], $run);
            $started++;
        }

        return ['started' => $started, 'refused' => $refused];
    }

    /** Only a link to Dot.Forms itself is kept. */
    private function safeLink(?string $link): ?string
    {
        $base = EcosystemHandoff::apiUrlFor(self::PLATFORM, '/');

        if ($link === null || $base === null) {
            return null;
        }

        $host = parse_url($base, PHP_URL_HOST);

        return is_string($host) && parse_url($link, PHP_URL_HOST) === $host && str_starts_with($link, 'https://') ? Str::limit($link, 500, '') : null;
    }

    private function release(BusinessProcess $process, User $person, string $formId): void
    {
        if (! $this->isOn() || BusinessProcess::where('team_id', $process->team_id)->where('start_form_id', $formId)->exists()) {
            return;
        }

        $url = EcosystemHandoff::apiUrlFor(self::PLATFORM, '/api/connect/v1/process-start/forms/'.rawurlencode($formId));

        if ($url === null) {
            return;
        }

        try {
            $response = $this->client($person, $process->team, 'starts.manage')->delete($url);

            if (! $response->successful() && $response->status() !== 404) {
                Log::warning('Dot.Forms did not stop reporting a form.', ['process' => $process->id, 'status' => $response->status()]);
            }
        } catch (ConnectionException) {
            // Copies still reported start nothing: no process is linked to the form here.
        }
    }

    private function client(User $person, Team $team, string $scope): PendingRequest
    {
        return Http::withToken($this->tokens->onBehalf('infodot', self::PLATFORM, [$scope], $person, $team))
            ->acceptJson()->asJson()->timeout(8);
    }
}
