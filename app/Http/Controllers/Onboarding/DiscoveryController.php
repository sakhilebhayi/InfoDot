<?php

namespace App\Http\Controllers\Onboarding;

use App\Http\Controllers\Controller;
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
        $team = GettingStarted::managedBusiness($request->user());

        if ($team === null) {
            return redirect()->route('onboarding.business');
        }

        $profile = $team->profile()->first();

        return view('journey.discovery', [
            'team' => $team,
            'stages' => config('onboarding.stages'),
            'offerings' => config('journey.offerings'),
            'challenges' => config('journey.challenges'),
            'objectives' => config('onboarding.objectives'),
            'maxChallenges' => (int) config('journey.max_challenges'),
            'maxObjectives' => (int) config('onboarding.max_objectives'),
            'stage' => $profile?->stage,
            'offering' => $profile?->offering,
            'selectedChallenges' => (array) ($profile->challenges ?? []),
            'selected' => (array) ($profile->objectives ?? []),
        ]);
    }

    public function update(Request $request, OnboardingEvents $events): RedirectResponse
    {
        $user = $request->user();
        $team = GettingStarted::managedBusiness($user);
        abort_if($team === null, 404);

        $data = $request->validate([
            'stage' => ['nullable', Rule::in(array_keys(config('onboarding.stages')))],
            'offering' => ['nullable', Rule::in(array_keys(config('journey.offerings')))],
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
}
