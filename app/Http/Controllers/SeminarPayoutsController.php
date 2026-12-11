<?php

namespace App\Http\Controllers;

use App\Models\SeminarHostAgreement;
use App\Models\SeminarHostDebt;
use App\Models\SeminarPayoutAccount;
use App\Models\SeminarSellerProfile;
use App\Services\Seminars\FinanceMarketplace;
use App\Services\Seminars\MarketplaceUnavailable;
use App\Support\Capture\Capture;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Where a host says where their ticket earnings are paid. The account number goes straight to Dot.Finance (and on to Paystack) and is
 * not stored, flashed or logged here: only Finance's id for the account and the last four digits are kept.
 */
class SeminarPayoutsController extends Controller
{
    public function __construct(private readonly FinanceMarketplace $finance) {}

    private function switchedOn(): void
    {
        abort_unless($this->finance->configured(), 404);
    }

    public function index(Request $request): View
    {
        $this->switchedOn();

        try {
            $banks = $this->finance->banks();
        } catch (MarketplaceUnavailable) {
            $banks = [];
        }

        return view('seminars.payouts', [
            'account' => SeminarPayoutAccount::where('user_id', $request->user()->id)->first(), 'banks' => $banks,
            'seller' => SeminarSellerProfile::where('user_id', $request->user()->id)->first(),
            'agreementApproved' => (bool) config('seminars.paid.agreement_approved'),
            'agreementVersion' => (string) config('seminars.paid.agreement_version', 'v1'),
            'agreementText' => config('seminars.paid.agreement_approved') ? Str::markdown((string) @file_get_contents(resource_path('markdown/host-agreement.md')), ['html_input' => 'strip', 'allow_unsafe_links' => false]) : null,
            'accepted' => SeminarHostAgreement::where('user_id', $request->user()->id)->where('version', config('seminars.paid.agreement_version', 'v1'))->first(),
            'debts' => SeminarHostDebt::where('user_id', $request->user()->id)->orderByDesc('id')->get(),
            'percent' => (int) config('seminars.paid.platform_percent', 10),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->switchedOn();
        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:100'],
            'settlement_bank' => ['required', 'string', 'max:24', 'regex:/^[A-Za-z0-9_-]+$/'],
            'account_number' => ['required', 'regex:/^\d{6,20}$/'],
        ]);

        try {
            $result = $this->finance->createPayoutAccount('u'.$request->user()->id, $data['business_name'], $data['settlement_bank'], $data['account_number']);
        } catch (MarketplaceUnavailable $e) {
            return back()->withInput($request->except('account_number'))->withErrors(['account_number' => $e->getMessage()]);
        }

        SeminarPayoutAccount::updateOrCreate(['user_id' => $request->user()->id], [
            'finance_account_id' => $result['id'], 'bank_code' => $result['bank_code'], 'account_last4' => $result['last4'], 'status' => $result['status'] === 'active' ? 'active' : 'disabled',
        ]);

        // A host who already accepted the current agreement does not have to accept it again for a new payout account: tell Finance.
        $accepted = SeminarHostAgreement::where('user_id', $request->user()->id)->where('version', config('seminars.paid.agreement_version', 'v1'))->exists();

        if ($accepted) {
            try {
                $this->finance->acceptAgreement($result['id'], (string) config('seminars.paid.agreement_version', 'v1'), 'u'.$request->user()->id);
            } catch (MarketplaceUnavailable) {
                // The next time they open this page they can accept again.
            }
        }

        return redirect()->route('seminars.payouts')->with('seminar_notice', 'Your payout account is saved (ending '.$result['last4'].').');
    }

    /** Who the seller is on receipts, and whether InfoDot may issue them for the host. */
    public function seller(Request $request): RedirectResponse
    {
        $this->switchedOn();
        // `412 345 6789` is read into its ten digits; seminar receipts are South African, so the South African shape applies.
        Capture::read($request, ['vat_number' => 'vat:ZA']);
        $data = $request->validate([
            'trading_name' => ['required', 'string', 'max:100'],
            'vat_number' => Capture::rule('vat:ZA', 30),
            'authorises_receipts' => ['nullable', 'boolean'],
        ]);

        SeminarSellerProfile::updateOrCreate(['user_id' => $request->user()->id], [
            'trading_name' => $data['trading_name'], 'vat_number' => $data['vat_number'] ?: null, 'authorises_receipts' => $request->boolean('authorises_receipts'),
        ]);

        return redirect()->route('seminars.payouts')->with('seminar_notice', 'Your seller details are saved.');
    }

    /** The host accepts the current version of the agreement. Recorded here and sent to Finance. */
    public function agreement(Request $request): RedirectResponse
    {
        $this->switchedOn();
        abort_unless(config('seminars.paid.agreement_approved'), 404);
        $request->validate(['accept' => ['accepted']], ['accept.accepted' => 'Tick the box to accept the agreement.']);
        $account = SeminarPayoutAccount::where('user_id', $request->user()->id)->where('status', 'active')->first();

        if ($account === null) {
            return back()->withErrors(['accept' => 'Set up where your earnings are paid first.']);
        }

        $version = (string) config('seminars.paid.agreement_version', 'v1');

        try {
            $this->finance->acceptAgreement((int) $account->finance_account_id, $version, 'u'.$request->user()->id);
        } catch (MarketplaceUnavailable $e) {
            return back()->withErrors(['accept' => $e->getMessage()]);
        }

        SeminarHostAgreement::firstOrCreate(['user_id' => $request->user()->id, 'version' => $version], ['accepted_at' => now()]);

        return redirect()->route('seminars.payouts')->with('seminar_notice', 'Thank you. You can now charge for seminars.');
    }
}
