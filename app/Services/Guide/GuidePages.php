<?php

namespace App\Services\Guide;

use App\Models\Team;
use App\Models\User;
use App\Services\Booking\BookingFeature;
use App\Services\Decisions\DecisionsFeature;
use App\Services\Departments\DepartmentsFeature;
use App\Services\Enquiries\SalesPipelineFeature;
use App\Services\Journey\BusinessGoals;
use App\Services\Journey\GoalsFeature;
use App\Services\Journey\InsightsFeature;
use App\Services\Journey\JourneyDeskFeature;
use App\Services\Processes\ProcessAccess;
use App\Services\Workspace\WorkspaceFeature;
use Closure;
use Illuminate\Support\Facades\Gate;

/**
 * Business Guide G1 (owner brief and decisions 2026-12-23): the pages the guide may send a person to. Each entry says what the page
 * is for in plain words, where it sits in the menus, and who may open it. "Who may open it" is never a second copy of the rules: each
 * entry calls the same check its controller makes (ProcessAccess, the team policy, the feature switches), and GuidePagesTest opens
 * every page as a member, an administrator and an outsider to prove the guide and the page agree. The menu paths are checked
 * against navigation-menu.blade.php, so a renamed menu item fails the build instead of sending people to a label that is gone.
 *
 * A page the person cannot open in the current business is left out, never offered.
 */
class GuidePages
{
    public function __construct(private ProcessAccess $access, private BusinessGoals $goals) {}

