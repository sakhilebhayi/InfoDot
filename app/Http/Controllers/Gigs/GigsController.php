<?php

namespace App\Http\Controllers\Gigs;

use App\Http\Controllers\Controller;
use App\Models\Gig;
use App\Models\GigApplication;
use App\Models\GigBlock;
use App\Models\GigRating;
use App\Models\GigReport;
use App\Models\Team;
use App\Models\User;
use App\Services\Gigs\GigBoard;
use App\Services\Gigs\GigFeature;
use App\Services\Gigs\GigPayments;
use App\Services\Gigs\GigRefused;
use App\Services\Privacy\GigDataExporter;
use App\Support\Processes\Rhythm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The gig board (R-76 P1): browsing open gigs (signed out too), a gig's page, becoming an earner, the payout account, posting, and every step of a
 * gig's life. Every screen is a 404 until the `gigs` feature is available, except the data export, which is a right whether or not the board is
 * open. A gig the person may not see is a 404, never a 403, so gigs cannot be probed.
 */
class GigsController extends Controller
{
    public function __construct(private readonly GigBoard $board) {}

    public function index(Request $request): View
    {
        $this->open();
        $category = $request->query('category');
        $category = is_string($category) && array_key_exists($category, config('gigs.categories')) ? $category : null;
        $user = $request->user();

        // The open gigs this visitor may see; the list and the count behind each kind of work both come from it.
        $open = fn () => Gig::query()->openForApplications()
            ->whereDoesntHave('team.profile', fn ($q) => $q->whereNotNull('restricted_at'))
            ->when($user instanceof User, fn ($q) => $q->whereNotIn('team_id', GigBlock::where('user_id', $user->getKey())->select('team_id')));

        $gigs = $open()->with('team:id,uuid,name')->when($category, fn ($q) => $q->where('category', $category))
            ->orderBy('due_on')->orderByDesc('id')->paginate(30)->withQueryString();
        $kinds = $open()->selectRaw('category, count(*) as n')->groupBy('category')->pluck('n', 'category')->map(fn ($n) => (int) $n)->all();

        return view('gigs.index', ['gigs' => $gigs, 'category' => $category, 'kinds' => $kinds, 'whyNotEarner' => $user instanceof User ? $this->board->whyNotEarner($user) : null]);
    }

    public function show(Request $request, Gig $gig): View
    {
        $this->open();
        $user = $request->user();
        abort_unless($this->board->visibleTo($gig, $user instanceof User ? $user : null), 404);
        $this->board->releaseIfDue($gig);
        $gig->refresh()->load(['team', 'events', 'dispute']);

        $manages = $user instanceof User && $this->board->managesGig($user, $gig);
        $isEarner = $user instanceof User && $this->board->isEarner($user, $gig);

        return view('gigs.show', [
            'gig' => $gig, 'manages' => $manages, 'isEarner' => $isEarner,
            'canCommit' => $user instanceof User && $this->board->commitsMoneyFor($user, $gig),
            'applications' => $manages ? $gig->applications()->with('user:id,name')->whereIn('status', [GigApplication::PENDING, GigApplication::CHOSEN])->orderBy('id')->get() : collect(),
            'records' => $manages ? fn (User $u) => $this->board->earnerRecord($u) : null,
            'mine' => $user instanceof User ? GigApplication::where('gig_id', $gig->id)->where('user_id', $user->getKey())->first() : null,
            'whyNotEarner' => $user instanceof User ? $this->board->whyNotEarner($user) : 'Sign in to apply.',
            'canBePaid' => $user instanceof User && ($this->board->earnerProfile($user)?->canBePaid() ?? false),
            'myRating' => $user instanceof User ? GigRating::where('gig_id', $gig->id)->where('rater_user_id', $user->getKey())->first() : null,
            'paymentsReady' => app(GigPayments::class)->configured(),
        ]);
    }

