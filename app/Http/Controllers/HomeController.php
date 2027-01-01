<?php

namespace App\Http\Controllers;

use App\Models\Questions;
use App\Models\Solutions;
use App\Models\Team;
use App\Models\User;
use App\Services\Digest\DigestConsent;
use App\Services\Journey\ContinueFeature;
use App\Services\Journey\Journey;
use App\Services\Journey\JourneyDesk;
use App\Services\Journey\JourneyDeskFeature;
use App\Services\Journey\NextSteps;
use App\Services\Journey\WorkList;
use App\Services\Journey\WorkListFeature;
use App\Services\Knowledge\FieldQuestions;
use App\Services\Manage\ManageFeature;
use App\Services\Platforms\CompanyCatalogue;
use App\Services\Processes\ProcessAccess;
use App\Services\Terms\TermsNotices;
use App\Services\Week\Repeats;
use App\Services\Week\UsualWeek;
use App\Services\Week\UsualWeekFeature;
use App\Services\Week\WeekFeature;
use App\Services\Week\WeeklyReview;
use App\Services\Workspace\CompanyActivity;
use App\Services\Workspace\HomePanels;
use App\Services\Workspace\HomeStage;
use App\Services\Workspace\HomeStagesFeature;
use App\Services\Workspace\Office;
use App\Services\Workspace\PlatformActivityFeed;
use App\Services\Workspace\Workspace;
use App\Services\Workspace\WorkspaceFeature;
use App\Services\Workspace\Yard;
use App\Support\CompanyEssentials;
use App\Support\GettingStarted;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The signed-in home page: the business workspace when the workspace is on and the person acts for a company they belong to, otherwise the home page with open questions, recent solutions, the journey and getting started; also puts the getting-started list away.
 */
