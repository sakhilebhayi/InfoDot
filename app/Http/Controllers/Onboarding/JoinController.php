<?php

namespace App\Http\Controllers\Onboarding;

use App\Http\Controllers\Controller;
use App\Models\JourneySetting;
use App\Models\Team;
use App\Models\TeamProfile;
use App\Models\User;
use App\Services\Growth\OnboardingEvents;
use App\Services\Journey\JourneyDesk;
use App\Services\Journey\JourneyFit;
use App\Services\Journey\JourneySetup;
use App\Services\Journey\ProcessRecommendations;
use App\Services\Onboarding\DuplicateCompanyFound;
use App\Services\Onboarding\Joining;
use App\Services\Processes\ProcessAccess;
use App\Services\Sso\BusinessOnboarding;
use App\Support\BusinessKinds;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Guided onboarding G2: joining in five short screens, behind the joining switch. What brings you here, what kind of business, what is it
 * called, where is it now, and then the first step of its journey. Only the first needs an answer. The last two are about one named
 * business in the address, never "the one in view".
 */
class JoinController extends Controller
{
    public function __construct(private Joining $joining, private OnboardingEvents $events) {}

    public function situation(Request $request): View|RedirectResponse
    {
        return $this->leave($request) ?? view('onboarding.join.situation', ['situations' => Joining::SITUATIONS, 'likely' => $this->joining->likely()]);
    }

    public function saveSituation(Request $request): RedirectResponse
    {
        if ($leave = $this->leave($request)) {
            return $leave;
        }

        $data = $request->validate(['situation' => ['required', Rule::in(array_keys(Joining::SITUATIONS))]], ['situation.required' => 'Choose the one that fits best.']);
        $this->joining->setSituation($this->user($request), $data['situation']);

        return redirect()->route('joining.kind');
    }

    public function kind(Request $request): View|RedirectResponse
    {
        if ($leave = $this->leave($request, true)) {
            return $leave;
        }

        $typed = trim((string) ($request->validate(['q' => ['nullable', 'string', 'max:120']])['q'] ?? ''));

        return view('onboarding.join.kind', [
            'situation' => $this->joining->situation(),
            'typed' => $typed,
            'found' => $typed === '' ? [] : BusinessKinds::search($typed),
            'all' => BusinessKinds::all(),
            'chosen' => $this->joining->kind(),
        ]);
    }

    public function saveKind(Request $request): RedirectResponse
    {
        if ($leave = $this->leave($request, true)) {
            return $leave;
        }

        $data = $request->validate([
            'kind' => ['nullable', 'string', Rule::in(array_keys(BusinessKinds::all()))],
            'words' => ['nullable', 'string', 'max:120'],
        ]);
        $words = trim((string) ($data['words'] ?? ''));
        $this->joining->setKind($this->user($request), $data['kind'] ?? null, isset($data['kind']) || $words === '' ? null : $words);

        return redirect()->route('joining.name');
    }

    public function name(Request $request): View|RedirectResponse
    {
        return $this->leave($request, true) ?? view('onboarding.join.name', ['situation' => $this->joining->situation(), 'visibility' => TeamProfile::VISIBILITY]);
    }

