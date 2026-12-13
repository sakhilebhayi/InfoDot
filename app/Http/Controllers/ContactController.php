<?php

namespace App\Http\Controllers;

use App\Models\SupportEnquiry;
use App\Rules\DeliverableEmailDomain;
use App\Services\Support\SupportAttachments;
use App\Services\Support\SupportDesk;
use App\Services\Support\SupportMailer;
use App\Services\Support\SupportNotices;
use App\Services\Support\SupportRouting;
use App\Support\BusinessTools;
use App\Support\Platforms;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The contact page. A message is saved first and emailed second: if the mail server is down the enquiry still exists, is shown to staff, and is
 * sent again later. Where it goes is decided by the department chosen from the list, never by anything typed.
 */
class ContactController extends Controller
{
    public function show(Request $request, SupportRouting $routing): View
    {
        $user = $request->user();

        return view('contact', [
            'departments' => $routing->departments(),
            'platforms' => $routing->platforms(),
            'token' => (string) Str::uuid(),
            'started' => Crypt::encryptString((string) now()->timestamp),
            'user' => $user,
            'prefillDepartment' => $request->query('about') && $routing->isDepartment((string) $request->query('about')) ? $request->query('about') : null,
            'prefillPlatform' => $request->query('platform') && array_key_exists((string) $request->query('platform'), $routing->platforms()) ? $request->query('platform') : null,
            'mailboxes' => $routing->mailboxes(),
            'maxFiles' => (int) config('support.attachments.max_files'),
            'maxMb' => (int) config('support.attachments.max_kb') / 1024,
        ]);
    }

    public function store(Request $request, SupportRouting $routing, SupportAttachments $files, SupportDesk $desk, SupportMailer $mailer): RedirectResponse
    {
        $data = $request->validate($this->rules($routing), $this->messages());

        // Already saved with this form? Show its thank-you page again. (A double click or a refresh makes one enquiry, not two.)
        if ($existing = SupportEnquiry::where('submission_token', $data['submission_token'])->first()) {
            return $this->toThanks($existing);
        }

        if ($this->tooQuick((string) $data['started'])) {
            return back()->withInput()->withErrors(['message' => 'That was sent too quickly after the page opened, so it looked automatic. Wait a few seconds and send it again.']);
        }
        if ($this->tooManyLinks((string) $data['message'])) {
            return back()->withInput()->withErrors(['message' => 'That message has more than four links. Remove some and send it again.']);
        }

        $key = 'support-email:'.sha1(mb_strtolower((string) $data['email']));
        if (RateLimiter::tooManyAttempts($key, (int) config('support.limits.per_email_per_hour'))) {
            return back()->withInput()->withErrors(['message' => 'You have sent several messages in the last hour. We have them, so there is no need to send more. Wait a while, or add to an enquiry you already have.']);
        }

        if ($problem = $files->problems((array) $request->file('attachments', []))) {
            return back()->withInput()->withErrors(['attachments' => $problem]);
        }

        $duplicate = SupportEnquiry::where('email', mb_strtolower((string) $data['email']))->where('created_at', '>', now()->subMinutes(10))
            ->whereRaw('lower(message) = ?', [mb_strtolower((string) $data['message'])])->first();
        if ($duplicate) {
            return $this->toThanks($duplicate);
        }

        RateLimiter::hit($key, 3600);

        $enquiry = $desk->submit($data, (array) $request->file('attachments', []), $request->user(), (string) $request->ip());

        // Saved. Only now is anything emailed, and a failure there is recorded on the enquiry, never shown as a failure to the person.
        $mailer->deliver($enquiry);
        app(SupportNotices::class)->received($enquiry);
        Toast::flash('Your message was sent. Your reference is '.$enquiry->reference.'.', 'ok', 'Sent');

        return $this->toThanks($enquiry);
    }

