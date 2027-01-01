<?php

namespace App\Support;

use App\Models\BusinessCollection;
use App\Models\PlatformCatalogue;
use App\Models\Questions;
use App\Models\Seminar;
use App\Models\Solutions;
use App\Models\Team;
use App\Models\Topic;
use App\Models\User;
use App\Services\Departments\DepartmentRecords;

/**
 * Where in the signed-in area the current request is: the page title and the
 * breadcrumb trail shown in the top bar.
 */
class NavSection
{
    /** Page title by route, in order: the first rule that matches wins. */
    private const SECTIONS = [
        [['dashboard'], 'Home'],
        [['questions*', 'seek', 'solutions*', 'add', 'topics*', 'library', 'solution_search_results'], 'Knowledge'],
        [['seminars*'], 'Seminars'],
        [['ecosystem.widget', 'platforms.*', 'connected-platforms.*'], 'Platforms'],
        [['analytics.*'], 'Analytics'],
        [['people'], 'People'],
        [['business.*', 'businesses.*'], 'Business Network'],
        [['admin.manage*'], 'Managing InfoDot'],
        [['admin.platforms*', 'admin.growth*'], 'Platform admin'],
        [['referrals.*', 'onboarding.recommendations*'], 'Business Network'],
        [['moderation*'], 'Moderation'],
        [['points*'], 'Points'],
        [['notices*'], 'Notifications'],
        [['inbox*'], 'Inbox'],
        [['my-bookings*'], 'My bookings'],
        [['gigs.*'], 'Gigs'],
        [['earn*'], 'Earn'],
        [['collections*'], 'Collections'],
        [['reputation*', 'moderation.reputation*'], 'Progress'],
        [['profile.*'], 'Account'],
        [['teams.*', 'api-tokens.*', 'licences.*'], 'Administration'],
    ];

    /** Container colour and stencil code by route, in order: the first rule that matches wins. */
    private const AREAS = [
        [['dashboard'], ['home', 'GATE']],
        [['questions*', 'seek', 'solutions*', 'add', 'topics*', 'library', 'solution_search_results'], ['knowledge', 'KNOW']],
        [['seminars*'], ['knowledge', 'SEMI']],
        [['ecosystem.widget', 'platforms.*', 'connected-platforms.*'], ['platforms', 'PLAT']],
        [['analytics.*'], ['analytics', 'DATA']],
        [['people'], ['people', 'CREW']],
        [['business.*', 'businesses.*'], ['people', 'BUSINESSES']],
        [['admin.manage*'], ['analytics', 'CTRL']],
        [['admin.platforms*', 'admin.growth*', 'admin.homepage*'], ['platforms', 'CTRL']],
        [['referrals.*'], ['people', 'REFR']],
        [['onboarding.recommendations*'], ['people', 'START']],
        [['moderation*'], ['people', 'MODR']],
        [['points*'], ['people', 'PNTS']],
        [['reputation*', 'moderation.reputation*'], ['people', 'PROG']],
        [['notices*'], ['people', 'NOTE']],
        [['inbox*'], ['people', 'INBX']],
        [['my-bookings*'], ['people', 'BOOK']],
        [['gigs.*'], ['platforms', 'GIGS']],
        [['earn.review*', 'earn.models.review', 'process-templates.review*'], ['people', 'MODR']],
        [['earn*'], ['platforms', 'EARN']],
        [['collections*'], ['people', 'SAVE']],
        [['profile.*'], ['people', 'ACCT']],
        [['teams.*', 'api-tokens.*', 'licences.*'], ['people', 'ADMN']],
    ];

    /** Page names under the platform admin and a business's processes, in order: the first rule that matches wins. */
    private const ADMIN_PAGES = [
        [['admin.platforms.platform*', 'admin.platforms.plan*'], 'Catalogue'],
        [['admin.platforms.bundle*'], 'Bundles'],
        [['admin.platforms.compan*'], 'Companies'],
        [['admin.platforms.infrastructure'], 'Infrastructure'],
        [['admin.platforms.outbox*'], 'Deliveries'],
        [['admin.platforms.payments'], 'Confirmed payments'],
    ];

