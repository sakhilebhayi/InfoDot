<?php

namespace App\Support\Processes;

use App\Models\Team;
use App\Models\User;
use App\Services\Platforms\PlatformAccess;

/**
 * Business journey, Phase C3: the register of things a process step can open on a Dot platform. Each entry is a page that exists on the
 * live platform today and that a signed-in person can open with no further choice (checked against each platform's code on its main
 * branch before it was listed; see docs/programme/business-journey/PLATFORM_ACTIONS.md). A step names one entry by key; the link goes
 * through InfoDot's launch page, so the person arrives signed in and in the company they are working for. Opening it never ticks the step.
 */
final class PlatformActions
{
    /** @var array<string, array{platform: string, label: string, path: string}> key => platform key, what the person does, in-platform path */
    public const ACTIONS = [
        'finance.new_customer' => ['platform' => 'finance', 'label' => 'Add the customer', 'path' => '/parties/create'],
        'finance.new_invoice' => ['platform' => 'finance', 'label' => 'Create the invoice', 'path' => '/sales/invoices/create'],
        'finance.new_quote' => ['platform' => 'finance', 'label' => 'Write the quote', 'path' => '/sales/quotes/create'],
        'docs.new_document' => ['platform' => 'docs', 'label' => 'Write a new document', 'path' => '/documents?new=1'],
        'files.upload' => ['platform' => 'files', 'label' => 'Upload and file the documents', 'path' => '/files'],
        'forms.new_form' => ['platform' => 'forms', 'label' => 'Create a form', 'path' => '/dashboard'],
        'hr.add_employee' => ['platform' => 'hr', 'label' => 'Add the employee', 'path' => '/employees/create'],
        'hr.new_leave_request' => ['platform' => 'hr', 'label' => 'Ask for leave', 'path' => '/leave-requests/create'],
        'hr.new_vacancy' => ['platform' => 'hr', 'label' => 'Open a vacancy', 'path' => '/hiring/roles/new'],
        'projects.new_project' => ['platform' => 'projects', 'label' => 'Start a project', 'path' => '/projects/create'],
        'sheet.new_spreadsheet' => ['platform' => 'sheet', 'label' => 'Start a spreadsheet', 'path' => '/spreadsheets/create'],
        'tasks.new_list' => ['platform' => 'tasks', 'label' => 'Create a task list', 'path' => '/lists/create'],
        'tasks.add_task' => ['platform' => 'tasks', 'label' => 'Add the tasks', 'path' => '/inbox'],
    ];

    /**
     * The library steps' pages from the actions file, applied to one template's steps: a step gets its page only while its title still
     * matches the file and it names none yet.
     *
     * @param  list<array<string, mixed>>  $steps
     * @return list<array<string, mixed>>
     */
    public static function applyLibrary(string $slug, array $steps): array
    {
        static $file = null;
        $file ??= (array) require database_path('processes/journey_actions.php');

        foreach ($file[$slug] ?? [] as [$position, $title, $key]) {
            if (isset($steps[$position]) && ($steps[$position]['title'] ?? null) === $title && ! isset($steps[$position]['action']) && self::key($key) !== null) {
                $steps[$position]['action'] = $key;
            }
        }

        return $steps;
    }

    /** @return array<string, string> key => "Label (Dot.Platform)", for an editor's choice */
    public static function choices(): array
    {
        $choices = [];
        foreach (self::ACTIONS as $key => $action) {
            $choices[$key] = $action['label'].' in '.self::platformName($action['platform']);
        }

        return $choices;
    }

    /** The key when it is in the register, otherwise null (an unknown or retired key is dropped, never shown). */
    public static function key(mixed $key): ?string
    {
        return is_string($key) && isset(self::ACTIONS[$key]) ? $key : null;
    }

    public static function platformName(string $platform): string
    {
        return (string) config("ecosystem.platforms.$platform.name", 'Dot.'.ucfirst($platform));
    }

    /**
     * What a step shows for its action, for this person and company: the link and its words, or null when the step names none.
     * A platform the company may not use links to its page in the catalogue, which says how to switch it on.
     *
     * @return array{url: string, text: string, held: bool}|null
     */
    public static function link(?string $key, User $user, Team $team): ?array
    {
        $action = $key !== null ? (self::ACTIONS[$key] ?? null) : null;

        if ($action === null) {
            return null;
        }

        $platform = $action['platform'];
        $name = self::platformName($platform);
        // A platform that is down or not on a trusted address is explained by the launch page itself.
        $held = ! app(PlatformAccess::class)->decideFor($user, $team, $platform)->refused();

        if (! $held) {
            return ['url' => route('platforms.show', $platform), 'text' => $name.' is not switched on for '.$team->name.'. See how to switch it on', 'held' => false];
        }

        return [
            'url' => route('platform.launch', ['platform' => $platform, 'redirect' => $action['path'], 'company' => $team->uuid]),
            'text' => $action['label'].' in '.$name,
            'held' => true,
        ];
    }
}
