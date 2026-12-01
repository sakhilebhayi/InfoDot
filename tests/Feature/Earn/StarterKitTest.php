<?php

namespace Tests\Feature\Earn;

use App\Actions\Jetstream\DeleteUser;
use App\Models\BusinessPack;
use App\Models\BusinessService;
use App\Models\PlatformFeature;
use App\Models\StarterKit;
use App\Models\Team;
use App\Models\TeamProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** R-76 P3: from a pack to a business that can take an enquiry and send an invoice, in one step and a checklist. */
class StarterKitTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private BusinessPack $pack;

    protected function setUp(): void
    {
        parent::setUp();
        PlatformFeature::query()->where('platform_key', 'infodot')->whereIn('key', ['business_packs', 'starter_kits'])->update(['state' => PlatformFeature::AVAILABLE]);
        BusinessPack::query()->update(['status' => BusinessPack::PUBLISHED]);
        $this->pack = BusinessPack::where('slug', 'flyer-menu-designer')->firstOrFail();
        $this->user = User::factory()->withPersonalTeam()->create(['email_verified_at' => now(), 'name' => 'Lerato Khumalo']);
    }

    public function test_the_kit_is_a_404_until_its_feature_is_open_and_needs_a_published_pack(): void
    {
        PlatformFeature::query()->where('key', 'starter_kits')->update(['state' => PlatformFeature::DEVELOPMENT]);
        $this->actingAs($this->user)->get(route('earn.kit', $this->pack))->assertNotFound();
        $this->actingAs($this->user)->get(route('earn.pack', $this->pack))->assertDontSee('Set up my starter kit');

        PlatformFeature::query()->where('key', 'starter_kits')->update(['state' => PlatformFeature::AVAILABLE]);
        $this->actingAs($this->user)->get(route('earn.pack', $this->pack))->assertSee('Set up my starter kit');
        BusinessPack::where('slug', 'online-tutor')->update(['status' => BusinessPack::IN_REVIEW]);
        $this->actingAs($this->user)->get(route('earn.kit', 'online-tutor'))->assertNotFound();
    }

    public function test_one_step_sets_up_a_private_business_with_the_pack_as_its_first_service(): void
    {
        $this->actingAs($this->user)->get(route('earn.kit', $this->pack))->assertOk()->assertSee('Lerato Flyer, menu and poster designer');
        $this->actingAs($this->user)->post(route('earn.kit.store', $this->pack), ['name' => 'Lerato Designs'])->assertRedirect(route('earn.kit', $this->pack));

        $kit = StarterKit::where('user_id', $this->user->id)->firstOrFail();
        $team = Team::findOrFail($kit->team_id);
        $this->assertSame('Lerato Designs', $team->name);
        $this->assertTrue($this->user->fresh()->ownsTeam($team));
        $this->assertSame(TeamProfile::PRIVATE, $team->profile->visibility);
        $this->assertSame($this->pack->offer, $team->profile->description);
        $this->assertTrue($team->acceptsEnquiries());
        $this->assertDatabaseHas('business_services', ['team_id' => $team->id, 'name' => $this->pack->title]);

        $this->actingAs($this->user)->post(route('earn.kit.store', $this->pack), ['name' => 'Second try'])->assertRedirect();
        $this->assertSame(1, StarterKit::count(), 'setting up twice gives the same kit');
    }

    public function test_the_checklist_ticks_infodot_steps_from_the_page_and_platform_steps_by_hand(): void
    {
        $this->actingAs($this->user)->post(route('earn.kit.store', $this->pack), ['name' => 'Lerato Designs']);
        $kit = StarterKit::firstOrFail();

        $html = $this->actingAs($this->user)->get(route('earn.kit', $this->pack))->assertOk()->getContent();
        $this->assertStringContainsString('Set your price', $html);
        $this->assertStringContainsString('Make your invoice', $html);
        $this->assertStringContainsString('Make your first design', $html);
        $this->assertStringContainsString(route('platform.launch', 'finance'), $html);
        $this->assertStringContainsString('5 of 6 steps left', $html);

        BusinessService::where('team_id', $kit->team_id)->update(['price_note' => 'From R150']);
        $kit->team->profile->forceFill(['visibility' => TeamProfile::PUBLIC])->save();
        $this->actingAs($this->user)->post(route('earn.kit.tick', $this->pack), ['step' => 'invoice', 'done' => 1])->assertRedirect();
        $this->actingAs($this->user)->post(route('earn.kit.tick', $this->pack), ['step' => 'nonsense', 'done' => 1])->assertSessionHasErrors('step');

        $this->assertSame(['invoice'], $kit->fresh()->ticked);
        $this->actingAs($this->user)->get(route('earn.kit', $this->pack))->assertSee('2 of 6 steps left');
    }

    public function test_a_pack_without_design_tools_has_no_design_step(): void
    {
        $tutor = BusinessPack::where('slug', 'online-tutor')->firstOrFail();
        $this->actingAs($this->user)->post(route('earn.kit.store', $tutor), ['name' => 'Lerato Tutoring']);
        $this->actingAs($this->user)->get(route('earn.kit', $tutor))->assertOk()->assertDontSee('Make your first design')->assertSee('Make your invoice');
    }

    public function test_the_kit_is_in_the_earn_export_and_goes_with_the_account(): void
    {
        $this->actingAs($this->user)->post(route('earn.kit.store', $this->pack), ['name' => 'Lerato Designs']);
        $this->assertStringContainsString('Lerato Designs', $this->actingAs($this->user)->get(route('earn.export'))->streamedContent());

        app(DeleteUser::class)->delete($this->user->fresh());
        $this->assertSame(0, StarterKit::count());
    }
}