    private const PROCESS_PAGES = [
        [['business.processes.mine'], 'My steps'],
        [['business.processes.templates'], 'Templates'],
        [['business.processes.template'], 'Template'],
        [['business.processes.run'], 'Run'],
        [['business.step-help'], 'Help with a step'],
        [['business.processes.create'], 'New process'],
        [['business.processes.draft'], 'Draft'],
        [['business.processes.version'], 'Version'],
    ];

    private const EARN_PAGES = [
        [['earn.challenge*'], '30-day challenge'],
        [['earn.model*', 'earn.share*'], 'Copy a business'],
        [['earn.partners*'], 'Dot partners'],
        [['earn.sell'], 'Sell what you do as a service'],
        [['earn.kit*'], 'Starter kit'],
        [['earn.pack', 'earn.packs'], 'Business packs'],
    ];

    public static function current(): string
    {
        return self::firstMatch(self::SECTIONS, 'InfoDot');
    }

    /**
     * The business area in view: its container colour (data-area on the body) and the
     * four-letter code stencilled in the band, like a container's category code.
     *
     * @return array{0: string, 1: string}
     */
    public static function area(): array
    {
        return self::firstMatch(self::AREAS, ['home', 'GATE']);
    }

    /**
     * Trail for the area band. The last item is the current page (no link).
     *
     * @return list<array{0: string, 1: ?string}>
     */
    public static function crumbs(): array
    {
        foreach (self::trails() as [$patterns, $trail]) {
            if (request()->routeIs(...$patterns)) {
                return $trail();
            }
        }

        return [['InfoDot', null]];
    }

