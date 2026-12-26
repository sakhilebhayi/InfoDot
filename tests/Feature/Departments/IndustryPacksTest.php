<?php

namespace Tests\Feature\Departments;

use App\Models\Team;
use App\Models\User;
use App\Services\Departments\DepartmentPage;
use App\Services\Departments\DepartmentRecords;
use App\Services\Departments\DepartmentService;
use App\Support\Departments;
use App\Support\Industry;
use App\Support\IndustryPacks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Business Operating System R8: a kind of business sees its own processes and the usual names in its departments, and nobody else's. */
class IndustryPacksTest extends TestCase
{
    use BuildsPrivateDepartment;
    use RefreshDatabase;

    /** @return list<string> */
    private function ready(User $user, string $key): array
    {
        app(DepartmentRecords::class)->forget();
        $department = app(DepartmentRecords::class)->of($this->team)->get($key);

        return app(DepartmentPage::class)->for($this->team->fresh(), $user, $department)['ready']->pluck('slug')->all();
    }

    private function isA(?string $industry): void
    {
        Team::whereKey($this->team->id)->update(['industry' => $industry]);
        $this->team->refresh();
    }

    public function test_every_pack_is_for_a_known_industry_and_only_adds_to_general_departments(): void
    {
        foreach (IndustryPacks::all() as $industry => $pack) {
            $this->assertTrue(Industry::valid($industry), $industry);
            $this->assertSame([], array_diff(array_keys($pack['names']), array_keys(Departments::all())), $industry);
            $this->assertSame([], array_diff($pack['processes'], array_keys(Departments::all())), $industry);
            foreach ($pack['names'] as $key => $name) {
                $this->assertNotContains($name, [Departments::all()[$key]['name'], Departments::all()[$key]['plain_name'] ?? null], $industry.': '.$key.' is already called that');
            }
            foreach ($pack['processes'] as $slug => $department) {
                $this->assertSame($department, Departments::ofTemplate($slug), $slug);
            }
        }
    }

    public function test_only_that_kind_of_business_is_offered_its_processes_and_they_come_first(): void
    {
        $this->buildPrivateDepartment(private: false);
        app(DepartmentService::class)->save($this->team, 'operations');
        $general = $this->ready($this->manager, 'operations');
        $this->assertSame([], array_intersect($general, array_merge(...array_values(array_map(fn (array $p) => array_keys($p['processes']), IndustryPacks::all())))));

        foreach (array_keys(IndustryPacks::all()) as $industry) {
            $this->isA($industry);
            $this->assertSame([...IndustryPacks::processesFor($industry, 'operations'), ...$general], $this->ready($this->manager, 'operations'), $industry);
        }

        $this->isA('mining');
        $this->assertSame($general, $this->ready($this->manager, 'operations'));
    }

    public function test_the_settings_suggest_the_usual_name_and_change_nothing(): void
    {
        $this->buildPrivateDepartment(private: false);
        app(DepartmentService::class)->save($this->team, 'operations');
        $page = route('business.departments.settings', [$this->team, 'operations']);
        $this->actingAs($this->owner)->get($page)->assertOk()->assertDontSee('often call it');

        $this->isA('hospitality');
        $this->actingAs($this->owner->fresh())->get($page)->assertOk()->assertSee('Businesses like yours often call it Kitchen and service.')->assertSee('value="Operations"', false);
        $this->assertNull(app(DepartmentRecords::class)->of($this->team)->get('operations')->name);

        app(DepartmentService::class)->save($this->team, 'operations', ['name' => 'Kitchen and service']);
        $this->actingAs($this->owner->fresh())->get($page)->assertOk()->assertDontSee('often call it');
    }
}
