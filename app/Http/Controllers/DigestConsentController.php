<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Digest\DigestConsent;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Business Growth Digest D2 (owner decisions 2026-12-15): the one-time invitation on the business home, and the one-click way out from
 * the email itself (a signed link, so it works without signing in and only for the person it was sent to).
 */
class DigestConsentController extends Controller
{
    public function __construct(private readonly DigestConsent $consent) {}

    public function answer(Request $request): RedirectResponse
    {
        $data = $request->validate(['answer' => ['required', 'in:yes,no']]);

        if ($data['answer'] === 'yes') {
            $this->consent->optIn($request->user(), 'invite');
            Toast::flash('You will get the Business Growth Digest. Change how it reaches you in your notification settings.');
        } else {
            $this->consent->declined($request->user(), 'invite');
            Toast::flash('Fine. You can turn the digest on any time in your notification settings.');
        }

        return back();
    }

    /** From a digest email: shows what the link does and asks once. */
    public function unsubscribe(int $user): View
    {
        abort_if(User::whereKey($user)->doesntExist(), 404);

        return view('digest.unsubscribe', ['done' => false]);
    }

    /** Stops the digest. Also the target of the List-Unsubscribe header's one-click POST. */
    public function confirm(int $user): View
    {
        $person = User::find($user);
        abort_if($person === null, 404);
        $this->consent->optOut($person, 'unsubscribe');

        return view('digest.unsubscribe', ['done' => true]);
    }
}