    public function saveName(Request $request): RedirectResponse
    {
        if ($leave = $this->leave($request, true)) {
            return $leave;
        }

        $nameless = $request->boolean('no_name');
        $data = $nameless ? [] : $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'visibility' => ['required', Rule::in(array_keys(TeamProfile::VISIBILITY))],
        ], ['name.required' => 'Type the name, or choose “I have no name yet”.', 'visibility.required' => 'Choose who can see the business page.']);

        try {
            $team = $this->joining->create($this->user($request), $nameless ? null : trim($data['name']), $data['visibility'] ?? TeamProfile::PRIVATE);
        } catch (DuplicateCompanyFound $e) {
            // Only a second tap gets here: this person had no business a moment ago.
            return ($own = $e->own->first()) === null ? redirect()->route('dashboard') : redirect()->route('joining.now', $own);
        }

        return redirect()->route('joining.now', $team);
    }

    public function now(Request $request, Team $team): View
    {
        $this->owner($request, $team);
        $profile = $team->profile()->first();
        $situation = $this->joining->situation();
        $stages = Joining::SITUATIONS[$situation ?? 'have']['stages'];

        return view('onboarding.join.now', [
            'team' => $team,
            'stages' => count($stages) > 1 ? array_intersect_key((array) config('onboarding.stages'), array_flip($stages)) : [],
            'stage' => $profile?->stage,
            // Whether it employs people decides which duties apply. Somebody with only an idea is not asked.
            'employs' => $situation === 'idea' ? [] : JourneySetting::EMPLOYS,
            'employsNow' => JourneySetting::where('team_id', $team->id)->value('employs'),
            'challenges' => (array) config('journey.challenges'),
            'challenge' => ((array) ($profile->challenges ?? []))[0] ?? null,
        ]);
    }

    public function saveNow(Request $request, Team $team, JourneySetup $setup): RedirectResponse
    {
        $user = $this->owner($request, $team);
        $data = array_filter($request->validate([
            'stage' => ['nullable', Rule::in(array_keys((array) config('onboarding.stages')))],
            'employs' => ['nullable', Rule::in(array_keys(JourneySetting::EMPLOYS))],
            'challenge' => ['nullable', Rule::in(array_keys((array) config('journey.challenges')))],
        ]));

        if ($data !== []) {
            if (isset($data['employs'])) {
                $setup->setEmploys($team, $user, $data['employs']);
                unset($data['employs']);
            }
            $profile = $team->profileOrNew();
            if (isset($data['challenge'])) {
                // The one that matters most goes first; any others the business gave stay.
                $data['challenges'] = array_slice(array_values(array_unique([$data['challenge'], ...(array) ($profile->challenges ?? [])])), 0, (int) config('journey.max_challenges'));
                unset($data['challenge']);
            }
            $profile->forceFill($data)->save();
            $this->events->record($user, 'place_given', $team);
        }

        return redirect()->route('joining.first', $team);
    }

    public function first(Request $request, Team $team, JourneyDesk $desk, JourneyFit $fit, ProcessRecommendations $recommendations): View
    {
        $user = $this->owner($request, $team);
        $journey = $desk->for($team, $user);
        $item = JourneyDesk::nextToStart(collect($journey['items']));
        $asked = ((array) ($team->profile()->first()->challenges ?? []))[0] ?? null;
        $this->joining->finish();

        return view('onboarding.join.first', [
            'team' => $team,
            'level' => $journey['levels'][$journey['current']] ?? null,
            'item' => $item,
            // What they said they most need help with is answered too, beside the step that comes first.
            'helps' => $asked === null ? null : $recommendations->forChallenge($team, $asked, $item['template'] ?? null),
            'waiting' => $fit->waiting($team),
            'restricted' => array_any(BusinessKinds::of($team), fn (array $kind): bool => $kind['restricted'] !== null),
            'earlier' => $journey['earlier'],
            'nameless' => $team->name === Joining::NO_NAME,
        ]);
    }

    /** Where somebody goes who should not be on the first three screens: off, already in a business, or with the first question unanswered. */
    private function leave(Request $request, bool $needsSituation = false): ?RedirectResponse
    {
        abort_unless($this->joining->on(), 404);
        $user = $this->user($request);

        if (! app(BusinessOnboarding::class)->needsBusiness($user)) {
            $made = $this->joining->made($user);

            return $made === null ? redirect()->route('dashboard') : redirect()->route('joining.now', $made);
        }

        return $needsSituation && $this->joining->situation() === null ? redirect()->route('joining.situation') : null;
    }

    private function owner(Request $request, Team $team): User
    {
        abort_unless($this->joining->on(), 404);
        $user = $this->user($request);
        $access = app(ProcessAccess::class);
        abort_unless(! $team->personal_team && $access->isMember($user, $team), 404);
        abort_unless($access->approves($user, $team), 403);

        return $user;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
