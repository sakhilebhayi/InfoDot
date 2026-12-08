<?php

namespace App\Http\Controllers;

use App\Models\ProcessTemplate;
use App\Models\User;
use App\Services\Processes\TemplateReview;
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
    public function __construct(private readonly TemplateReview $review) {}

    public function index(Request $request): View
    {
        $this->reviewer($request);
        $all = ProcessTemplate::orderBy('title')->get(['id', 'slug', 'title', 'function', 'status', 'version', 'reviewed_at']);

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

        $filled = fn ($v) => is_string($v) && trim($v) !== '';
        $request->merge(['steps' => collect((array) $request->input('steps', []))
            ->filter(fn ($s) => is_array($s) && empty($s['remove']) && ($filled($s['title'] ?? null) || $filled($s['instructions'] ?? null)))
            ->map(fn (array $s) => array_diff_key($s, ['remove' => true]))
            ->values()->all()]);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'function' => ['required', Rule::in(array_keys(ProcessTemplate::FUNCTIONS))],
            'maturity' => ['required', Rule::in(array_keys(ProcessTemplate::MATURITY))],
            'summary' => ['required', 'string', 'max:400'],
            'purpose' => ['nullable', 'string', 'max:1000'],
            'trigger' => ['nullable', 'string', 'max:255'],
            'involved' => ['nullable', 'string', 'max:1000'],
            'resources' => ['nullable', 'string', 'max:1000'],
            'documents' => ['nullable', 'string', 'max:1000'],
            'dot_tools' => ['nullable', 'string', 'max:500'],
            'expected_outcome' => ['nullable', 'string', 'max:1000'],
            'measures' => ['nullable', 'string', 'max:1000'],
            'sources' => ['required', 'string', 'max:4000'],
            'review_months' => ['required', 'integer', Rule::in([3, 6, 12, 24])],
            'steps' => ['required', 'array', 'min:1', 'max:50'],
            'steps.*.title' => ['required', 'string', 'max:160'],
            'steps.*.instructions' => ['nullable', 'string', 'max:2000'],
            'steps.*.needs' => ['nullable', 'string', 'max:500'],
            'steps.*.role' => ['nullable', Rule::in(array_keys(BusinessProcessController::roles()))],
            'steps.*.due_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'steps.*.approval' => ['nullable', 'boolean'],
        ], [
            'steps.required' => 'A template needs at least one step.',
            'steps.*.title.required' => 'Every step needs a title.',
        ]);

        $blank = fn ($v) => is_string($v) && trim($v) !== '' ? trim($v) : null;
        foreach (['purpose', 'trigger', 'involved', 'resources', 'documents', 'dot_tools', 'expected_outcome', 'measures'] as $field) {
            $data[$field] = $blank($data[$field] ?? null);
        }
        $data['review_months'] = (int) $data['review_months'];
        $data['steps'] = array_map(fn (array $s) => [
            'title' => trim((string) $s['title']),
            'instructions' => $blank($s['instructions'] ?? null),
            'needs' => $blank($s['needs'] ?? null),
            'role' => in_array($s['role'] ?? null, [TeamRoles::OWNER, ...TeamRoles::ASSIGNABLE], true) ? $s['role'] : null,
            'due_days' => isset($s['due_days']) && $s['due_days'] !== '' ? (int) $s['due_days'] : null,
            'approval' => filter_var($s['approval'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ], $data['steps']);

        $changed = $this->review->edit($reviewer, $template, $data);

        return redirect()->route('process-templates.review.edit', $template)
            ->with('status', $changed ? 'Saved as version '.$template->version.'. It is waiting for review.' : 'No changes.');
    }

    public function publish(Request $request, ProcessTemplate $template): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $this->review->publish($this->reviewer($request), $template, $data['note'] ?? null);

        return redirect()->route('process-templates.review')->with('status', '“'.$template->title.'” is published.');
    }

    public function withdraw(Request $request, ProcessTemplate $template): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:5', 'max:1000']]);
        $this->review->withdraw($this->reviewer($request), $template, $data['note']);

        return redirect()->route('process-templates.review')->with('status', '“'.$template->title.'” is withdrawn.');
    }

    private function reviewer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && TemplateReview::canReview($user), 404);

        return $user;
    }
}
