<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Models\User;
use App\Services\Processes\ProcessAccess;
use App\Services\Workspace\HomeStage;
use App\Services\Workspace\HomeStagesFeature;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Guided onboarding G6: which homepage the business sees and how it works, said by its owner or an administrator. */
class HomeStageController extends Controller
{
    /** What the form sends to follow the business again. */
    private const FOLLOW = 'follow';

    public function __construct(private HomeStage $stage, private ProcessAccess $access) {}

    public function view(Request $request, Team $team): RedirectResponse
    {
        $user = $this->manager($request, $team);
        $view = $request->validate(['view' => ['required', Rule::in([self::FOLLOW, ...array_keys(HomeStage::VIEWS)])]])['view'];
        $this->stage->choose($team, $user, $view === self::FOLLOW ? null : $view);

        return redirect()->route('dashboard')->with('status', $view === self::FOLLOW
            ? 'Your homepage follows the business again.'
            : 'Your homepage is now “'.HomeStage::VIEWS[$view].'”.');
    }

    public function told(Request $request, Team $team): RedirectResponse
    {
        $this->manager($request, $team);
        $this->stage->told($team);

        return redirect()->route('dashboard');
    }

    public function works(Request $request, Team $team): RedirectResponse
    {
        $user = $this->manager($request, $team);
        $this->stage->setWay($team, $user, $request->validate(['works' => ['required', Rule::in(array_keys(HomeStage::WAYS))]])['works']);

        return redirect()->route('dashboard')->withFragment('days')->with('status', 'Saved. Your homepage now fits how the business works.');
    }

    private function manager(Request $request, Team $team): User
    {
        abort_unless(app(HomeStagesFeature::class)->available(), 404);
        $user = $request->user();
        abort_unless($user instanceof User && $this->access->isMember($user, $team), 404);
        abort_unless($this->access->approves($user, $team), 403);

        return $user;
    }
}
