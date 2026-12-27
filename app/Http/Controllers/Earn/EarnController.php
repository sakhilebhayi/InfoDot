<?php

namespace App\Http\Controllers\Earn;

use App\Http\Controllers\Controller;
use App\Models\BusinessModelCopy;
use App\Models\BusinessPack;
use App\Models\BusinessPackRating;
use App\Models\BusinessPackSuggestion;
use App\Models\ChallengeEnrolment;
use App\Models\IdeaFinderResult;
use App\Models\PartnerCommission;
use App\Models\PartnerProfile;
use App\Models\StarterKit;
use App\Models\User;
use App\Services\Earn\EarnFeatures;
use App\Services\Earn\IdeaFinder;
use App\Services\Skills\SkillFinder;
use App\Support\Input;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Earn without an idea" (R-76 P2): the Earn page, the idea finder and the business packs. Each part is a 404 until its feature is open. The idea
 * finder works signed out; its answers live only in the session unless the person signs in and saves them.
 */
class EarnController extends Controller
{
    public function __construct(private readonly EarnFeatures $features, private readonly IdeaFinder $finder) {}

    public function index(Request $request): View
    {
        $open = array_filter([EarnFeatures::IDEA_FINDER, EarnFeatures::PACKS, EarnFeatures::GIGS, 'sell_what_you_know', 'partners', 'copy_a_business', 'first_income_challenge'], fn (string $k) => $this->features->available($k));
        abort_if($open === [], 404);
        $user = $request->user();
        $packsOpen = $this->features->available(EarnFeatures::PACKS);

        return view('earn.index', [
            'open' => array_values($open),
            'saved' => $user instanceof User ? IdeaFinderResult::where('user_id', $user->getKey())->orderByDesc('id')->get() : collect(),
            'packs' => $packsOpen ? BusinessPack::published()->orderBy('title')->get() : collect(),
            'doors' => $packsOpen ? $this->doors() : null,
            'lucky' => $packsOpen ? BusinessPack::published()->inRandomOrder()->first() : null,
        ]);
    }

    /**
     * How many packs sit behind each "what do you have" door, counted over everything published, so a door never promises more than it opens.
     *
     * @return array<string, int>
     */
    private function doors(): array
    {
        $published = BusinessPack::published()->get(['starts_with', 'budget_cents']);
        $doors = ['total' => $published->count(), 'nothing' => $published->where('budget_cents', 0)->count()];
        foreach (array_keys(BusinessPack::STARTS_WITH) as $key) {
            $doors[$key] = $published->where('starts_with', $key)->count();
        }

        return $doors;
    }

    // ---------------------------------------------------------------------------------------------------------------------------- idea finder

    public function finder(SkillFinder $skills): View
    {
        $this->features->abortUnless(EarnFeatures::IDEA_FINDER);

        return view('earn.finder', ['answers' => session('idea_finder.answers', []), 'fits' => $this->finder->facts(), 'bySkill' => $skills->open()->isNotEmpty()]);
    }

    public function find(Request $request): View
    {
        $this->features->abortUnless(EarnFeatures::IDEA_FINDER);
        $answers = $request->validate(IdeaFinder::rules(), ['skills.required' => 'Choose at least one thing you are good at.']);
        $matches = $this->finder->match($answers);
        $request->session()->put('idea_finder.answers', $answers);
        $request->session()->put('idea_finder.slugs', $matches->map(fn ($m) => $m['pack']->slug)->all());

        return view('earn.results', ['matches' => $matches, 'answers' => $answers, 'packsOpen' => $this->features->available(EarnFeatures::PACKS)]);
    }

    public function save(Request $request): RedirectResponse
    {
        $this->features->abortUnless(EarnFeatures::IDEA_FINDER);
        $answers = $request->session()->get('idea_finder.answers');

        if (! is_array($answers)) {
            return redirect()->route('earn.finder')->withErrors(['finder' => 'Answer the questions first, then save your ideas.']);
        }

        $this->finder->save($this->user($request), $answers, (array) $request->session()->get('idea_finder.slugs', []));
        $request->session()->forget(['idea_finder.answers', 'idea_finder.slugs']);

        return redirect()->route('earn')->with('status', 'Your ideas are saved. Only you can see them, and you can delete them at any time.');
    }

    public function forget(Request $request, int $result): RedirectResponse
    {
        IdeaFinderResult::where('user_id', $this->user($request)->getKey())->whereKey($result)->delete();

        return redirect()->route('earn')->with('status', 'Deleted.');
    }

    // ---------------------------------------------------------------------------------------------------------------------------------- packs