    public function mine(Request $request): View
    {
        $this->open();
        $user = $this->user($request);

        $doing = Gig::with('team:id,name')->where('earner_user_id', $user->getKey())->orderByDesc('updated_at')->limit(100)->get();
        $teamIds = $user->allTeams()->filter(fn (Team $t) => ! $t->personal_team && ($user->ownsTeam($t) || $user->hasTeamRole($t, 'admin') || $user->hasTeamRole($t, 'manager')))->pluck('id');
        $posted = Gig::with('team:id,name')->whereIn('team_id', $teamIds)->withCount(['applications' => fn ($q) => $q->where('status', GigApplication::PENDING)])->orderByDesc('updated_at')->limit(100)->get();
        $this->board->releaseDue($doing->merge($posted));
        $applied = GigApplication::with('gig:id,uuid,title,status,team_id', 'gig.team:id,name')->where('user_id', $user->getKey())->whereIn('status', [GigApplication::PENDING, GigApplication::DECLINED])->latest()->limit(50)->get();

        return view('gigs.mine', ['doing' => $doing, 'posted' => $posted, 'applied' => $applied, 'profile' => $this->board->earnerProfile($user),
            'postable' => $user->allTeams()->filter(fn (Team $t) => $this->board->whyNotPost($user, $t) === null)->values()]);
    }

    // ------------------------------------------------------------------------------------------------------------------------------ earners

    public function earner(Request $request): View
    {
        $this->open();

        return view('gigs.earner', ['profile' => $this->board->earnerProfile($this->user($request))]);
    }

    public function becomeEarner(Request $request): RedirectResponse
    {
        $this->open();
        $request->validate(['adult' => ['accepted'], 'terms' => ['accepted']], [
            'adult.accepted' => 'The gig board is for people aged '.config('gigs.minimum_age').' or over. Tick the box to confirm you are.',
            'terms.accepted' => 'Please read and accept the gig terms.',
        ]);
        $this->board->becomeEarner($this->user($request));

        return redirect()->intended(route('gigs.index'))->with('status', 'You can now apply for gigs.');
    }

    public function payout(Request $request): View
    {
        $this->open();
        $user = $this->user($request);
        abort_if($this->board->earnerProfile($user) === null, 404);
        $payments = app(GigPayments::class);

        return view('gigs.payout', ['profile' => $this->board->earnerProfile($user), 'banks' => $payments->configured() ? $payments->banks() : [], 'ready' => $payments->configured()]);
    }

