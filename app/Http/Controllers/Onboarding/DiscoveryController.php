<?php

namespace App\Http\Controllers\Onboarding;

use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Services\Growth\OnboardingEvents;
use App\Support\GettingStarted;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * R-78 phase 1: the few questions that tell InfoDot where a business is: its stage, what it offers, its biggest challenges and what it wants
 * next. Every answer is optional and can be changed later. The journey counts discovery as done only once the stage, the offering and at
 * least one challenge or aim are saved.
 */
class DiscoveryController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $team = $this->business($request);

        if ($team === null) {
            return redirect()->route('onboarding.business');
        }

        $profile = $team->profile()->first();

        return view('journey.discovery', [
            'team' => $team,
            'stages' => config('onboarding.stages'),
            'offerings' => config('journey.offerings'),
            'businessModels' => config('journey.business_models'),
            'sizeBands' => config('onboarding.size_bands'),
            'challenges' => config('journey.challenges'),
            'objectives' => config('onboarding.objectives'),
            'maxChallenges' => (int) config('journey.max_challenges'),
            'maxObjectives' => (int) config('onboarding.max_objectives'),
            'stage' => $profile?->stage,
            'offering' => $profile?->offering,
            'businessModel' => $profile?->business_model,
            'sizeBand' => $profile?->size_band,
            'employeeCount' => $profile?->employee_count,
            'selectedChallenges' => (array) ($profile->challenges ?? []),
            'selected' => (array) ($profile->objectives ?? []),
        ]);
    }

    public function update(Request $request, OnboardingEvents $events): RedirectResponse
    {
        $user = $request->user();
        $team = $this->business($request);
        abort_if($team === null, 404);

        $data = $request->validate([
            'stage' => ['nullable', Rule::in(array_keys(config('onboarding.stages')))],
            'offering' => ['nullable', Rule::in(array_keys(config('journey.offerings')))],
            'business_model' => ['nullable', Rule::in(array_keys(config('journey.business_models')))],
            'size_band' => ['nullable', Rule::in(array_keys(config('onboarding.size_bands')))],
            'employee_count' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'challenges' => ['nullable', 'array', 'max:'.(int) config('journey.max_challenges')],
            'challenges.*' => ['string', Rule::in(array_keys(config('journey.challenges')))],
            'objectives' => ['nullable', 'array', 'max:'.(int) config('onboarding.max_objectives')],
            'objectives.*' => ['string', Rule::in(array_keys(config('onboarding.objectives')))],
        ]);

        $challenges = array_values(array_unique($data['challenges'] ?? []));
        $objectives = array_values(array_unique($data['objectives'] ?? []));

        $profile = $team->profileOrNew();
        $profile->forceFill([
            'stage' => $data['stage'] ?? null,
            'offering' => $data['offering'] ?? null,
            'business_model' => $data['business_model'] ?? null,
            // Kept as chosen during onboarding when the question is left as it was; a size is never worked out from the count.
            'size_band' => $data['size_band'] ?? $profile->size_band,
            'employee_count' => isset($data['employee_count']) ? (int) $data['employee_count'] : null,
            'challenges' => $challenges === [] ? null : $challenges,
            'objectives' => $objectives === [] ? null : $objectives,
        ])->save();

        if (filled($profile->stage) && filled($profile->offering) && ($challenges !== [] || $objectives !== [])) {
            $events->record($user, 'discovery_completed', $team);
        }
        if ($objectives !== []) {
            $events->record($user, 'objectives_set', $team);
        }

        return redirect()->route('dashboard')->with('status', 'Thank you. Your answers are saved and you can change them here at any time.');
    }

    /**
     * The business the questions are about: the one named by the page, so answers never land on another business because the person switched
     * in a second tab; otherwise the one they run.
     */
    private function business(Request $request): ?Team
    {
        $named = $request->input('business');

        if ($named === null) {
            return GettingStarted::managedBusiness($request->user());
        }

        $team = is_string($named) ? Team::where('uuid', $named)->where('personal_team', false)->first() : null;
        abort_if($team === null || ! ($request->user()->ownsTeam($team) || $request->user()->hasTeamRole($team, 'admin')), 404);

        return $team;
    }
}
