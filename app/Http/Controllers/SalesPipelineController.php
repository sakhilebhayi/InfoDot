<?php

namespace App\Http\Controllers;

use App\Models\Enquiry;
use App\Models\Team;
use App\Rules\PhoneNumber;
use App\Services\Enquiries\SalesPipeline;
use App\Services\Journey\CustomerTries;
use App\Support\Capture\Country;
use App\Support\Capture\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Business Operating System R7, behind its switch: possible sales in the business's inbox. The owner and administrators see every one; a member
 * sees those given to them and the ones they added.
 */
class SalesPipelineController extends Controller
{
    public function __construct(private SalesPipeline $sales, private CustomerTries $tries) {}

    public function index(Request $request, Team $team): View
    {
        $this->open($request, $team);
        $user = $request->user();
        $manager = Gate::allows('updateProfile', $team);
        $f = $request->validate([
            'stage' => ['nullable', Rule::in(array_keys(Enquiry::SALE_STAGES))],
            'who' => ['nullable', 'in:mine,unassigned'],
        ]);

        $visible = $this->sales->visible($team, $user, $manager)
            ->when(($f['who'] ?? null) === 'mine', fn ($q) => $q->where('assigned_to', $user->id))
            ->when(($f['who'] ?? null) === 'unassigned', fn ($q) => $q->whereNull('assigned_to'));
        $rows = fn (string $stage) => (clone $visible)->where('sale_stage', $stage)->with(['customer:id,name', 'assignee:id,name', 'customerTeam:id,name'])->latest('updated_at')->latest('id');
        $stage = $f['stage'] ?? null;

        return view('inbox.sales', [
            'team' => $team,
            'manager' => $manager,
            'f' => $f,
            'totals' => $this->sales->totals($visible),
            // Every open stage with its newest rows, or one stage in full.
            'groups' => $stage === null ? collect(Enquiry::SALE_OPEN)->mapWithKeys(fn (string $s) => [$s => $rows($s)->limit(SalesPipeline::PER_STAGE)->get()])->all() : [],
            'page' => $stage === null ? null : $rows($stage)->paginate(25)->withQueryString(),
        ]);
    }

    public function create(Request $request, Team $team): View
    {
        $this->open($request, $team);

        return view('inbox.sales-add', ['team' => $team, 'months' => SalesPipeline::months(), 'ways' => $this->tries->choices($team, $request->user())]);
    }

    public function store(Request $request, Team $team): RedirectResponse
    {
        $this->open($request, $team);
        $country = $team->profile?->phoneCountry() ?? Country::HOME;
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:40', new PhoneNumber($country)],
            'email' => ['nullable', 'required_without:phone', 'string', 'email:rfc', 'max:190'],
            'source' => ['required', Rule::in(array_keys(Enquiry::LEAD_SOURCES))],
            'subject' => ['required', 'string', 'min:3', 'max:160'],
            'category' => ['required', Rule::in(SalesPipeline::KINDS)],
            'note' => ['nullable', 'string', 'max:'.config('enquiries.max_length')],
            ...$this->figures(),
            'way' => ['nullable', Rule::in($this->tries->choices($team, $request->user())->keys())],
        ], [
            'phone.required_without' => 'Give a phone number or an email address, so someone can get back to them.',
            'email.required_without' => 'Give a phone number or an email address, so someone can get back to them.',
        ], ['subject' => 'what they want', 'source' => 'how they asked']);

        $lead = $this->sales->add($team, $request->user(), [
            'name' => $data['name'], 'phone' => filled($data['phone'] ?? null) ? Phone::resolve($data['phone'], $country)->value : null, 'email' => $data['email'] ?? null,
            'source' => $data['source'], 'subject' => $data['subject'], 'category' => $data['category'],
            'value' => isset($data['value']) ? (int) $data['value'] : null, 'month' => $data['month'] ?? null, 'note' => $data['note'] ?? null, 'way' => isset($data['way']) ? (int) $data['way'] : null,
        ]);

        return redirect()->route('business.inbox.show', [$team, $lead])->with('status', 'Added. It is yours until someone gives it to another person.');
    }

    public function update(Request $request, Team $team, Enquiry $enquiry): RedirectResponse
    {
        $this->handles($request, $team, $enquiry);
        $data = $request->validate([
            // Empty takes an enquiry out of the list. A lead added by hand is nothing else, so it keeps a stage.
            'stage' => [$enquiry->isByHand() ? 'required' : 'nullable', Rule::in(array_keys(Enquiry::SALE_STAGES))],
            'reason' => ['nullable', 'required_if:stage,'.Enquiry::SALE_LOST, Rule::in(array_keys(Enquiry::SALE_LOST_REASONS))],
            ...$this->figures($enquiry),
            'way' => ['nullable', Rule::in([...$this->tries->choices($team, $request->user())->keys(), $enquiry->brought_by_run_id])],
        ], ['reason.required_if' => 'Choose why it was lost.']);

        if ($enquiry->lead_cleared_at !== null) {
            throw ValidationException::withMessages(['stage' => 'The details of this lead were removed, so it can no longer change.']);
        }

        $this->sales->set($enquiry, $request->user(), $data['stage'] ?? null, isset($data['value']) ? (int) $data['value'] : null, $data['month'] ?? null, $data['reason'] ?? null,
            // Left out of the form for somebody who may not see that work, so it stays as it is.
            $request->has('way') ? (isset($data['way']) ? (int) $data['way'] : null) : $enquiry->brought_by_run_id);

        return redirect()->route('business.inbox.show', [$team, $enquiry])->with('status', 'Sale saved.');
    }

    /** Someone asked to be forgotten, or should not have been added. */
    public function clear(Request $request, Team $team, Enquiry $enquiry): RedirectResponse
    {
        $this->handles($request, $team, $enquiry);
        abort_unless($enquiry->isByHand(), 404);
        $this->sales->clear($enquiry);

        return redirect()->route('business.inbox.sales', $team)->with('status', 'The person\'s details, the notes and their files were removed.');
    }

    /** @return array<string, list<mixed>> */
    private function figures(?Enquiry $enquiry = null): array
    {
        return [
            'value' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'month' => ['nullable', Rule::in(array_keys(SalesPipeline::months($enquiry?->sale_month)))],
        ];
    }

    private function open(Request $request, Team $team): void
    {
        abort_unless($this->sales->available() && ! $team->personal_team && $request->user()->belongsToTeam($team), 404);
    }

    private function handles(Request $request, Team $team, Enquiry $enquiry): void
    {
        abort_unless($this->sales->available() && ! $team->personal_team && $enquiry->team_id === $team->id && $request->user()->can('handle', $enquiry), 404);
    }
}
