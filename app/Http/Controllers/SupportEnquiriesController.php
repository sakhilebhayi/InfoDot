<?php

namespace App\Http\Controllers;

use App\Models\SupportAttachment;
use App\Models\SupportEnquiry;
use App\Models\SupportMessage;
use App\Models\User;
use App\Services\Support\SupportAttachments;
use App\Services\Support\SupportDesk;
use App\Services\Support\SupportMailer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A signed-in person's own enquiries and the conversation on each. Only enquiries made while signed in as them, or from their confirmed email
 * address, are theirs. Staff notes never reach this controller's views (publicMessages() is the only thread it reads).
 */
class SupportEnquiriesController extends Controller
{
    public function index(Request $request): View
    {
        return view('support.mine', [
            'enquiries' => $this->mine($request->user())->latest('last_activity_at')->latest('id')->paginate(15),
        ]);
    }

    public function show(Request $request, SupportEnquiry $enquiry): View
    {
        $this->authorizeOwner($request->user(), $enquiry);

        return view('support.show', [
            'enquiry' => $enquiry->load('attachments'),
            'thread' => $enquiry->publicMessages()->with(['author:id,name', 'attachments'])->get(),
            'maxFiles' => (int) config('support.attachments.max_files'),
        ]);
    }

    public function reply(Request $request, SupportEnquiry $enquiry, SupportDesk $desk, SupportAttachments $files, SupportMailer $mailer): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeOwner($user, $enquiry);

        $data = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:5000'],
            'attachments' => ['nullable', 'array', 'max:'.(int) config('support.attachments.max_files')],
            'attachments.*' => ['file'],
        ], ['body.required' => 'Write your reply first.']);

        if ($problem = $files->problems((array) $request->file('attachments', []))) {
            return back()->withInput()->withErrors(['attachments' => $problem]);
        }

        $message = $desk->reply($enquiry, $user, $data['body'], false, (array) $request->file('attachments', []));
        $mailer->tellStaff($enquiry->fresh(), $message);

        return redirect()->route('support.show', $enquiry)->with('status', 'Your reply was sent.');
    }

    public function attachment(Request $request, SupportEnquiry $enquiry, SupportAttachment $attachment): StreamedResponse
    {
        $this->authorizeOwner($request->user(), $enquiry);
        abort_unless($attachment->support_enquiry_id === $enquiry->id, 404);

        // A file attached to a staff note is not the person's to read.
        abort_if($attachment->support_message_id !== null && SupportMessage::whereKey($attachment->support_message_id)->where('internal', true)->exists(), 404);

        return $this->download($attachment);
    }

    /** @return Builder<SupportEnquiry> */
    private function mine(User $user)
    {
        return SupportEnquiry::query()->where(function ($q) use ($user) {
            $q->where('user_id', $user->id);
            if ($user->email_verified_at !== null) {
                $q->orWhere('email', mb_strtolower($user->email));
            }
        });
    }

    private function authorizeOwner(User $user, SupportEnquiry $enquiry): void
    {
        abort_unless($this->mine($user)->whereKey($enquiry->id)->exists(), 404);
    }

    public static function download(SupportAttachment $attachment): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($attachment->path()), 404);

        $name = preg_replace('/[^A-Za-z0-9._ -]+/', '_', $attachment->original_name) ?: 'attachment';

        return Storage::disk('local')->download($attachment->path(), $name, [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
        ]);
    }
}