    /**
     * What the form accepts. The website field is one people never see: only a script fills it.
     *
     * @return array<string, mixed>
     */
    private function rules(SupportRouting $routing): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['bail', 'required', 'email:rfc', new DeliverableEmailDomain, 'max:190'],
            'business_name' => ['nullable', 'string', 'max:120'],
            'account_email' => ['nullable', 'email:rfc', 'max:190'],
            'department' => ['required', Rule::in(array_keys($routing->departments()))],
            'subject' => ['nullable', 'string', 'max:150'],
            'platform' => ['nullable', Rule::in(array_keys($routing->platforms()))],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'attachments' => ['nullable', 'array', 'max:'.(int) config('support.attachments.max_files')],
            'attachments.*' => ['file'],
            'submission_token' => ['required', 'uuid'],
            'started' => ['required', 'string'],
            'website' => ['nullable', 'max:0'],
        ];
    }

    /**
     * The messages people see when the form is refused.
     *
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'name.required' => 'Tell us your name, so we know who to reply to.',
            'name.min' => 'Enter your name: at least 2 characters.',
            'name.max' => 'Keep your name under 120 characters.',
            'email.required' => 'Enter the email address we should reply to.',
            'email.email' => 'That email address does not look right. Check it and try again.',
            'email.max' => 'That email address is too long: 190 characters at most.',
            'business_name.max' => 'Keep the business name under 120 characters.',
            'account_email.email' => 'The account email address does not look right. Check it, or leave it empty.',
            'account_email.max' => 'That account email address is too long: 190 characters at most.',
            'subject.max' => 'Keep the subject under 150 characters.',
            'department.required' => 'Choose who you would like to contact.',
            'department.in' => 'Choose someone from the list.',
            'platform.in' => 'Choose a platform from the list, or leave it empty.',
            'message.required' => 'Write your message so we know how to help.',
            'message.min' => 'Add a little more detail so we can help: at least 10 characters.',
            'message.max' => 'That message is too long. Keep it under 5,000 characters, or attach a file for the rest.',
        ];
    }

    private function toThanks(SupportEnquiry $enquiry): RedirectResponse
    {
        return redirect()->to(URL::temporarySignedRoute('contact.thanks', now()->addHours(2), ['reference' => $enquiry->reference]));
    }

    /** The thank-you page. Reached only by the signed link the submission redirects to, so a reference alone opens nothing. */
    public function thanks(Request $request, string $reference): View
    {
        $enquiry = SupportEnquiry::where('reference', $reference)->firstOrFail();

        return view('contact-thanks', [
            'enquiry' => $enquiry,
            'tools' => $this->tools(),
            'response' => (string) config('support.response_target'),
            'mailbox' => app(SupportRouting::class)->recipient($enquiry->routed_to),
        ]);
    }

    /** Live platforms people may open, with the words and logo InfoDot already uses for them. @return list<array<string, string>> */
    private function tools(): array
    {
        $out = [];

        // The ones most people reach for first are shown first; the control room for mining is a specialist tool and is not advertised here.
        $first = ['files', 'tasks', 'projects', 'finance', 'hr', 'analytics', 'forms', 'mines'];
        $keys = collect(array_keys(Platforms::visible()))->sortBy(fn ($k) => (($i = array_search($k, $first, true)) === false ? 99 : $i))->values();

        foreach ($keys as $key) {
            if (! BusinessTools::shown((string) $key) || in_array($key, ['central'], true)) {
                continue;
            }
            $entry = BusinessTools::catalogue()[$key];
            $out[] = [
                'key' => (string) $key,
                'name' => (string) $entry['name'],
                'tagline' => (string) $entry['tagline'],
                'logo' => Vite::asset('resources/img/landing/platforms/'.$key.'.png'),
                'url' => (string) config('ecosystem.platforms.'.$key.'.url'),
            ];
        }

        return $out;
    }

    private function tooQuick(string $started): bool
    {
        try {
            $at = (int) Crypt::decryptString($started);
        } catch (\Throwable) {
            return true;
        }

        return now()->timestamp - $at < (int) config('support.limits.min_fill_seconds', 3);
    }

    private function tooManyLinks(string $message): bool
    {
        return preg_match_all('~https?://~i', $message) > 4;
    }
}