    public function savePayout(Request $request): RedirectResponse
    {
        $this->open();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'bank_code' => ['required', 'string', 'max:32'],
            'account_number' => ['required', 'string', 'regex:/\A\d{6,20}\z/'],
        ], ['account_number.regex' => 'An account number is 6 to 20 digits, with no spaces.']);

        try {
            $this->board->savePayoutAccount($this->user($request), $data['name'], $data['bank_code'], $data['account_number']);
        } catch (GigRefused $refused) {
            return back()->withErrors(['account_number' => $refused->getMessage()]);
        }

        return redirect()->route('gigs.mine')->with('status', 'Your payout account is saved.');
    }

    public function export(Request $request): StreamedResponse
    {
        $payload = app(GigDataExporter::class)->export($this->user($request));

        return response()->streamDownload(fn () => print (json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)), 'my-gig-data.json',
            ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    // ------------------------------------------------------------------------------------------------------------------------------ posting

    public function create(Request $request, Team $team): View
    {
        $this->open();
        $user = $this->user($request);
        abort_unless($user->belongsToTeam($team), 404);

        return view('gigs.create', ['team' => $team, 'why' => $this->board->whyNotPost($user, $team)]);
    }

    public function store(Request $request, Team $team): RedirectResponse
    {
        $this->open();
        $user = $this->user($request);
        abort_unless($user->belongsToTeam($team), 404);
        $min = (int) config('gigs.min_price_cents') / 100;
        $max = (int) config('gigs.max_price_cents') / 100;

        $data = $request->validate([
            'title' => ['required', 'string', 'min:6', 'max:120'],
            'brief' => ['required', 'string', 'min:30', 'max:3000'],
            'category' => ['required', Rule::in(array_keys(config('gigs.categories')))],
            'price' => ['required', 'numeric', "min:$min", "max:$max"],
            'due_on' => ['required', 'date', 'after_or_equal:'.Rhythm::today()->addDay()->toDateString(), 'before:'.Rhythm::today()->addMonths(3)->toDateString()],
        ], [
            'brief.min' => 'Say what you need in a little more detail, at least 30 characters, so people know exactly what to deliver.',
            'price.min' => "The smallest gig is R$min.",
            'price.max' => 'The largest gig is R'.number_format($max, 0, '.', ' ').'.',
            'due_on.after_or_equal' => 'Give at least a day to do the work.',
        ]);

        try {
            $gig = $this->board->post($user, $team, ['title' => $data['title'], 'brief' => $data['brief'], 'category' => $data['category'],
                'price_cents' => (int) round(((float) $data['price']) * 100), 'due_on' => $data['due_on']]);
        } catch (GigRefused $refused) {
            return back()->withInput()->withErrors(['gig' => $refused->getMessage()]);
        }

        return redirect()->route('gigs.show', $gig)->with('status', 'Your gig is on the board.');
    }

    // --------------------------------------------------------------------------------------------------------------------------- each step

    public function apply(Request $request, Gig $gig): RedirectResponse
    {
        $this->reachable($request, $gig);

        $data = $request->validate(['pitch' => ['required', 'string', 'min:20', 'max:600']], ['pitch.min' => 'Tell the business in a sentence or two why you can do this, at least 20 characters.']);

        return $this->act($request, $gig, fn (User $u) => $this->board->apply($u, $gig, $data['pitch']), 'Your application was sent.');
    }

    public function withdraw(Request $request, Gig $gig): RedirectResponse
    {
        return $this->act($request, $gig, fn (User $u) => $this->board->withdrawApplication($u, $gig), 'Your application was withdrawn.');
    }

    public function choose(Request $request, Gig $gig, GigApplication $application): RedirectResponse
    {
        $this->open();
        $user = $this->user($request);
        abort_unless($this->board->visibleTo($gig, $user), 404);

        try {
            return redirect()->away($this->board->choose($user, $gig, $application));
        } catch (GigRefused $refused) {
            return redirect()->route('gigs.show', $gig)->withErrors(['gig' => $refused->getMessage()]);
        }
    }

    public function pay(Request $request, Gig $gig): RedirectResponse
    {
        $this->open();
        $user = $this->user($request);
        abort_unless($this->board->visibleTo($gig, $user), 404);

        try {
            return redirect()->away($this->board->resumePayment($user, $gig));
        } catch (GigRefused $refused) {
            return redirect()->route('gigs.show', $gig)->withErrors(['gig' => $refused->getMessage()]);
        }
    }

    public function cancel(Request $request, Gig $gig): RedirectResponse
    {
        return $this->act($request, $gig, fn (User $u) => $this->board->cancel($u, $gig), 'The gig was cancelled.');
    }

    public function stepAway(Request $request, Gig $gig): RedirectResponse
    {
        return $this->act($request, $gig, fn (User $u) => $this->board->stepAway($u, $gig), 'You stepped away. Any held payment goes back to the business.');
    }

    public function deliver(Request $request, Gig $gig): RedirectResponse
    {
        $this->reachable($request, $gig);

        $data = $request->validate([
            'note' => ['required', 'string', 'min:10', 'max:3000'],
            'link' => ['nullable', 'url:https', 'max:500'],
        ], ['link.url' => 'The link must start with https://.']);

        return $this->act($request, $gig, fn (User $u) => $this->board->deliver($u, $gig, $data['note'], $data['link'] ?? null), 'Your work was handed in.');
    }

    public function accept(Request $request, Gig $gig): RedirectResponse
    {
        return $this->act($request, $gig, fn (User $u) => $this->board->accept($u, $gig), 'Accepted. The earner is being paid.');
    }

    public function changes(Request $request, Gig $gig): RedirectResponse
    {
        $this->reachable($request, $gig);

        $data = $request->validate(['note' => ['required', 'string', 'min:10', 'max:2000']]);

        return $this->act($request, $gig, fn (User $u) => $this->board->requestChanges($u, $gig, $data['note']), 'The earner was asked for changes.');
    }

    public function dispute(Request $request, Gig $gig): RedirectResponse
    {
        $this->reachable($request, $gig);

        $data = $request->validate(['reason' => ['required', 'string', 'min:20', 'max:3000']]);

        return $this->act($request, $gig, fn (User $u) => $this->board->openDispute($u, $gig, $data['reason']), 'A moderator will review this gig. The payment stays held until then.');
    }

    public function disputeReply(Request $request, Gig $gig): RedirectResponse
    {
        $this->reachable($request, $gig);

        $data = $request->validate(['reply' => ['required', 'string', 'min:10', 'max:3000']]);

        return $this->act($request, $gig, fn (User $u) => $this->board->replyToDispute($u, $gig, $data['reply']), 'Your side was added to the review.');
    }

    public function rate(Request $request, Gig $gig): RedirectResponse
    {
        $this->reachable($request, $gig);

        $data = $request->validate(['score' => ['required', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:500']]);

        return $this->act($request, $gig, fn (User $u) => $this->board->rate($u, $gig, (int) $data['score'], $data['comment'] ?? null), 'Thank you for rating.');
    }

    public function report(Request $request, Gig $gig): RedirectResponse
    {
        $this->reachable($request, $gig);

        $data = $request->validate(['about' => ['required', Rule::in(array_keys(GigReport::ABOUT))], 'reason' => ['required', 'string', 'min:10', 'max:2000']]);

        return $this->act($request, $gig, fn (User $u) => $this->board->report($u, $gig, $data['about'], $data['reason']), 'Thank you. A moderator will look at it.');
    }

    public function block(Request $request, Gig $gig): RedirectResponse
    {
        $user = $this->reachable($request, $gig);

        $data = $request->validate(['user' => ['nullable', 'integer']]);
        $manages = $this->board->managesGig($user, $gig);

        try {
            if ($manages) {
                $earner = User::find($data['user'] ?? 0);
                $applied = $earner && ($gig->applications()->where('user_id', $earner->getKey())->exists() || (int) $gig->earner_user_id === (int) $earner->getKey());

                if (! $applied) {
                    throw new GigRefused('You can block only someone who applied for or did one of your gigs.');
                }

                $this->board->blockEarner($user, $gig, $earner);
            } else {
                $this->board->blockBusiness($user, $gig);
            }
        } catch (GigRefused $refused) {
            // Any refusal is shown on the gig page; only a block that happened sends an earner back to the board.
            return redirect()->route('gigs.show', $gig)->withErrors(['gig' => $refused->getMessage()]);
        }

        return $manages
            ? redirect()->route('gigs.show', $gig)->with('status', 'Blocked. You will not be matched again.')
            : redirect()->route('gigs.index')->with('status', 'Blocked. You will not see this business\'s gigs again.');
    }

    private function act(Request $request, Gig $gig, \Closure $action, string $done): RedirectResponse
    {
        $user = $this->reachable($request, $gig);

        try {
            $action($user);
        } catch (GigRefused $refused) {
            return redirect()->route('gigs.show', $gig)->withErrors(['gig' => $refused->getMessage()]);
        }

        return redirect()->route('gigs.show', $gig)->with('status', $done);
    }

    /**
     * The board is open and the person may act on this gig: they can see it, or they applied for it. Checked before any input is
     * validated, so a closed board or a hidden gig answers "not found" whatever was sent.
     */
    private function reachable(Request $request, Gig $gig): User
    {
        $this->open();
        $user = $this->user($request);
        abort_unless($this->board->visibleTo($gig, $user) || $gig->applications()->where('user_id', $user->getKey())->exists(), 404);

        return $user;
    }

    private function open(): void
    {
        abort_unless(app(GigFeature::class)->available(), 404);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
