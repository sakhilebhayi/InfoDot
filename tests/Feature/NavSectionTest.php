<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\User;
use App\Support\NavSection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The page title, area colour and breadcrumb trail for the pages whose rules are easiest to break: wildcards that must not swallow a
 * narrower page, the signed-out preview, and the trails with a page name worked out from the route (refactoring Phase 2b). The values
 * are the ones recorded before the rules became tables.
 */
class NavSectionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->team = Team::factory()->create(['user_id' => $this->user->id, 'personal_team' => false, 'name' => 'Snap Co']);
        $this->user->forceFill(['current_team_id' => $this->team->id])->save();
    }

    /** @return array{current: string, area: array{0: string, 1: string}, crumbs: list<array{0: string, 1: ?string}>} */
    private function at(string $name, bool $signedIn = true): array
    {
        $signedIn ? Auth::login($this->user) : Auth::logout();
        $route = clone Route::getRoutes()->getByName($name);
        $request = Request::create('/'.ltrim($route->uri(), '/'));
        $route->bind($request);
        foreach ($route->parameterNames() as $parameter) {
            $route->setParameter($parameter, match ($parameter) {
                'team' => $this->team,
                'platform' => 'hr',
                'seminar', 'topic', 'collection' => null,
                default => '1',
            });
        }
        $request->setRouteResolver(fn () => $route);
        $this->app->instance('request', $request);

        return ['current' => NavSection::current(), 'area' => NavSection::area(), 'crumbs' => NavSection::crumbs()];
    }

    /** @return list<array{0: string, 1: ?string}> */
    private function crumbs(string $name, bool $signedIn = true): array
    {
        return $this->at($name, $signedIn)['crumbs'];
    }

    public function test_a_signed_out_visitor_at_a_preview_is_pointed_at_the_public_answers(): void
    {
        $this->assertSame([['Public answers', route('solution_search_results')], ['Details', null]], $this->crumbs('questions.view', false));
        $this->assertSame([['Public answers', route('solution_search_results')], ['Details', null]], $this->crumbs('solutions.view', false));
        $this->assertSame([['Knowledge', route('questions')], ['Questions', route('questions')], ['Details', null]], $this->crumbs('questions.view'));
    }

    public function test_the_page_name_is_worked_out_from_the_route(): void
    {
        $hr = [['Platforms', route('ecosystem.widget')], ['Dot.HR', route('platforms.show', ['platform' => 'hr'])]];
        $this->assertSame([...$hr, ['Start a trial', null]], $this->crumbs('platforms.trial.confirm'));
        $this->assertSame([...$hr, ['Switch off', null]], $this->crumbs('platforms.switch-off.confirm'));
        $this->assertSame([...$hr, ['Switch on', null]], $this->crumbs('platforms.switch-on.confirm'));

        $this->assertSame([['Platform admin', route('admin.platforms')], ['Bundles', null]], $this->crumbs('admin.platforms.bundles'));
        $this->assertSame([['Platform admin', route('admin.platforms')], ['Audit trail', null]], $this->crumbs('admin.platforms.audit'));

        $this->assertSame([['Earn', route('earn')], ['30-day challenge', null]], $this->crumbs('earn.challenge'));
        $this->assertSame([['Earn', route('earn')], ['Copy a business', null]], $this->crumbs('earn.models'));
        $this->assertSame([['Earn', route('earn')], ['Business packs', null]], $this->crumbs('earn.packs'));
        $this->assertSame([['Gigs', route('gigs.index')], ['My gigs', null]], $this->crumbs('gigs.mine'));
    }

    public function test_a_page_inside_a_business_names_the_business(): void
    {
        $this->assertSame([
            ['Business Network', route('businesses.index')],
            ['Snap Co', route('business.show', $this->team)],
            ['Processes', route('business.processes', $this->team)],
            ['Run', null],
        ], $this->crumbs('business.processes.run'));
    }

    public function test_a_narrow_page_is_not_swallowed_by_a_wildcard(): void
    {
        $review = $this->at('earn.review');
        $this->assertSame('Earn', $review['current']);
        $this->assertSame(['people', 'MODR'], $review['area']);
        $this->assertSame([['Moderation', null], ['Business packs', null]], $review['crumbs']);

        $appeals = $this->at('moderation.reputation');
        $this->assertSame(['Moderation', ['people', 'MODR']], [$appeals['current'], $appeals['area']]);
        $this->assertSame([['Moderation', route('moderation')], ['Score appeals', null]], $appeals['crumbs']);

        $this->assertSame(['people', 'MODR'], $this->at('process-templates.review.edit')['area']);
    }

    public function test_licences_link_to_the_seats_only_when_signed_in_with_a_company(): void
    {
        $this->assertSame([['Administration', null], ['Company settings', route('teams.show', $this->team).'#seats'], ['Licences', null]], $this->crumbs('licences.buy'));
        $this->assertSame([['Administration', null], ['Company settings', null], ['Licences', null]], $this->crumbs('licences.buy', false));
    }

    public function test_an_unlisted_page_falls_back_to_infodot(): void
    {
        $home = $this->at('dashboard');
        $this->assertSame(['Home', ['home', 'GATE'], [['Home', null]]], [$home['current'], $home['area'], $home['crumbs']]);

        $none = $this->at('about');
        $this->assertSame(['InfoDot', ['home', 'GATE'], [['InfoDot', null]]], [$none['current'], $none['area'], $none['crumbs']]);
    }
}
