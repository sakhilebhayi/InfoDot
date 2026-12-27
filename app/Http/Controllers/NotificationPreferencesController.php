<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Digest\DigestConsent;
use App\Services\Notifications\NotificationPreferences;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * What the signed-in person wants to hear and how (R-64 phase 8), and the one-click way out of the daily summary from the email itself (a signed link,
 * so it works without signing in and cannot be used by anyone who was not sent it).
 */
class NotificationPreferencesController extends Controller
{
    public function __construct(private readonly NotificationPreferences $preferences) {}

    public function show(Request $request): View
    {
        $user = $request->user();

        return view('notices.preferences', [
            'categories' => NotificationPreferences::shown(), 'chosen' => $this->preferences->for($user), 'modeWords' => NotificationPreferences::MODE_WORDS,
            'knowledgeInApp' => $user->wantsInAppNotices(),
            'journeyEmails' => $user->journey_emails_off_at === null,
            'digest' => ['on' => $user->digest_opted_in_at !== null, 'email' => (bool) $user->digest_email, 'in_app' => (bool) $user->digest_in_app],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'prefs' => ['nullable', 'array'],
            'prefs.*' => ['array'],
            'prefs.*.popup' => ['nullable', 'in:0,1'],
            'prefs.*.email' => ['nullable', 'string', 'max:12'],
            'knowledge_in_app' => ['nullable', 'in:0,1'],
            'journey_emails' => ['nullable', 'in:0,1'],
            'digest' => ['nullable', 'in:0,1'],
            'digest_email' => ['nullable', 'in:0,1'],
            'digest_in_app' => ['nullable', 'in:0,1'],
        ]);

        $this->preferences->save($request->user(), (array) ($data['prefs'] ?? []) + ['knowledge_in_app' => $data['knowledge_in_app'] ?? '0']);

        // Only when the switch was on the form: it always sends 0 or 1, so a request without it leaves the choice as it was.
        if (isset($data['journey_emails'])) {
            $request->user()->forceFill(['journey_emails_off_at' => $data['journey_emails'] === '1' ? null : ($request->user()->journey_emails_off_at ?? now())])->save();
        }

        // Business Growth Digest D2: only when its switch was on the form, so an older form leaves the choice as it was.
        if (isset($data['digest'])) {
            $consent = app(DigestConsent::class);
            $data['digest'] === '1'
                ? $consent->optIn($request->user(), 'settings', ($data['digest_email'] ?? '1') === '1', ($data['digest_in_app'] ?? '1') === '1')
                : $consent->optOut($request->user(), 'settings');
        }

        Toast::flash('Your notification settings are saved.');

        return redirect()->route('notices.preferences');
    }

    /** From the summary email: shows what the link does and asks once. */
    public function unsubscribe(Request $request, int $user): View
    {
        abort_if(User::whereKey($user)->doesntExist(), 404);

        return view('notices.unsubscribe', ['user' => $user, 'done' => false]);
    }

    /** Turns every summary off. Also the target of the List-Unsubscribe header's one-click POST. */
    public function confirmUnsubscribe(Request $request, int $user): View
    {
        $person = User::find($user);
        abort_if($person === null, 404);

        $this->preferences->turnSummariesOff($person);

        return view('notices.unsubscribe', ['user' => $user, 'done' => true]);
    }

    /** From a journey email: shows what the link does and asks once. */
    public function journeyUnsubscribe(Request $request, int $user): View
    {
        abort_if(User::whereKey($user)->doesntExist(), 404);

        return view('notices.journey-unsubscribe', ['done' => false]);
    }

    /** Turns the journey guidance emails off. Also the target of the List-Unsubscribe header's one-click POST. */
    public function journeyConfirm(Request $request, int $user): View
    {
        $person = User::find($user);
        abort_if($person === null, 404);

        if ($person->journey_emails_off_at === null) {
            $person->forceFill(['journey_emails_off_at' => now()])->save();
        }

        return view('notices.journey-unsubscribe', ['done' => true]);
    }
}