    /**
     * @return array<string, array{route: string, params?: array<string, int>, business: bool, title: string, purpose: string, menu?: list<string>, menuCan?: Closure(User, ?Team): bool, words: string, can: Closure(User, ?Team): bool}>
     */
    public function all(): array
    {
        $anyone = fn (User $u, ?Team $t): bool => true;
        $member = fn (User $u, ?Team $t): bool => $t !== null && ! $t->personal_team && $this->access->isMember($u, $t);
        $profile = fn (User $u, ?Team $t): bool => $t !== null && ! $t->personal_team && Gate::forUser($u)->allows('updateProfile', $t);
        $journey = fn (User $u, ?Team $t): bool => $member($u, $t) && app(JourneyDeskFeature::class)->available();

        return [
            'dashboard' => ['route' => 'dashboard', 'business' => false, 'title' => 'Home', 'menu' => ['Home'], 'can' => $anyone,
                'purpose' => 'Your business office: what needs attention today, your next steps, the people in the company and what changed lately.',
                'words' => 'home dashboard office overview attention today next steps'],
            'questions' => ['route' => 'questions', 'business' => false, 'title' => 'Questions', 'menu' => ['Knowledge', 'Questions'], 'can' => $anyone,
                'purpose' => 'Business questions other owners asked, with their answers. Search them or ask your own.',
                'words' => 'questions answers ask community advice help others'],
            'seek' => ['route' => 'seek', 'business' => false, 'title' => 'Ask a question', 'can' => $anyone,
                'purpose' => 'Ask other business owners a question of your own.',
                'words' => 'ask question post new question stuck advice'],
            'solutions' => ['route' => 'solutions', 'business' => false, 'title' => 'Solutions', 'menu' => ['Knowledge', 'Solutions'], 'can' => $anyone,
                'purpose' => 'Step-by-step solutions to common business problems, written by businesses that solved them.',
                'words' => 'solutions how to guide steps problem solved'],
            'topics' => ['route' => 'topics', 'business' => false, 'title' => 'Topics', 'menu' => ['Knowledge', 'Topics'], 'can' => $anyone,
                'purpose' => 'Questions and solutions grouped by subject, such as money, customers or staff.',
                'words' => 'topics subjects categories browse'],
            'library' => ['route' => 'library', 'business' => false, 'title' => 'Library', 'menu' => ['Knowledge', 'Library'], 'can' => $anyone,
                'purpose' => 'The verified business answers InfoDot keeps, in one place.',
                'words' => 'library reading resources verified knowledge'],
            'businesses' => ['route' => 'businesses.index', 'business' => false, 'title' => 'Business Network', 'menu' => ['Network', 'Business Network'], 'can' => $anyone,
                'purpose' => 'Find other businesses on InfoDot: suppliers, customers and partners.',
                'words' => 'businesses directory network find supplier partner customers search companies'],
            'people' => ['route' => 'people', 'business' => false, 'title' => 'People', 'menu' => ['Network', 'People'], 'can' => $anyone,
                'purpose' => 'Find people on InfoDot and the people you follow.',
                'words' => 'people find person follow connections'],
            'platforms' => ['route' => 'ecosystem.widget', 'business' => false, 'title' => 'All platforms', 'menu' => ['Platforms', 'All platforms'], 'can' => $anyone,
                'purpose' => 'Every Dot platform, what it does, and a button to open it with your InfoDot sign-in.',
                'words' => 'platforms tools apps dot ecosystem open launch'],
            'notices' => ['route' => 'notices', 'business' => false, 'title' => 'Notifications', 'can' => $anyone,
                'purpose' => 'Everything InfoDot told you about: answers, mentions, steps given to you and changes in your business.',
                'words' => 'notifications alerts bell messages updates'],
            'notice-settings' => ['route' => 'notices.preferences', 'business' => false, 'title' => 'Notification settings', 'can' => $anyone,
                'purpose' => 'Choose which notifications and emails you get, including the Business Growth Digest.',
                'words' => 'notification settings emails stop unsubscribe digest preferences'],
            'inbox' => ['route' => 'inbox', 'business' => false, 'title' => 'Inbox', 'menu' => ['Inbox'], 'can' => $anyone,
                'purpose' => 'The messages you sent to businesses and their replies.',
                'words' => 'inbox messages enquiries replies sent'],
            'points' => ['route' => 'points', 'business' => false, 'title' => 'Points', 'menu' => ['Points'], 'can' => $anyone,
                'purpose' => 'The Dot Points you earned by answering and sharing, and what they are for.',
                'words' => 'points rewards earned balance dot points'],
            'collections' => ['route' => 'collections', 'business' => false, 'title' => 'Collections', 'menu' => ['Collections'], 'can' => $anyone,
                'purpose' => 'Businesses you saved into your own lists.',
                'words' => 'collections saved lists bookmarks favourites'],
            'settings' => ['route' => 'profile.edit', 'business' => false, 'title' => 'Settings', 'menu' => ['Settings'], 'can' => $anyone,
                'purpose' => 'Your name, photo, email address, password and two-step sign-in.',
                'words' => 'settings my account password email photo name two-factor security details'],
            'my-bookings' => ['route' => 'my-bookings', 'business' => false, 'title' => 'My bookings', 'can' => $anyone,
                'purpose' => 'Appointments you booked with businesses on InfoDot.',
                'words' => 'my bookings appointments booked reservations'],
            'support' => ['route' => 'support.index', 'business' => false, 'title' => 'Your enquiries', 'can' => $anyone,
                'purpose' => 'The questions you sent to InfoDot and their replies.',
                'words' => 'support help enquiry contact infodot team problem'],
            'new-business' => ['route' => 'onboarding.business', 'params' => ['another' => 1], 'business' => false, 'title' => 'Create a company', 'can' => fn (User $u, ?Team $t): bool => Gate::forUser($u)->allows('create', Team::class),
                'purpose' => 'Add a business to your account, with its name, industry and stage.',
                'words' => 'create company new business add register start business'],

            'processes' => ['route' => 'business.processes', 'business' => true, 'title' => 'Processes', 'can' => $member,
                'purpose' => 'How your company does its work: the processes it adopted, who owns each, and the ones running now.',
                'words' => 'processes procedures how we work steps sop business processes'],
            'process-templates' => ['route' => 'business.processes.templates', 'business' => true, 'title' => 'Process templates', 'can' => $member,
                'purpose' => 'Ready-made processes to adopt as your own, such as invoicing, hiring or registering a business.',
                'words' => 'process templates template ready made adopt'],
            'my-steps' => ['route' => 'business.processes.mine', 'business' => true, 'title' => 'My steps', 'can' => $member,
                'purpose' => 'The process steps given to you that are not done yet.',
                'words' => 'my steps tasks assigned to me outstanding work todo'],
            'journey-setup' => ['route' => 'business.journey.setup', 'business' => true, 'title' => 'Business journey setup', 'can' => $journey,
                'purpose' => 'Tell InfoDot where the business stands, so it can suggest the right next steps.',
                'words' => 'journey setup where we stand stage level assessment start begin beginning idea starting first steps'],
            'journey-progress' => ['route' => 'business.journey.progress', 'business' => true, 'title' => 'Progress', 'can' => $journey,
                'purpose' => 'How far the business has come on its journey, and what is next.',
                'words' => 'progress journey how far next level maturity'],
            'goals' => ['route' => 'business.goals', 'business' => true, 'title' => 'Goals',
                'can' => fn (User $u, ?Team $t): bool => $t !== null && ! $t->personal_team && app(GoalsFeature::class)->available() && $this->goals->canRead($u, $t),
                'purpose' => 'The goals the business set, and how each is going.',
                'words' => 'goals targets objectives measure'],
            'departments' => ['route' => 'business.departments', 'business' => true, 'title' => 'Departments',
                'can' => fn (User $u, ?Team $t): bool => $member($u, $t) && app(DepartmentsFeature::class)->available(),
                'purpose' => 'The departments the business has. Open one to see its people, processes, goals and what needs attention.',
                'words' => 'departments department head structure divisions private finance people sales organisation'],
            'decisions' => ['route' => 'business.decisions', 'business' => true, 'title' => 'Decisions',
                'can' => fn (User $u, ?Team $t): bool => $member($u, $t) && app(DecisionsFeature::class)->available(),
                'purpose' => 'What is waiting for your decision: processes and steps to approve, appointment requests and what the Dot platforms report.',
                'words' => 'decisions decide approve approval approvals waiting requests who approves'],
            'activity' => ['route' => 'business.activity', 'business' => true, 'title' => 'Business activity',
                'can' => fn (User $u, ?Team $t): bool => $member($u, $t) && app(WorkspaceFeature::class)->available(),
                'purpose' => 'What changed in the company lately, across InfoDot and the Dot platforms.',
                'words' => 'activity changes recent what happened feed history'],
            'process-insights' => ['route' => 'business.processes.insights', 'business' => true, 'title' => 'How processes run',
                'can' => fn (User $u, ?Team $t): bool => $member($u, $t) && app(InsightsFeature::class)->available() && $this->access->drafts($u, $t),
                'purpose' => 'Which processes run on time and where steps wait.',
                'words' => 'process insights performance late overdue how processes run'],
            'business-page' => ['route' => 'business.edit', 'business' => true, 'title' => 'Business page', 'can' => $profile,
                'purpose' => 'The business profile others see in the Business Network: description, contact details, hours and photos.',
                'words' => 'business profile page edit listing description contact details hours logo photos update profile'],
            'business-inbox' => ['route' => 'business.inbox', 'business' => true, 'title' => 'Business inbox',
                'can' => fn (User $u, ?Team $t): bool => $t !== null && ! $t->personal_team && $u->belongsToTeam($t),
                'purpose' => 'Messages and appointment requests customers sent to the business.',
                'words' => 'business inbox customer messages enquiries front desk'],
            'sales' => ['route' => 'business.inbox.sales', 'business' => true, 'title' => 'Sales',
                'can' => fn (User $u, ?Team $t): bool => $member($u, $t) && app(SalesPipelineFeature::class)->available(),
                'purpose' => 'Possible sales by stage, with what each may be worth, and people who asked by phone or in person.',
                'words' => 'sales pipeline leads quotes won lost deals prospects expected value'],
            'business-insights' => ['route' => 'business.insights', 'business' => true, 'title' => 'Business insights', 'can' => $profile,
                'purpose' => 'How many people found and contacted the business through InfoDot.',
                'words' => 'insights views visitors statistics how many people found us'],
            'verification' => ['route' => 'business.verification', 'business' => true, 'title' => 'Verification', 'can' => $profile,
                'purpose' => 'Show others the business is real by verifying its registration.',
                'words' => 'verify verification registered real trust badge cipc'],
            'booking-settings' => ['route' => 'business.booking.settings', 'business' => true, 'title' => 'Booking settings',
                'can' => fn (User $u, ?Team $t): bool => $t !== null && ! $t->personal_team && app(BookingFeature::class)->available() && Gate::forUser($u)->allows('manageBookings', $t),
                'purpose' => 'Let customers book appointments: hours, appointment types, providers and closures.',
                'words' => 'booking appointments settings hours types providers calendar'],
            'company-settings' => ['route' => 'teams.show', 'business' => true, 'title' => 'Company settings', 'menu' => ['Company settings'],
                'can' => fn (User $u, ?Team $t): bool => $t !== null && Gate::forUser($u)->allows('view', $t),
                // The page opens for every member; the menu item shows only for the owner and administrators (NavSection::administersTeam).
                'menuCan' => fn (User $u, ?Team $t): bool => $t !== null && ($u->ownsTeam($t) || $u->hasTeamRole($t, 'admin')),
                'purpose' => 'The people in the company, their roles, invitations and the company name.',
                'words' => 'company settings team members people roles invite employee staff add someone remove'],
        ];
    }

    /**
     * The pages this person may open now, in the business they are working in, each with its address.
     *
     * @return array<string, array{title: string, purpose: string, menu: list<string>, url: string, words: string}>
     */
    public function for(User $user, ?Team $team): array
    {
        $open = [];
        foreach ($this->all() as $key => $page) {
            if ($page['business'] && $team === null) {
                continue;
            }
            if (! ($page['can'])($user, $team)) {
                continue;
            }
            $open[$key] = [
                'title' => $page['title'],
                'purpose' => $page['purpose'],
                'menu' => isset($page['menuCan']) && ! ($page['menuCan'])($user, $team) ? [] : ($page['menu'] ?? []),
                'url' => $page['business'] ? route($page['route'], $team) : route($page['route'], $page['params'] ?? []),
                'words' => $page['words'],
            ];
        }

        return $open;
    }
}
