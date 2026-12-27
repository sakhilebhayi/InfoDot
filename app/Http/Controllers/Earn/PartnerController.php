<?php

namespace App\Http\Controllers\Earn;

use App\Http\Controllers\Controller;
use App\Models\Gig;
use App\Models\PartnerBusiness;
use App\Models\PartnerCommission;
use App\Models\Team;
use App\Models\User;
use App\Services\Earn\EarnFeatures;
use App\Services\Earn\PartnerProgramme;
use App\Services\Earn\SellAService;
use App\Services\Gigs\GigPayments;
use App\Services\Gigs\GigRefused;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * R-76 P4: Become a Dot partner (joining, the partner link, naming a partner for a business, commission and payouts) and Sell what you know
 * (now Sell what you do as a service: a person's progress from a skill to customers who can find and book them). Each is a 404 until its feature is open.
 */
class PartnerController extends Controller
{
    public function __construct(private readonly EarnFeatures $features, private readonly PartnerProgramme $partners) {}

    public function sell(Request $request): View
    {
        $this->features->abortUnless('sell_what_you_know');
        $user = $request->user();

        // Owner, 2026-12-11: "Sell what you know" became "Sell what you do as a service", built on the Business Network and bookings.
        return view('earn.sell', ['progress' => $user instanceof User ? app(SellAService::class)->progress($user) : null]);
    }

    public function index(Request $request): View
    {
        $this->features->abortUnless('partners');
        $user = $request->user();
        $profile = $user instanceof User ? $this->partners->profile($user) : null;

        return view('earn.partners', [
            'profile' => $profile,
            'businesses' => $profile ? PartnerBusiness::with('team:id,name')->where('partner_user_id', $user->getKey())->orderByDesc('id')->get() : collect(),
            'totals' => $profile ? $this->partners->totals($user) : null,
            'commissions' => $profile ? PartnerCommission::with('team:id,name')->where('partner_user_id', $user->getKey())->orderByDesc('id')->limit(50)->get() : collect(),
            'paymentsReady' => app(GigPayments::class)->configured(),
            'banks' => $profile && app(GigPayments::class)->configured() ? app(GigPayments::class)->banks() : [],
        ]);
    }

    public function join(Request $request): RedirectResponse
    {
        $this->features->abortUnless('partners');
        $request->validate(['adult' => ['accepted'], 'terms' => ['accepted']], [
            'adult.accepted' => 'Partners are 18 or over. Tick the box to confirm you are.',
            'terms.accepted' => 'Please read and accept the partner terms.',
        ]);
        $this->partners->join($this->user($request));

        return redirect()->route('earn.partners')->with('status', 'Welcome. Your partner link is below.');
    }

    /** The partner link. Remembers the partner for the visitor for 30 days, then sends them to join InfoDot. Never needs a sign-in. */
    public function link(Request $request, string $code): RedirectResponse
    {
        $this->features->abortUnless('partners');
        $partner = $this->partners->byCode($code);
        abort_if($partner === null, 404);

        return redirect()->route('register', ['from' => 'partner'])
            ->withCookie(cookie((string) config('earn.partners.cookie'), $partner->code, 60 * 24 * (int) config('earn.partners.link_days'), null, null, null, true, false, 'lax'));
    }

    public function claim(Request $request, Team $team): RedirectResponse
    {
        $this->features->abortUnless('partners');
        $owner = $this->user($request);
        $data = $request->validate(['code' => ['required', 'string', 'max:16']]);

        if ($why = $this->partners->whyNotClaim($owner, $team)) {
            return back()->withErrors(['code' => $why]);
        }

        $partner = $this->partners->byCode($data['code']);

        if ($partner === null || $this->partners->link($team, $partner, 'claimed') === null) {
            return back()->withErrors(['code' => 'That partner code was not found, or it cannot be used for this business.']);
        }

        return back()->with('status', 'Your partner is recorded. Thank you for telling us.');
    }

    public function savePayout(Request $request): RedirectResponse
    {
        $this->features->abortUnless('partners');
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'bank_code' => ['required', 'string', 'max:32'], 'account_number' => ['required', 'string', 'regex:/\A\d{6,20}\z/']],
            ['account_number.regex' => 'An account number is 6 to 20 digits, with no spaces.']);

        try {
            $this->partners->savePayoutAccount($this->user($request), $data['name'], $data['bank_code'], $data['account_number']);
        } catch (GigRefused $refused) {
            return back()->withErrors(['account_number' => $refused->getMessage()]);
        }

        return redirect()->route('earn.partners')->with('status', 'Your payout account is saved.');
    }

    public function payout(Request $request): RedirectResponse
    {
        $this->features->abortUnless('partners');

        try {
            $total = $this->partners->requestPayout($this->user($request));
        } catch (GigRefused $refused) {
            return redirect()->route('earn.partners')->withErrors(['payout' => $refused->getMessage()]);
        }

        return redirect()->route('earn.partners')->with('status', Gig::money($total).' is on its way to your bank account.');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