    public function packs(Request $request): View
    {
        $this->features->abortUnless(EarnFeatures::PACKS);
        $q = trim(Str::limit(Input::text($request->query('q', '')), 200, ''));
        $with = array_key_exists((string) $request->query('with'), BusinessPack::STARTS_WITH) ? (string) $request->query('with') : '';
        $nothing = $request->boolean('nothing');

        $packs = BusinessPack::published()
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('title', 'like', '%'.$q.'%')->orWhere('offer', 'like', '%'.$q.'%')->orWhere('who_buys', 'like', '%'.$q.'%')))
            ->when($with !== '', fn ($query) => $query->where('starts_with', $with))
            ->when($nothing, fn ($query) => $query->where('budget_cents', 0))
            ->orderBy('title')->get();

        return view('earn.packs', ['packs' => $packs, 'q' => $q, 'with' => $with, 'nothing' => $nothing, 'doors' => $this->doors(), 'lucky' => $packs->isEmpty() ? null : $packs->random()]);
    }

    public function pack(Request $request, BusinessPack $pack): View
    {
        $this->features->abortUnless(EarnFeatures::PACKS);
        abort_unless($pack->status === BusinessPack::PUBLISHED, 404);
        $user = $request->user();
        $ratings = BusinessPackRating::where('business_pack_id', $pack->id);

        return view('earn.pack', [
            'pack' => $pack,
            'ratingCount' => (clone $ratings)->count(),
            'ratingAverage' => round((float) (clone $ratings)->avg('score'), 1),
            'mine' => $user instanceof User ? (clone $ratings)->where('user_id', $user->getKey())->value('score') : null,
            'gigsOpen' => $this->features->available(EarnFeatures::GIGS),
            'another' => BusinessPack::published()->whereKeyNot($pack->getKey())->inRandomOrder()->first(),
        ]);
    }

    public function rate(Request $request, BusinessPack $pack): RedirectResponse
    {
        $this->features->abortUnless(EarnFeatures::PACKS);
        abort_unless($pack->status === BusinessPack::PUBLISHED, 404);
        $data = $request->validate(['score' => ['required', 'integer', 'between:1,5']]);
        BusinessPackRating::updateOrCreate(['business_pack_id' => $pack->id, 'user_id' => $this->user($request)->getKey()], ['score' => (int) $data['score']]);

        return redirect()->route('earn.pack', $pack)->with('status', 'Thank you for rating this pack.');
    }

    public function suggest(Request $request, BusinessPack $pack): RedirectResponse
    {
        $this->features->abortUnless(EarnFeatures::PACKS);
        abort_unless($pack->status === BusinessPack::PUBLISHED, 404);
        $data = $request->validate(['suggestion' => ['required', 'string', 'min:15', 'max:2000']], ['suggestion.min' => 'Say a little more, at least 15 characters, so the reviewers can act on it.']);
        $user = $this->user($request);

        if (BusinessPackSuggestion::where('user_id', $user->getKey())->where('created_at', '>=', now()->subDay())->count() >= 5) {
            return redirect()->route('earn.pack', $pack)->withErrors(['suggestion' => 'You have sent the most suggestions allowed in a day. Thank you; try again tomorrow.']);
        }

        BusinessPackSuggestion::create(['business_pack_id' => $pack->id, 'user_id' => $user->getKey(), 'suggestion' => $data['suggestion']]);

        return redirect()->route('earn.pack', $pack)->with('status', 'Thank you. A reviewer will read your suggestion before the pack is updated.');
    }

    /** A copy of what the idea finder and the packs hold about the signed-in person (POPIA section 23). */
    public function export(Request $request): StreamedResponse
    {
        $user = $this->user($request);
        $payload = [
            'saved_ideas' => IdeaFinderResult::where('user_id', $user->getKey())->get(['answers', 'pack_slugs', 'created_at'])->toArray(),
            'pack_ratings' => BusinessPackRating::where('user_id', $user->getKey())->get(['business_pack_id', 'score', 'updated_at'])->toArray(),
            'starter_kits' => StarterKit::with('team:id,name')->where('user_id', $user->getKey())->get()->map(fn ($k) => ['pack' => $k->pack_slug, 'business' => $k->team?->name, 'steps_ticked' => $k->ticked, 'created_at' => $k->created_at?->toIso8601String()])->all(),
            'partner' => PartnerProfile::where('user_id', $user->getKey())->first(['code', 'adult_confirmed_at', 'terms_version', 'terms_accepted_at', 'payout_last4'])?->toArray(),
            'partner_commissions' => PartnerCommission::where('partner_user_id', $user->getKey())->get(['payment_minor', 'commission_minor', 'status', 'hold_until', 'paid_at'])->toArray(),
            'challenge' => ChallengeEnrolment::where('user_id', $user->getKey())->first(['started_on', 'done', 'content_consent', 'first_income_at'])?->toArray(),
            'business_models_started' => BusinessModelCopy::where('user_id', $user->getKey())->get(['business_model_id', 'town', 'created_at'])->toArray(),
            'pack_suggestions' => BusinessPackSuggestion::where('user_id', $user->getKey())->get(['business_pack_id', 'suggestion', 'status', 'created_at'])->toArray(),
        ];

        return response()->streamDownload(fn () => print (json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)), 'my-earn-data.json',
            ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