    /**
     * Every trail, in order: the first rule that matches wins, so a narrow route comes before the wildcard that would catch it.
     *
     * @return list<array{0: list<string>, 1: \Closure(): list<array{0: string, 1: ?string}>}>
     */
    private static function trails(): array
    {
        $knowledge = fn (array ...$rest) => [['Knowledge', route('questions')], ...$rest];
        $moderation = fn (array ...$rest) => [['Moderation', route('moderation')], ...$rest];
        $account = fn (string $page) => [['Account', null], [$page, null]];
        $platforms = ['Platforms', route('ecosystem.widget')];
        $admin = ['Platform admin', route('admin.platforms')];
        $businesses = ['Business Network', route('businesses.index')];

        return [
            [['dashboard'], fn () => [['Home', null]]],
            [['questions'], fn () => $knowledge(['Questions', null])],
            [['seek'], fn () => $knowledge(['Questions', route('questions')], ['Ask a question', null])],
            // A signed-out visitor at a preview is pointed at the one Knowledge place open to them, not at lists behind sign-in.
            [['questions.view'], fn () => self::preview(['Questions', route('questions')], self::title(Questions::class, 'question', request()->route('qid')))],
            [['solutions'], fn () => $knowledge(['Solutions', null])],
            [['add'], fn () => $knowledge(['Solutions', route('solutions')], ['Add a solution', null])],
            [['solutions.view'], fn () => self::preview(['Solutions', route('solutions')], self::title(Solutions::class, 'solution_title', request()->route('id')))],
            [['ecosystem.widget'], fn () => [['Platforms', null]]],
            [['connected-platforms.*'], fn () => [$platforms, ['Connected platforms', null]]],
            [['platforms.show'], fn () => [$platforms, [self::platformName(), null]]],
            [['platforms.return'], fn () => [$platforms, ['Your payment', null]]],
            [['platforms.*'], fn () => [$platforms, [self::platformName(), route('platforms.show', ['platform' => (string) request()->route('platform')])], [self::platformAction(), null]]],
            [['analytics.*'], fn () => [['Analytics', null]]],
            [['people'], fn () => [['People', null]]],
            [['admin.platforms'], fn () => [['Platform admin', null]]],
            [['admin.growth*'], fn () => [$admin, ['Growth Centre', null]]],
            [['admin.manage*'], fn () => [['Managing InfoDot', null]]],
            [['admin.homepage*'], fn () => [['Homepage', null]]],
            [['referrals.*'], fn () => [$businesses, ['Refer a business', null]]],
            [['onboarding.recommendations*'], fn () => [$businesses, ['Where to start', null]]],
            [['admin.platforms.*'], fn () => [$admin, [self::firstMatch(self::ADMIN_PAGES, 'Audit trail'), null]]],
            [['moderation'], fn () => [['Moderation', null]]],
            [['moderation.topics'], fn () => $moderation(['Topics', null])],
            [['moderation.friction'], fn () => $moderation(['Where people struggle', null])],
            [['process-templates.review'], fn () => $moderation(['Process templates', null])],
            [['process-templates.review.*'], fn () => $moderation(['Process templates', route('process-templates.review')], ['Template', null])],
            [['moderation.library*'], fn () => $moderation(['Verified library', null])],
            [['library'], fn () => $knowledge(['Library', null])],
            [['seminars.show'], fn () => $knowledge(['Seminars', route('seminars')], [self::title(Seminar::class, 'title', request()->route('seminar')?->getKey()), null])],
            [['seminars*'], fn () => $knowledge(['Seminars', null])],
            [['solution_search_results'], fn () => $knowledge(['Search', null])],
            [['topics'], fn () => $knowledge(['Topics', null])],
            [['topics.show'], fn () => $knowledge(['Topics', route('topics')], [self::title(Topic::class, 'name', request()->route('topic')?->getKey()), null])],
            [['points*'], fn () => $account('Dot Points')],
            [['notices*'], fn () => $account('Notifications')],
            [['moderation.trust'], fn () => $moderation(['Business trust', null])],
            [['moderation.trust.*'], fn () => $moderation(['Business trust', route('moderation.trust')], ['Case', null])],
            [['moderation.reputation*'], fn () => $moderation(['Score appeals', null])],
            [['reputation*'], fn () => $account('Your progress')],
            [['profile.show'], fn () => $account(self::title(User::class, 'name', request()->route('id')))],
            [['profile.edit'], fn () => $account('Settings')],
            [['businesses.index'], fn () => [['Business Network', null]]],
            [['inbox'], fn () => [['Inbox', null]]],
            [['collections'], fn () => $account('Collections')],
            [['collections.*'], fn () => [['Collections', route('collections')], [self::title(BusinessCollection::class, 'name', request()->route('collection')?->getKey()), null]]],
            [['businesses.featured'], fn () => [$businesses, ['How featuring works', null]]],
            [['business.processes'], fn () => self::business(['Processes', null])],
            [['business.processes.*'], fn () => self::business(['Processes', route('business.processes', request()->route('team'))], [self::firstMatch(self::PROCESS_PAGES, 'Process'), null])],
            [['business.departments'], fn () => self::business(['Departments', null])],
            [['business.departments.settings'], fn () => self::business(['Departments', route('business.departments', request()->route('team'))], [self::departmentName(), route('business.departments.show', [request()->route('team'), request()->route('key')])], ['Settings', null])],
            [['business.departments.*'], fn () => self::business(['Departments', route('business.departments', request()->route('team'))], [self::departmentName(), null])],
            [['business.decisions'], fn () => self::business(['Decisions', null])],
            [['business.customer-results'], fn () => self::business(['Find your customers', route('find-customers')], ['What each way brought you', null])],
            [['business.insights'], fn () => self::business(['Insights', null])],
            [['inbox.*'], fn () => [['Inbox', route('inbox')], ['Enquiry', null]]],
            [['business.report*'], fn () => self::business(['Report', null])],
            [['business.standing', 'business.appeal'], fn () => self::business(['Standing and appeals', null])],
            [['business.message*'], fn () => self::business(['Message', null])],
            [['business.inbox'], fn () => self::business(['Inbox', null])],
            [['business.inbox.sales'], fn () => self::business(['Inbox', route('business.inbox', request()->route('team'))], ['Sales', null])],
            [['business.inbox.sales.*'], fn () => self::business(['Inbox', route('business.inbox', request()->route('team'))], ['Sales', route('business.inbox.sales', request()->route('team'))], ['Add someone', null])],
            [['business.inbox.*'], fn () => self::business(['Inbox', route('business.inbox', request()->route('team'))], ['Enquiry', null])],
            [['business.book*'], fn () => self::business(['Book an appointment', null])],
            [['my-bookings*'], fn () => [['My bookings', null]]],
            [['gigs.index'], fn () => [['Gigs', null]]],
            [['earn'], fn () => [['Earn', null]]],
            [['earn.review*'], fn () => [['Moderation', null], ['Business packs', null]]],
            [['earn*'], fn () => [['Earn', route('earn')], [self::firstMatch(self::EARN_PAGES, 'Idea finder'), null]]],
            [['gigs.*'], fn () => [['Gigs', route('gigs.index')], [self::gigsPage(), null]]],
            [['business.show'], fn () => [$businesses, [self::teamName(), null]]],
            [['business.edit', 'business.update', 'business.media', 'business.media.remove'], fn () => [$businesses, ['Edit profile', null]]],
            [['teams.show'], fn () => [['Administration', null], ['Company settings', null]]],
            [['teams.create'], fn () => [['Administration', null], ['New company', null]]],
            [['licences.*'], fn () => [['Administration', null], ['Company settings', self::seatsUrl()], ['Licences', null]]],
            [['api-tokens.*'], fn () => [['Administration', null], ['API tokens', null]]],
        ];
    }

