<?php

namespace Tests\Feature\Platforms;

use App\Models\Team;
use App\Models\User;
use App\Services\Platforms\AccessDecision;
use App\Services\Platforms\PlatformRefusal;
use App\Support\TeamRoles;

/**
 * Refactoring Phase 3c: every refusal page's words and next step, for every reason, reader (owner, administrator,
 * member, someone in a personal workspace, someone with no company at all) and price (free plan, no price yet, paid),
 * pinned before PlatformRefusal::explain() is broken into steps.
 *
 * The expected pages are in tests/Fixtures/refusal-wording.json, written once from the code as it was before the
 * refactoring (set REFUSAL_WORDING_WRITE=1 to write it again, which a refactoring must never need).
 */
class RefusalWordingTest extends AdminCentreTestCase
{
    private const FIXTURE = 'tests/Fixtures/refusal-wording.json';

    /** @return array<string, array<string, mixed>> */
    private function pages(): array
    {
        $owner = $this->person(['name' => 'Thandi Mokoena']);
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false, 'name' => 'Northwind Freight', 'uuid' => '00000000-0000-4000-8000-000000000001']);
        $admin = $this->person(['name' => 'Admin Person']);
        $member = $this->person(['name' => 'Member Person']);
        $team->users()->attach($admin, ['role' => TeamRoles::ADMIN]);
        $team->users()->attach($member, ['role' => 'editor']);
        $solo = $this->person(['name' => 'Solo Person']);
        $nameless = $this->person(['name' => 'Ask Me']);
        $ownerless = Team::factory()->create(['user_id' => $nameless->id, 'personal_team' => false, 'name' => 'Quiet Co', 'uuid' => '00000000-0000-4000-8000-000000000002']);
        $ownerless->users()->attach($member, ['role' => 'editor']);
        $nameless->forceFill(['name' => ' '])->save();

        $readers = [
            'owner' => [$owner, $team],
            'administrator' => [$admin, $team],
            'member' => [$member, $team],
            'member, owner without a name' => [$member, $ownerless->fresh()],
            'personal workspace' => [$solo, Team::findOrFail($solo->current_team_id)],
            'no company' => [$solo, null],
        ];

        $prices = [
            'free' => ['projects', fn () => $this->plan('projects', ['name' => 'Free', 'model' => 'free', 'amount_minor' => 0])],
            'no price yet' => ['tasks', fn () => null],
            'paid' => ['hr', fn () => $this->plan('hr')],
        ];

        $pages = [];
        foreach ($prices as $price => [$key, $make]) {
            $make();
            foreach (array_merge(AccessDecision::REFUSALS, ['something unexpected']) as $reason) {
                foreach ($readers as $reader => [$user, $company]) {
                    $page = app(PlatformRefusal::class)->explain(User::findOrFail($user->id), $key, AccessDecision::refuse($reason, $company));
                    $page['financeUrl'] = $page['financeUrl'] === null ? null : 'a link into Dot.Finance';
                    // A personal workspace is made with a random id; the two companies have fixed ones.
                    $page['companyUuid'] = $reader === 'personal workspace' && $page['companyUuid'] !== null ? 'the personal workspace' : $page['companyUuid'];
                    $pages["{$price} / {$reason} / {$reader}"] = $page;
                }
            }
        }

        return $pages;
    }

    public function test_every_refusal_page_reads_as_it_did_before_the_refactoring(): void
    {
        $pages = $this->pages();
        $path = base_path(self::FIXTURE);

        if (getenv('REFUSAL_WORDING_WRITE') === '1') {
            file_put_contents($path, json_encode($pages, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        }

        $this->assertFileExists($path);
        $expected = json_decode((string) file_get_contents($path), true);
        $this->assertCount(3 * 14 * 6, $expected);

        foreach ($expected as $case => $page) {
            $this->assertSame($page, $pages[$case] ?? null, $case);
        }
        $this->assertSame(array_keys($expected), array_keys($pages));
    }

    public function test_a_safe_redirect_is_kept_and_an_unsafe_one_dropped(): void
    {
        $owner = $this->person();
        $team = Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false]);
        $refusal = app(PlatformRefusal::class);

        $this->assertSame('/home', $refusal->explain($owner, 'hr', AccessDecision::refuse(AccessDecision::NOT_ACTIVATED, $team), '/home')['redirect']);
        $this->assertNull($refusal->explain($owner, 'hr', AccessDecision::refuse(AccessDecision::NOT_ACTIVATED, $team), 'https://elsewhere.example/')['redirect']);
    }
}
