<?php

namespace Tests\Feature\Controllers;

use App\Models\BusinessVerification;
use App\Models\EarnerProfile;
use App\Models\Gig;
use App\Models\GigReport;
use App\Models\PlatformFeature;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\SellsInLiveMode;
use Tests\TestCase;

/**
 * Refactoring Phase 5b: pins Gigs\GigModerationController (the moderators' queue, deciding a review, resolving a report):
 * who may reach it, that it stays open while the board is closed, the form checks and their words, and each outcome.
 */
class GigModerationControllerPinTest extends TestCase
{
    use RefreshDatabase;
    use SellsInLiveMode;

    private Team $acme;

    private User $owner;

    private User $reporter;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
        $this->goLive();
        $this->board(PlatformFeature::AVAILABLE);

        $this->owner = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $this->acme = Team::forceCreate(['user_id' => $this->owner->id, 'name' => 'Acme Salon', 'personal_team' => false]);
        $this->owner->switchTeam($this->acme);
        BusinessVerification::forceCreate([
            'team_id' => $this->acme->id, 'status' => BusinessVerification::VERIFIED, 'category' => 'registered_company', 'registered_name' => 'Acme Salon',
            'registration_country' => 'South Africa', 'applicant_role' => 'Owner', 'declared_at' => now(), 'verified_at' => now(), 'expires_at' => now()->addYear(),
        ]);
        $this->reporter = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
    }

    private function board(string $state): void
    {
        PlatformFeature::query()->updateOrInsert(['platform_key' => 'infodot', 'key' => 'gigs'], ['name' => 'Gig board', 'kind' => 'free', 'state' => $state]);
    }

    private function moderator(bool $twoFactor = true): User
    {
        $m = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $m->forceFill(['is_moderator' => true] + ($twoFactor ? ['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()] : []))->save();

        return $m;
    }

    private function postGig(int $price = 500): Gig
    {
        $this->actingAs($this->owner)->post(route('gigs.store', $this->acme), [
            'title' => 'Design a price list', 'brief' => 'One A4 price list for the salon, in our colours, as a PDF and a PNG for WhatsApp.',
            'category' => 'design', 'price' => $price, 'due_on' => now()->addDays(5)->toDateString(),
        ])->assertSessionHasNoErrors();

        return Gig::latest('id')->firstOrFail();
    }

    /** A gig under review: the earner handed in, the business opened a review, Dot.Finance answers every escrow call. */
    private function disputedGig(int $price = 500): Gig
    {
        config(['gigs.payments.enabled' => true, 'gigs.payments.url' => 'https://finance.test', 'gigs.payments.secret' => 'gig-escrow-test-secret']);
        Http::fake(['finance.test/api/gig-escrow/charges/*' => Http::response(['status' => 'ok'])]);

        $gig = $this->postGig($price);
        $earner = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        EarnerProfile::forceCreate(['user_id' => $earner->id, 'adult_confirmed_at' => now(), 'terms_version' => config('gigs.terms_version'), 'terms_accepted_at' => now(),
            'payout_recipient_id' => 77, 'payout_last4' => '6789', 'payout_bank_code' => '001', 'payout_saved_at' => now()]);
        $gig->forceFill(['status' => Gig::DELIVERED, 'earner_user_id' => $earner->id, 'chosen_at' => now()->subDay()])->save();
        $this->actingAs($this->owner)->post(route('gigs.dispute', $gig), ['reason' => 'Half the prices are wrong and the logo is missing entirely.'])->assertSessionHasNoErrors();

        return $gig->fresh();
    }

    private function reported(Gig $gig): GigReport
    {
        $this->actingAs($this->reporter)->post(route('gigs.report', $gig), ['about' => 'gig', 'reason' => 'They asked me to pay R200 to start.'])->assertSessionHasNoErrors();

        return GigReport::latest('id')->firstOrFail();
    }

    public function test_the_queue_is_not_found_for_anyone_but_a_moderator_with_two_factor(): void
    {
        $gig = $this->postGig();
        $report = $this->reported($gig);

        foreach ([$this->owner, $this->moderator(twoFactor: false)] as $who) {
            $this->actingAs($who)->get(route('moderation.gigs'))->assertNotFound();
            $this->actingAs($who)->post(route('moderation.gigs.decide', $gig), ['earner_share' => 0, 'note' => 'A long enough note.'])->assertNotFound();
            $this->actingAs($who)->post(route('moderation.gigs.resolve', $report), ['outcome' => 'dismissed', 'note' => 'Fine.'])->assertNotFound();
        }
        $this->assertSame('open', $report->fresh()->status);
    }

    public function test_the_queue_is_empty_when_nothing_is_open_and_stays_open_while_the_board_is_closed(): void
    {
        $this->board(PlatformFeature::DEVELOPMENT);

        $this->actingAs($this->moderator())->get(route('moderation.gigs'))->assertOk()
            ->assertViewHas('disputes', fn ($d) => $d->isEmpty())
            ->assertViewHas('reports', fn ($r) => $r->isEmpty());
    }

    public function test_the_queue_lists_open_reports_only(): void
    {
        $gig = $this->postGig();
        $open = $this->reported($gig);
        $closed = GigReport::create(['gig_id' => $gig->id, 'reporter_user_id' => $this->owner->id, 'about' => 'earner', 'reason' => 'Already handled.']);
        $closed->forceFill(['status' => 'dismissed'])->save();

        $this->actingAs($this->moderator())->get(route('moderation.gigs'))->assertOk()
            ->assertViewHas('reports', fn ($r) => $r->pluck('id')->all() === [$open->id]);
    }

    public function test_decide_checks_the_form_with_the_gig_price_in_its_words(): void
    {
        $gig = $this->postGig(1500);
        $moderator = $this->moderator();

        $this->actingAs($moderator)->post(route('moderation.gigs.decide', $gig), ['earner_share' => 1500.01, 'note' => 'Half of the work was usable.'])
            ->assertSessionHasErrors(['earner_share' => 'The earner can be paid at most the gig price, R1 500.00.']);
        $this->actingAs($moderator)->post(route('moderation.gigs.decide', $gig), ['earner_share' => '10.555', 'note' => 'Half of the work was usable.'])
            ->assertSessionHasErrors(['earner_share']);
        $this->actingAs($moderator)->post(route('moderation.gigs.decide', $gig), ['earner_share' => -1, 'note' => 'short'])
            ->assertSessionHasErrors(['earner_share', 'note']);
    }

    public function test_decide_on_a_gig_without_an_open_review_returns_to_the_queue_with_the_refusal(): void
    {
        $gig = $this->postGig();

        $this->actingAs($this->moderator())->post(route('moderation.gigs.decide', $gig), ['earner_share' => 100, 'note' => 'Half of the work was usable.'])
            ->assertRedirect(route('moderation.gigs'))
            ->assertSessionHasErrors(['gig' => 'This review is not open.']);
        $this->assertSame(Gig::OPEN, $gig->fresh()->status);
    }

    public function test_resolve_validates_the_outcome_and_note(): void
    {
        $report = $this->reported($this->postGig());

        $this->actingAs($this->moderator())->post(route('moderation.gigs.resolve', $report), ['outcome' => 'ignored', 'note' => 'abc'])
            ->assertSessionHasErrors(['outcome', 'note']);
        $this->assertSame('open', $report->fresh()->status);
    }

    public function test_resolve_dismissed_keeps_the_gig_and_flashes(): void
    {
        $gig = $this->postGig();
        $report = $this->reported($gig);
        $moderator = $this->moderator();

        $this->actingAs($moderator)->post(route('moderation.gigs.resolve', $report), ['outcome' => 'dismissed', 'note' => 'Nothing wrong here.'])
            ->assertRedirect(route('moderation.gigs'))
            ->assertSessionHas('status', 'Report resolved.');

        $report->refresh();
        $this->assertSame('dismissed', $report->status);
        $this->assertSame($moderator->id, (int) $report->resolved_by_user_id);
        $this->assertSame('Nothing wrong here.', $report->resolution_note);
        $this->assertSame(Gig::OPEN, $gig->fresh()->status);
    }

    public function test_resolve_actioned_takes_an_open_gig_down(): void
    {
        $gig = $this->postGig();
        $report = $this->reported($gig);

        $this->actingAs($this->moderator())->post(route('moderation.gigs.resolve', $report), ['outcome' => 'actioned', 'note' => 'Asking for money up front.'])
            ->assertRedirect(route('moderation.gigs'))->assertSessionHas('status', 'Report resolved.');

        $this->assertSame('actioned', $report->fresh()->status);
        $this->assertSame(Gig::CANCELLED, $gig->fresh()->status);
    }

    public function test_a_moderator_cannot_resolve_their_own_report(): void
    {
        $gig = $this->postGig();
        $moderator = $this->moderator();
        $this->actingAs($moderator)->post(route('gigs.report', $gig), ['about' => 'gig', 'reason' => 'They asked me to pay R200 to start.'])->assertSessionHasNoErrors();
        $report = GigReport::sole();

        $this->actingAs($moderator)->post(route('moderation.gigs.resolve', $report), ['outcome' => 'actioned', 'note' => 'My own report.'])
            ->assertRedirect(route('moderation.gigs'))
            ->assertSessionHasErrors(['gig' => 'A report is resolved by a moderator who did not make it.']);
        $this->assertSame('open', $report->fresh()->status);
        $this->assertSame(Gig::OPEN, $gig->fresh()->status);
    }

    public function test_decide_shares_out_the_held_payment_and_flashes(): void
    {
        $gig = $this->disputedGig(500);

        $this->actingAs($this->moderator())->post(route('moderation.gigs.decide', $gig), ['earner_share' => '250.50', 'note' => 'Half of the work was usable.'])
            ->assertRedirect(route('moderation.gigs'))
            ->assertSessionHas('status', 'Decided. The held payment is being shared out.');

        $gig->refresh();
        $this->assertSame(Gig::COMPLETED, $gig->status);
        $this->assertSame(25050, $gig->release_cents);
    }

    public function test_a_moderator_on_one_side_of_the_gig_cannot_decide_it(): void
    {
        $gig = $this->disputedGig();
        $insider = $this->moderator();
        $this->acme->users()->attach($insider, ['role' => 'editor']);

        $this->actingAs($insider)->post(route('moderation.gigs.decide', $gig), ['earner_share' => 100, 'note' => 'Half of the work was usable.'])
            ->assertRedirect(route('moderation.gigs'))
            ->assertSessionHasErrors(['gig' => 'A review is decided by a moderator who is on neither side of the gig.']);
        $this->assertSame(Gig::DISPUTED, $gig->fresh()->status);
    }
}