class HomeController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'verified']);
    }

    public function index(Request $request): View|RedirectResponse
    {
        $user = auth()->user();

        // The official account opens on the page for managing InfoDot itself; its own business desk is one link away (owner, 2027-01-01).
        if ($request->query('view') === null && app(ManageFeature::class)->opensFor($user)) {
            $request->session()->reflash();

            return redirect()->route('admin.manage');
        }
        $team = $user->currentTeam;

        if ($team instanceof Team && ! $team->personal_team && app(WorkspaceFeature::class)->available() && app(ProcessAccess::class)->isMember($user, $team)) {
            return $this->workspace($user, $team, $request->query('view') === HomeStage::OFFICE);
        }

        return view('home', [
            'unsolved' => Questions::query()->where('status', '!=', 1)->withCount('comments')->with(['user', 'team'])->latest()->limit(5)->get(),
            'unsolvedTotal' => Questions::query()->where('status', '!=', 1)->count(),
            'solutions' => Solutions::query()->with(['user', 'team'])->latest()->limit(5)->get(),
            'team' => $team,
            'people' => $team ? $team->allUsers()->take(8)->values() : collect([$user]),
            'memberCount' => $team ? $team->allUsers()->count() : 1,
            'role' => $team ? ($user->ownsTeam($team) ? 'Owner' : $user->teamRole($team)?->name) : null,
            'journey' => Journey::for($user),
            'desk' => $this->desk($user, $team instanceof Team ? $team : null),
            'gettingStarted' => GettingStarted::stepsToShow($user),
            'company' => $this->companySummary($user, $team instanceof Team ? $team : null),
        ]);
    }

    /**
     * Business journey, Phase C2: the journey for the company in view, while the journey desk switch is on. Null otherwise (and for a
     * personal workspace), when Home keeps the earlier journey panel.
     *
     * @return array<string, mixed>|null
     */
    private function desk(User $user, ?Team $team): ?array
    {
        if ($team === null || $team->personal_team || ! app(JourneyDeskFeature::class)->available() || ! app(ProcessAccess::class)->isMember($user, $team)) {
            return null;
        }

        $desk = app(JourneyDesk::class)->for($team, $user);
        // While the library has no published process the desk has nothing to offer, so the earlier journey panel stays.
        if ($desk['published'] === 0) {
            return null;
        }
        // Phase C5: at most five next steps, from approvals, steps given to the person and the journey.
        $desk['next_steps'] = app(NextSteps::class)->for($team, $user, $desk);

        return $desk;
    }

    /**
     * Business workspace, W1: the home as the company's workspace, while the workspace switch is on. Always the company in view (the header's
     * company), never another one the person manages. The older journey panel and "Getting started" are not shown here: the journey desk and
     * the next steps replace them.
     */
    private function workspace(User $user, Team $team, bool $wantsOffice): View
    {
        $workspace = app(Workspace::class);
        $access = app(ProcessAccess::class);
        $people = $team->allUsers();
        $manages = $access->approves($user, $team);
        $company = $this->companySummary($user, $team, $people->count());
        // Guided onboarding G4: what may start by itself does so before the desk is read, so the page already shows it.
        $week = app(WeekFeature::class)->available();
        if ($week) {
            app(Repeats::class)->startDue($team);
        }
        $desk = $this->desk($user, $team);

        $nextSteps = $desk['next_steps'] ?? [];
        // The company page's missing essentials join the next steps for the people who can fix them, while there is room.
        if ($manages && $company['missing'] !== [] && count($nextSteps) < NextSteps::LIMIT) {
            $nextSteps[] = ['kind' => 'profile', 'title' => 'Finish the company page', 'why' => 'Still to add: '.implode(', ', $company['missing']), 'url' => route('business.edit', $team)];
        }
        if ($desk !== null) {
            $desk['next_steps'] = $nextSteps;
        }

        // Business navigation N4: while its switch is on, the one list of work takes the place of the next steps here.
        $work = $desk !== null && app(WorkListFeature::class)->available() ? app(WorkList::class)->for($team, $user, $desk) : null;
        $shown = $work === null ? array_column($nextSteps, 'url') : $work['lines']->concat($work['aside'])->pluck('url')->all();

        // Guided onboarding G3: where the person stopped is the first thing on the page, and then not a second time in the list.
        $continues = $work !== null && app(ContinueFeature::class)->available();
        $continue = $continues ? $work['lines']->first(fn (array $line): bool => $line['kind'] === 'stopped' || isset($line['stopped'])) : null;
        $pressing = $continues ? $work['lines']->where('group', 1)->count() : 0;
        if ($work !== null && $continue !== null) {
            $work['lines'] = $work['lines']->reject(fn (array $line): bool => $line['key'] === $continue['key'])->values();
        }

        $today = $workspace->today($team, $user, $shown);
        $office = app(Office::class)->for($team, $user, $manages, $company['rows'], $today);
        $yard = app(Yard::class);

        // Guided onboarding G6: the page that follows where the business is, unless the whole office was asked for or chosen.
        $stages = $work !== null && app(HomeStagesFeature::class)->available();
        $home = $stages ? app(HomeStage::class)->for($team, $people->count(), $manages) : null;
        $staff = $manages ? $yard->people($team, $people->take(12)->values()) : [];
        $data = [
            'team' => $team,
            'role' => $user->ownsTeam($team) ? 'Owner' : $user->teamRole($team)?->name,
            'memberCount' => $people->count(),
            'people' => $manages ? $people->take(8)->values() : collect(),
            'manages' => $manages,
            'desk' => $desk,
            'nextSteps' => $nextSteps,
            'work' => $work,
            'continue' => $continue,
            // What is late or waits for the person on their own list, for the greeting.
            'pressing' => $pressing,
            'review' => $week && $work !== null ? app(WeeklyReview::class)->for($team, $user, $work['lines']) : null,
            'company' => $company,
            'today' => $today,
            'customers' => $workspace->customers($team, $user),
            'processes' => $workspace->processes($team, $user),
            'activity' => app(CompanyActivity::class)->for($team, $user, 6),
            'office' => $office,
            // Digital office, B28: the week, who is in, how fresh each platform is, and the rooms the business could add.
            'week' => $yard->week($office['attention']),
            'booked' => $workspace->bookedThisWeek($team, $user),
            'staff' => $staff,
            'freshness' => app(PlatformActivityFeed::class)->freshness($team),
            'suggestions' => $company['can_manage'] ? $yard->suggestions($company['rows']) : [],
            // Market brief (owner 2026-12-15): questions in the business's field that no business has shared its experience on yet.
            'fieldQuestions' => app(FieldQuestions::class)->for($team),
            'field' => app(FieldQuestions::class)->field($team),
            // Business Growth Digest D2 (owner, 2026-12-15): asked once, inside InfoDot, never by email.
            'digestInvite' => app(DigestConsent::class)->shouldInvite($user),
            // New terms (owner, 2026-12-29): after the email, until the person closes it.
            'termsNotice' => app(TermsNotices::class)->open($user),
            // The way back from the office, for whoever has a homepage by stage to go back to.
            'stages' => $home !== null && $home['view'] !== HomeStage::OFFICE,
        ];

        if ($home === null || $wantsOffice || $home['view'] === HomeStage::OFFICE) {
            // Where the office is the chosen homepage it carries the choice itself, so there is always a way back.
            return view('workspace', $data + ['home' => $home !== null && $home['view'] === HomeStage::OFFICE ? $home : null]);
        }

        return view('workspace.home.show', $data + ['home' => $home, 'rooms' => Office::rooms($office, $data['customers'], $today)] + $this->panels($team, $user, $home, $staff, $manages));
    }

    /**
     * Guided onboarding G6: only the panels this view shows are worked out.
     *
     * @param  array{view: string, stage: string, chosen: bool, notice: ?string, works: ?string}  $home
     * @param  list<array<string, mixed>>  $staff
     * @return array<string, mixed>
     */
    private function panels(Team $team, User $user, array $home, array $staff, bool $manages): array
    {
        $panels = app(HomePanels::class);
        $skill = $home['view'] === HomeStage::SKILL;
        $projects = ! $skill && $home['works'] === 'projects';
        $usual = ! $skill && app(UsualWeekFeature::class)->available();

        return [
            'now' => $panels->now($team),
            'unasked' => ! $skill && $manages && $panels->unasked($team),
            'path' => $skill ? $panels->path($team, $user) : [],
            'days' => $skill || $projects ? [] : $panels->week($team, $user),
            'weeks' => $projects ? $panels->weeks($team, $user) : [],
            'crew' => $home['view'] === HomeStage::PEOPLE && $manages ? $panels->people($team, $user, $staff) : null,
            // Guided onboarding G7: the lists of the usual week take the place of the one shop list.
            'usual' => $usual ? app(UsualWeek::class)->summary($team, $user) : null,
            'dailyList' => ! $usual && ! $skill && $manages && $home['works'] === 'counter' ? $panels->dailyList($team, $user) : null,
        ];
    }

    /** Puts the "Getting started" block away for good. The steps themselves are never stored, only this choice. */
    public function dismissGettingStarted(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->getting_started_dismissed_at === null) {
            $user->forceFill(['getting_started_dismissed_at' => now()])->save();
        }

        return redirect()->route('dashboard')->with('getting-started-status', 'Getting started is put away. Everything it listed is still in the tabs above.');
    }

    /**
     * What the company in view has, in one place: the platforms it holds (and the person may open), its people, and what is still missing from its
     * page. Null for a personal workspace, where the page asks the person to set a company up instead.
     *
     * @return array{platforms: list<array{key: string, name: string}>, switched_on: int, switchable: int, people: int, missing: list<string>, essentials_total: int, can_manage: bool, rows: Collection<string, array<string, mixed>>}|null
     */
    private function companySummary(User $user, ?Team $team, ?int $people = null): ?array
    {
        if ($team === null || $team->personal_team) {
            return null;
        }

        $essentials = CompanyEssentials::check($team);
        $missing = array_keys(array_filter($essentials));

        $rows = CompanyCatalogue::shared()->rows($user, $team);
        $switchedOn = $rows->filter(fn (array $row) => $row['held'] === true && $row['state'] !== 'included')->count();
        // The platforms a company can switch on for nothing today and does not hold yet, so "switched on of what it could have" is a real fraction.
        $stillFree = $rows->filter(fn (array $row) => ! $row['held'] && in_array($row['state'], CompanyCatalogue::SWITCHABLE, true))->count();

        return [
            'platforms' => $rows->filter(fn (array $row) => $row['held'] === true && $row['open'] === true)->map(fn (array $row, string $key) => ['key' => $key, 'name' => (string) $row['name']])->values()->all(),
            // Platforms the company chose, beyond the free core every company has.
            'switched_on' => $switchedOn,
            'switchable' => $switchedOn + $stillFree,
            'people' => $people ?? $team->allUsers()->count(),
            'missing' => $missing,
            'essentials_total' => count($essentials),
            'can_manage' => $user->can('managePlatforms', $team),
            'rows' => $rows,
        ];
    }
}