    /**
     * The value of the first rule whose routes match the current request.
     *
     * @template T
     *
     * @param  list<array{0: list<string>, 1: T}>  $rules
     * @param  T  $default
     * @return T
     */
    private static function firstMatch(array $rules, mixed $default): mixed
    {
        foreach ($rules as [$patterns, $value]) {
            if (request()->routeIs(...$patterns)) {
                return $value;
            }
        }

        return $default;
    }

    /**
     * A question or solution page: under Knowledge when signed in; a signed-out visitor is pointed at the public answers instead.
     *
     * @param  array{0: string, 1: ?string}  $list
     * @return list<array{0: string, 1: ?string}>
     */
    private static function preview(array $list, string $title): array
    {
        return auth()->guest()
            ? [['Public answers', route('solution_search_results')], [$title, null]]
            : [['Knowledge', route('questions')], $list, [$title, null]];
    }

    /**
     * A page inside one business: Businesses, then the business, then the rest.
     *
     * @param  array{0: string, 1: ?string}  ...$rest
     * @return list<array{0: string, 1: ?string}>
     */
    private static function business(array ...$rest): array
    {
        return [['Business Network', route('businesses.index')], [self::teamName(), route('business.show', request()->route('team'))], ...$rest];
    }

    private static function departmentName(): string
    {
        $team = request()->route('team');
        $key = (string) request()->route('key');

        return $team instanceof Team ? app(DepartmentRecords::class)->of($team)->get($key)?->label() ?? 'Department' : 'Department';
    }

    private static function teamName(): string
    {
        return self::title(Team::class, 'name', request()->route('team')?->id);
    }

    private static function platformAction(): string
    {
        if (request()->routeIs('platforms.switch-off*')) {
            return 'Switch off';
        }

        return request()->routeIs('platforms.trial*') ? 'Start a trial' : 'Switch on';
    }

    private static function gigsPage(): string
    {
        if (request()->routeIs('gigs.mine')) {
            return 'My gigs';
        }

        return request()->routeIs('gigs.show') ? 'Gig' : 'Earning';
    }

    private static function seatsUrl(): ?string
    {
        $team = auth()->user()?->currentTeam;

        return $team ? route('teams.show', $team).'#seats' : null;
    }

    private static function title(string $model, string $column, mixed $id): string
    {
        $value = is_scalar($id) ? $model::query()->whereKey($id)->value($column) : null;

        return filled($value) ? (string) $value : 'Details';
    }

    /** The catalogue name of the platform in the address, for the trail. */
    private static function platformName(): string
    {
        $key = request()->route('platform');
        $name = is_string($key) ? PlatformCatalogue::query()->where('key', $key)->value('name') : null;

        return filled($name) ? (string) $name : 'Platform';
    }

    /** Whether the signed-in person administers their current team. */
    public static function administersTeam(?User $user): bool
    {
        $team = $user?->currentTeam;

        return $user !== null && $team instanceof Team
            && ($user->ownsTeam($team) || $user->hasTeamRole($team, 'admin'));
    }
}
