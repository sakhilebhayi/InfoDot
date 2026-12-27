<?php

namespace App\Http\Controllers;

use App\Models\ProcessTemplate;
use App\Models\User;
use App\Services\Processes\ProcessService;
use App\Services\Processes\TemplateReview;
use App\Support\Processes\PlatformActions;
use App\Support\Processes\ProcessShape;
use App\Support\TeamRoles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The process template review queue (knowledge to execution, Phase 2): every template is read, corrected if needed and published here before
 * any business sees it. Moderators and platform administrators with two-factor only; a 404 for everyone else.
 */
class TemplateReviewController extends Controller
{
    private const MESSAGES = [
        'steps.required' => 'A template needs at least one step.',
        'steps.*.title.required' => 'Every step needs a title.',
    ];

    public function __construct(private readonly TemplateReview $review) {}

    public function index(Request $request): View
    {
        $this->reviewer($request);
        $all = ProcessTemplate::orderBy('title')->get(['id', 'slug', 'title', 'function', 'journey_level', 'status', 'version', 'reviewed_at']);

        return view('business.processes.review', [
            'groups' => [
                'Waiting for review' => $all->where('status', ProcessTemplate::IN_REVIEW)->values(),
                'Published' => $all->where('status', ProcessTemplate::PUBLISHED)->values(),
                'Withdrawn' => $all->where('status', ProcessTemplate::WITHDRAWN)->values(),
            ],
        ]);
    }

    public function edit(Request $request, ProcessTemplate $template): View
    {
        $this->reviewer($request);

        return view('business.processes.review-template', ['template' => $template, 'roleNames' => BusinessProcessController::roles()]);
    }

    public function update(Request $request, ProcessTemplate $template): RedirectResponse
    {
        $reviewer = $this->reviewer($request);

        $this->dropEmptySteps($request);
        $data = $this->normalised($request->validate(self::rules(), self::MESSAGES));

        $moved = $this->review->setJourneyLevel($reviewer, $template, ProcessShape::journeyLevel($data['journey_level'] ?? null));
        unset($data['journey_level']);
        $changed = $this->review->edit($reviewer, $template, $data);

        $status = match (true) {
            $changed => 'Saved as version '.$template->version.'. It is waiting for review.',
            $moved => 'Moved to level '.$template->journeyLevelName().'.',
            default => 'No changes.',
        };

        return redirect()->route('process-templates.review.edit', $template)->with('status', $status);
    }

    public function publish(Request $request, ProcessTemplate $template): RedirectResponse
    {
        $reviewer = $this->reviewer($request);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $this->review->publish($reviewer, $template, $data['note'] ?? null);

        return redirect()->route('process-templates.review')->with('status', '“'.$template->title.'” is published.');
    }

    public function publishAll(Request $request): RedirectResponse
    {
        $reviewer = $this->reviewer($request);
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $result = $this->review->publishAll($reviewer, array_map('intval', $data['ids']), $data['note'] ?? null);

        $status = $result['published'] === 1 ? '1 template is published.' : $result['published'].' templates are published.';
        if ($result['left'] !== []) {
            $status .= ' Left in review, because you drafted them or they have no source address: '.implode(', ', $result['left']).'.';
        }

        return redirect()->route('process-templates.review')->with('status', $status);
    }

    public function withdraw(Request $request, ProcessTemplate $template): RedirectResponse
    {
        $reviewer = $this->reviewer($request);
        $data = $request->validate(['note' => ['required', 'string', 'min:5', 'max:1000']]);
        $this->review->withdraw($reviewer, $template, $data['note']);

        return redirect()->route('process-templates.review')->with('status', '“'.$template->title.'” is withdrawn.');
    }

    private function reviewer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && TemplateReview::canReview($user), 404);

        return $user;
    }

    /** Steps marked for removal, or with neither a title nor instructions, are dropped before the form is checked. */
    private function dropEmptySteps(Request $request): void
    {
        $filled = fn ($v) => is_string($v) && trim($v) !== '';
        $request->merge(['steps' => collect((array) $request->input('steps', []))
            ->filter(fn ($s) => is_array($s) && empty($s['remove']) && ($filled($s['title'] ?? null) || $filled($s['instructions'] ?? null)))
            ->map(fn (array $s) => array_diff_key($s, ['remove' => true]))
            ->values()->all()]);
    }

    /** @return array<string, mixed> */
    private static function rules(): array
    {
        return [
            ...ProcessShape::rules(),
            'title' => ['required', 'string', 'max:120'],
            'function' => ['required', Rule::in(array_keys(ProcessTemplate::FUNCTIONS))],
            'stage' => ['required', Rule::in(array_keys(ProcessShape::STAGES))],
            'journey_level' => ['nullable', 'integer', Rule::in(array_keys(ProcessShape::JOURNEY_LEVELS))],
            'summary' => ['required', 'string', 'max:400'],
            'dot_tools' => ['nullable', 'string', 'max:500'],
            'sources' => ['required', 'string', 'max:4000'],
            'review_months' => ['required', 'integer', Rule::in([3, 6, 12, 24])],
            'steps' => ['required', 'array', 'min:1', 'max:50'],
            'steps.*.title' => ['required', 'string', 'max:160'],
            'steps.*.instructions' => ['nullable', 'string', 'max:2000'],
            'steps.*.needs' => ['nullable', 'string', 'max:500'],
            'steps.*.role' => ['nullable', Rule::in(array_keys(BusinessProcessController::roles()))],
            'steps.*.due_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'steps.*.approval' => ['nullable', 'boolean'],
            'steps.*.action' => ['nullable', Rule::in(array_keys(PlatformActions::ACTIONS))],
        ];
    }

    /**
     * The checked form, cleaned for storing: blank text is null, the older maturity follows the stage, each step is tidied.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalised(array $data): array
    {
        $blank = fn ($v) => is_string($v) && trim($v) !== '' ? trim($v) : null;
        foreach ([...array_keys(ProcessShape::SECTIONS), 'dot_tools'] as $field) {
            $data[$field] = $blank($data[$field] ?? null);
        }
        // The stage is what a reader sees; the older maturity follows it, for links and reports that still use it.
        $data['maturity'] = (string) array_search($data['stage'], ProcessShape::STAGE_OF_MATURITY, true);
        $data['platforms'] = ProcessShape::platforms($data['platforms'] ?? []) ?: null;
        $data['indicators'] = ProcessShape::indicators($data['indicators'] ?? []) ?: null;
        $data['review_months'] = (int) $data['review_months'];
        $data['steps'] = array_map(fn (array $s) => [
            'title' => trim((string) $s['title']),
            'instructions' => $blank($s['instructions'] ?? null),
            'needs' => $blank($s['needs'] ?? null),
            'role' => in_array($s['role'] ?? null, [TeamRoles::OWNER, ...TeamRoles::ASSIGNABLE], true) ? $s['role'] : null,
            'due_days' => isset($s['due_days']) && $s['due_days'] !== '' ? (int) $s['due_days'] : null,
            'approval' => filter_var($s['approval'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'level' => ProcessShape::level($s['level'] ?? null),
        ] + ProcessService::withAction($s['action'] ?? null), $data['steps']);

        return $data;
    }
}
