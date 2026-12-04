<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SupportEnquiriesController;
use App\Models\SupportAttachment;
use App\Models\SupportEnquiry;
use App\Models\User;
use App\Services\Support\SupportAttachments;
use App\Services\Support\SupportDesk;
use App\Services\Support\SupportMailer;
use App\Services\Support\SupportRouting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The staff side of the support desk. Behind the platform administrator gate (sign-in, confirmed email, two-factor): nobody else can open any of it.
 * Every change goes through SupportDesk so it lands in the enquiry's audit trail.
 */
class SupportDeskController extends Controller
{
    public function __construct(private readonly SupportDesk $desk, private readonly SupportRouting $routing) {}

    public function index(Request $request): View
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
            'department' => ['nullable', Rule::in(array_keys($this->routing->departments()))],
            'platform' => ['nullable', 'string', 'max:40'],
            'status' => ['nullable', Rule::in(array_keys((array) config('support.statuses')))],
            'assigned' => ['nullable', 'string', 'max:20'],
        ]);

        $query = SupportEnquiry::query()->with('assignee:id,name')
            ->when($f['q'] ?? null, function ($q, $term) {
                $like = '%'.addcslashes(trim($term), '\\%_').'%';
                $q->where(fn ($w) => $w->where('reference', 'like', $like)->orWhere('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('subject', 'like', $like)->orWhere('business_name', 'like', $like));
            })
            ->when($f['department'] ?? null, fn ($q, $d) => $q->where('department', $d))
            ->when($f['platform'] ?? null, fn ($q, $p) => $q->where('platform', $p))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when(($f['assigned'] ?? null) === 'me', fn ($q) => $q->where('assigned_to', $request->user()->id))
            ->when(($f['assigned'] ?? null) === 'none', fn ($q) => $q->whereNull('assigned_to'));

        return view('admin.support.index', [
            'enquiries' => $query->latest('last_activity_at')->latest('id')->paginate(25)->withQueryString(),
            'f' => $f,
            'departments' => $this->routing->departments(),
            'platforms' => $this->routing->platforms(),
            'statuses' => (array) config('support.statuses'),
            'counts' => SupportEnquiry::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'notSent' => SupportEnquiry::whereIn('department_mail', ['failed', 'unrouted'])->count(),
        ]);
    }

    public function show(SupportEnquiry $enquiry): View
    {
        return view('admin.support.show', [
            'enquiry' => $enquiry->load(['assignee:id,name', 'attachments']),
            'thread' => $enquiry->messages()->with(['author:id,name', 'attachments'])->get(),
            'events' => $enquiry->events()->with('actor:id,name')->get(),
            'staff' => User::query()->get()->filter(fn (User $u) => $u->isPlatformAdmin())->values(),
            'statuses' => (array) config('support.statuses'),
            'recipient' => $this->routing->recipient($enquiry->routed_to),
        ]);
    }

    public function reply(Request $request, SupportEnquiry $enquiry, SupportAttachments $files, SupportMailer $mailer): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:5000'],
            'attachments' => ['nullable', 'array', 'max:'.(int) config('support.attachments.max_files')],
            'attachments.*' => ['file'],
        ], ['body.required' => 'Write the reply first.']);

        if ($problem = $files->problems((array) $request->file('attachments', []))) {
            return back()->withInput()->withErrors(['attachments' => $problem]);
        }

        $message = $this->desk->reply($enquiry, $request->user(), $data['body'], true, (array) $request->file('attachments', []));
        $sent = $mailer->tellThePerson($enquiry->fresh(), $message);

        return redirect()->route('admin.support.show', $enquiry)->with('status', $sent ? 'Your reply was saved and emailed to '.$enquiry->name.'.' : 'Your reply was saved, but the email to the person did not go. They will see it when they sign in; use Send again to retry.');
    }

    public function note(Request $request, SupportEnquiry $enquiry): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'min:2', 'max:5000']], ['body.required' => 'Write the note first.']);
        $this->desk->note($enquiry, $request->user(), $data['body']);

        return redirect()->route('admin.support.show', $enquiry)->with('status', 'Note saved. Only staff can see it.');
    }

    public function status(Request $request, SupportEnquiry $enquiry, SupportMailer $mailer): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys((array) config('support.statuses')))]]);
        $before = $enquiry->status;
        $this->desk->setStatus($enquiry, $request->user(), $data['status']);
        if ($before !== $enquiry->fresh()->status) {
            $mailer->tellStatus($enquiry->fresh());
        }

        return redirect()->route('admin.support.show', $enquiry)->with('status', 'Status is now '.config('support.statuses.'.$data['status']).'.');
    }

    public function assign(Request $request, SupportEnquiry $enquiry, SupportMailer $mailer): RedirectResponse
    {
        $data = $request->validate(['assignee' => ['nullable', 'integer', 'exists:users,id']]);
        $to = isset($data['assignee']) ? User::find($data['assignee']) : null;

        if ($to !== null && ! $to->isPlatformAdmin()) {
            return back()->withErrors(['assignee' => 'Choose someone from the list of staff.']);
        }

        $this->desk->assign($enquiry, $request->user(), $to);
        $mailer->tellAssignee($enquiry->fresh(), $to, $request->user());

        return redirect()->route('admin.support.show', $enquiry)->with('status', $to ? 'Assigned to '.$to->name.'.' : 'The enquiry is unassigned.');
    }

    public function resend(SupportEnquiry $enquiry, SupportMailer $mailer): RedirectResponse
    {
        $mailer->deliver($enquiry);
        $enquiry->refresh();
        $ok = ! $mailer->needsSending($enquiry) || $enquiry->department_mail === 'unrouted' && $enquiry->confirmation_mail === 'sent';

        return redirect()->route('admin.support.show', $enquiry)->with('status', $ok ? 'The emails for this enquiry were sent.' : 'Some emails still did not go. The enquiry is safe; check the mail settings and try again.');
    }

    public function attachment(Request $request, SupportEnquiry $enquiry, SupportAttachment $attachment): StreamedResponse
    {
        abort_unless($attachment->support_enquiry_id === $enquiry->id, 404);
        $this->desk->log($enquiry, $request->user(), 'attachment_opened', ['file' => $attachment->original_name]);

        return SupportEnquiriesController::download($attachment);
    }
}
