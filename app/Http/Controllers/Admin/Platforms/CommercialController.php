<?php

namespace App\Http\Controllers\Admin\Platforms;

use App\Http\Controllers\Admin\Platforms\Concerns\ActsAsAdministrator;
use App\Http\Controllers\Controller;
use App\Models\PlatformCatalogueEvent;
use App\Services\Commercial\BillingTestRecipients;
use App\Services\Commercial\CommercialMode;
use App\Services\Commercial\CommercialRefused;
use App\Services\Commercial\CommercialSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Whether InfoDot takes money (commercial readiness brief, section 7), for platform administrators (route middleware). Moving
 * between modes needs the target's name typed and a reason, and is kept in the audit trail. Nothing on this page charges anyone.
 */
class CommercialController extends Controller
{
    use ActsAsAdministrator;

    public function show(CommercialMode $mode, CommercialSettings $settings, BillingTestRecipients $recipients): View
    {
        return view('admin.platforms.commercial', [
            'settings' => $settings->all(),
            'testRecipients' => $recipients->all(),
            'savedHere' => $settings->savedHere(),
            'currencies' => CommercialSettings::CURRENCIES,
            'chosen' => $mode->chosen(),
            'current' => $mode->current(),
            'forcedOff' => $mode->forcedOff(),
            'next' => $mode->allowedNext(),
            'history' => PlatformCatalogueEvent::with('actor')->where('subject_type', CommercialMode::SUBJECT)->orderByDesc('id')->limit(20)->get(),
        ]);
    }

    public function update(Request $request, CommercialMode $mode): RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['required', Rule::in(CommercialMode::MODES)],
            'confirmation' => ['required', 'string', 'max:40'],
            'reason' => self::REASON,
        ], self::REASON_MESSAGES + ['confirmation.required' => 'Type the name of the mode to confirm.']);

        $back = redirect()->route('admin.platforms.commercial');

        try {
            $to = $mode->change($request->user(), $data['mode'], $data['confirmation'], $data['reason']);
        } catch (CommercialRefused $e) {
            return $back->withInput()->withErrors(['refused' => $e->getMessage()]);
        }

        return $back->with('status', 'InfoDot is now in '.CommercialMode::label($to).'.'.($mode->forcedOff() ? ' The emergency stop on the server still holds it in preparation mode.' : ''));
    }

    /** Commercial readiness C3: free places, prices, currency and grace days, kept in the audit trail. */
    public function updateSettings(Request $request, CommercialSettings $settings): RedirectResponse
    {
        $money = ['nullable', 'string', 'regex:/^\d{1,6}([.,]\d{1,2})?$/'];
        $data = $request->validate([
            'free_seats' => ['required', 'integer', 'min:1', 'max:'.max(1, (int) config('licensing.max_online_users', 100))],
            'monthly_price' => $money,
            'yearly_price' => $money,
            'currency' => ['nullable', Rule::in(CommercialSettings::CURRENCIES)],
            'grace_days' => ['required', 'integer', 'min:1', 'max:60'],
            'confirmation' => ['nullable', 'string', 'max:40'],
            'reason' => self::REASON,
        ], self::REASON_MESSAGES + [
            'free_seats.min' => 'Every company keeps at least one included place, the owner\'s.',
            'monthly_price.regex' => 'Write the monthly price in rand, like 98 or 98.00.',
            'yearly_price.regex' => 'Write the yearly price in rand, like 980 or 980.00.',
            'grace_days.max' => 'Grace can be at most 60 days.',
        ]);

        $back = redirect()->route('admin.platforms.commercial');

        try {
            $changed = $settings->change($request->user(), [
                CommercialSettings::FREE_SEATS => (int) $data['free_seats'],
                CommercialSettings::MONTHLY_PRICE => self::toCents($data['monthly_price'] ?? null),
                CommercialSettings::YEARLY_PRICE => self::toCents($data['yearly_price'] ?? null),
                CommercialSettings::CURRENCY => filled($data['currency'] ?? null) ? (string) $data['currency'] : null,
                CommercialSettings::GRACE_DAYS => (int) $data['grace_days'],
            ], $data['reason'], (string) ($data['confirmation'] ?? ''));
        } catch (CommercialRefused $e) {
            return $back->withInput()->withErrors(['refused' => $e->getMessage()]);
        }

        return $back->with('status', 'Saved. '.count($changed).' '.(count($changed) === 1 ? 'setting' : 'settings').' changed, and the change is in the audit trail.');
    }

    /** C5: the test addresses that may receive billing messages before InfoDot is live. One per line; an empty box clears the list. */
    public function updateTestRecipients(Request $request, BillingTestRecipients $recipients): RedirectResponse
    {
        $data = $request->validate([
            'emails' => ['nullable', 'string', 'max:2000'],
            'reason' => self::REASON,
        ], self::REASON_MESSAGES);

        $back = redirect()->route('admin.platforms.commercial');

        try {
            $now = $recipients->change($request->user(), preg_split('/[\s,;]+/', (string) ($data['emails'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [], $data['reason']);
        } catch (CommercialRefused $e) {
            return $back->withInput()->withErrors(['refused' => $e->getMessage()]);
        }

        return $back->with('status', $now === []
            ? 'Saved. No address may receive billing messages until InfoDot is live. The change is in the audit trail.'
            : 'Saved. '.count($now).' test '.(count($now) === 1 ? 'address' : 'addresses').' may receive billing messages until InfoDot is live. The change is in the audit trail.');
    }

    /** "98", "98.5" or "98,50" in rand to cents; empty means no price. */
    private static function toCents(?string $rand): ?int
    {
        if (blank($rand)) {
            return null;
        }

        [$whole, $part] = array_pad(explode('.', str_replace(',', '.', trim($rand)), 2), 2, '');

        return (int) $whole * 100 + (int) str_pad(substr($part, 0, 2), 2, '0');
    }
}
