<?php

namespace App\Http\Controllers\Earn;

use App\Http\Controllers\Controller;
use App\Models\BusinessModel;
use App\Models\BusinessPack;
use App\Models\Team;
use App\Models\User;
use App\Services\Earn\BusinessModels;
use App\Services\Earn\EarnFeatures;
use App\Services\Earn\FirstIncomeChallenge;
use App\Services\Earn\PackReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** R-76 P5: Copy a business that works, and the 30-day first-income challenge. Each is a 404 until its feature is open. */
class CopyAndChallengeController extends Controller
{
    public function __construct(private readonly EarnFeatures $features, private readonly BusinessModels $models, private readonly FirstIncomeChallenge $challenge) {}

    // ---------------------------------------------------------------------------------------------------------------------------- models

    public function models(): View
    {
        $this->features->abortUnless('copy_a_business');

        $models = BusinessModel::with('team:id,uuid,name')->where('status', 'published')->withCount('copies')->orderByDesc('published_at')->get();
        // While no business has shared, the page offers the reviewed packs instead of nothing (and only while packs are open).
        $packs = $models->isEmpty() && $this->features->available(EarnFeatures::PACKS) ? BusinessPack::published()->orderBy('title')->get() : collect();

        return view('earn.models', ['models' => $models, 'packs' => $packs]);
    }

    public function model(Request $request, BusinessModel $model): View
    {
        $this->features->abortUnless('copy_a_business');
        abort_unless($model->status === 'published' && $model->team !== null && ! $model->team->isRestricted(), 404);
        $user = $request->user();

        return view('earn.model', ['model' => $model->loadCount('copies'), 'copied' => $user instanceof User && $model->copies()->where('user_id', $user->getKey())->exists()]);
    }

    public function copy(Request $request, BusinessModel $model): RedirectResponse
    {
        $this->features->abortUnless('copy_a_business');
        abort_unless($model->status === 'published', 404);
        $data = $request->validate(['town' => ['nullable', 'string', 'max:80']]);
        $this->models->copy($this->user($request), $model, $data['town'] ?? null);

        return redirect()->route('earn.model', $model)->with('status', 'Noted. Start with the pack and starter kit closest to this business, and credit '.$model->team->name.' when you tell its story.');
    }

    public function share(Request $request, Team $team): View
    {
        $this->features->abortUnless('copy_a_business');
        $user = $this->user($request);
        abort_unless($user->belongsToTeam($team), 404);

        return view('earn.share', ['team' => $team, 'why' => $this->models->whyNotShare($user, $team), 'model' => BusinessModel::where('team_id', $team->getKey())->first()]);
    }

    public function submit(Request $request, Team $team): RedirectResponse
    {
        $this->features->abortUnless('copy_a_business');
        $user = $this->user($request);
        abort_unless($user->belongsToTeam($team), 404);
        $data = $request->validate([
            'headline' => ['required', 'string', 'max:160'], 'what_they_sell' => ['required', 'string', 'min:20', 'max:3000'], 'startup_costs' => ['required', 'string', 'max:3000'],
            'where_they_buy' => ['required', 'string', 'max:3000'], 'first_month' => ['required', 'string', 'max:3000'], 'lessons' => ['nullable', 'string', 'max:3000'],
            'consent' => ['accepted'],
        ], ['consent.accepted' => 'Confirm that you want to publish this and that the figures are your own.']);

        if ($why = $this->models->whyNotShare($user, $team)) {
            return back()->withErrors(['model' => $why]);
        }

        $this->models->submit($user, $team, $data);

        return redirect()->route('earn.share', $team)->with('status', 'Sent for review. It is published once a reviewer has read it.');
    }

    public function withdrawModel(Request $request, Team $team): RedirectResponse
    {
        $this->features->abortUnless('copy_a_business');
        $this->models->withdraw($this->user($request), $team);

        return redirect()->route('earn.share', $team)->with('status', 'Withdrawn. It is no longer shown.');
    }

    public function reviewQueue(Request $request): View
    {
        abort_unless(PackReview::canReview($request->user()), 404);

        return view('earn.models-review', ['waiting' => BusinessModel::with('team:id,name')->where('status', 'in_review')->orderBy('id')->get()]);
    }

    public function publish(Request $request, BusinessModel $model): RedirectResponse
    {
        $this->models->publish($this->user($request), $model);

        return redirect()->route('earn.models.review')->with('status', 'Published.');
    }

    // ------------------------------------------------------------------------------------------------------------------------- challenge

    public function challenge(Request $request): View
    {
        $this->features->abortUnless('first_income_challenge');
        $user = $request->user();
        $enrolment = $user instanceof User ? $this->challenge->for($user) : null;

        return view('earn.challenge', ['enrolment' => $enrolment, 'days' => $enrolment ? $this->challenge->days($enrolment) : [], 'outline' => $enrolment ? [] : $this->challenge->outline(),
            'today' => $enrolment ? $this->challenge->today($enrolment) : null, 'streak' => $enrolment ? $this->challenge->streak($enrolment) : 0]);
    }

    public function start(Request $request): RedirectResponse
    {
        $this->features->abortUnless('first_income_challenge');
        $this->challenge->start($this->user($request), $request->boolean('content_consent'));

        return redirect()->route('earn.challenge')->with('status', 'Day 1 is open. One small task a day.');
    }

    public function tick(Request $request): RedirectResponse
    {
        $this->features->abortUnless('first_income_challenge');
        $data = $request->validate(['day' => ['required', 'integer', 'between:1,30'], 'done' => ['required', 'boolean']]);
        $enrolment = $this->challenge->for($this->user($request));
        abort_if($enrolment === null, 404);
        $this->challenge->tick($enrolment, (int) $data['day'], (bool) $data['done']);

        // Back to the day that was ticked, so the person carries on from where they were on a long page.
        return redirect()->to(route('earn.challenge').'#day-'.(int) $data['day'])->with('status', (int) $data['day'] === 30 && $data['done'] ? 'Your first rand. Well done.' : null);
    }

    public function leave(Request $request): RedirectResponse
    {
        $this->features->abortUnless('first_income_challenge');
        $this->challenge->leave($this->user($request));

        return redirect()->route('earn.challenge')->with('status', 'You left the challenge and your progress was deleted.');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
