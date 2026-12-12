<?php

namespace Tests\Feature\Commercial;

use App\Mail\LicenceNotice;
use App\Models\LicenceNoticeSent;
use App\Models\PlatformCatalogueEvent;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Commercial\BillingTestRecipients;
use App\Services\Knowledge\InAppNotices;
use App\Services\Licensing\LicenceReminders;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SellsInLiveMode;
use Tests\Feature\Licensing\LicenceTestCase;

/**
 * Commercial readiness C5: a licence payment received, a renewal paid and a cancellation tell the owner and administrators, by email and
 * in the app, once per event. Until InfoDot is live every licence and billing message goes only to a listed test address; everyone else
 * is skipped and the skip logged, and a reminder nobody received is not recorded as sent.
 */
class BillingNoticesTest extends LicenceTestCase
{
    use SellsInLiveMode;

    protected function setUp(): void
    {
        parent::setUp();
        $this->goLive();
    }

    /** InfoDot back in preparation, the way the emergency stop holds it. */
    private function preparation(): void
    {
        config(['commercial.force_off' => true]);
    }

    private function mailsTo(User $user, string $heading): int
    {
        return Mail::sent(LicenceNotice::class, fn (LicenceNotice $m) => $m->hasTo($user->email) && $m->heading === $heading)->count();
    }

    private function list(array $emails, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->administrator())->post(route('admin.platforms.commercial.recipients'), ['emails' => implode("\n", $emails), 'reason' => self::WHY]);
    }

    public function test_in_live_mode_a_paid_licence_tells_the_owner_and_administrators_once_by_email_and_in_the_app(): void
    {
        $team = $this->companyWithMembers(1);
        $admin = $this->join($team, 'admin');
        $member = $team->users()->where('users.id', '!=', $admin->id)->first();
        $batch = $this->pending($team->fresh(), 2);
        $event = $this->licenceEvent($batch, 'paid');

        $this->finance($event)->assertOk();
        $this->finance($event)->assertOk()->assertExactJson(['status' => 'duplicate']);

        $this->assertSame(1, $this->mailsTo($team->owner, 'Your licences are active'));
        $this->assertSame(1, $this->mailsTo($admin, 'Your licences are active'));
        $this->assertSame(0, $this->mailsTo($member, 'Your licences are active'));

        $mail = Mail::sent(LicenceNotice::class, fn (LicenceNotice $m) => $m->hasTo($team->owner->email))->first();
        $this->assertStringContainsString('2 extra user licences are now active, until', $mail->lines[0]);
        $this->assertStringContainsString('ZAR', $mail->lines[1]);
        $this->assertStringNotContainsString('PSK-', implode(' ', $mail->lines), 'The payment reference never goes in a message.');

        $notice = UserNotice::where('user_id', $team->owner->id)->where('kind', UserNotice::LICENCE_BILLING)->sole();
        $this->assertStringContainsString('was received and the licences are active', app(InAppNotices::class)->describe($notice)['text']);
        $this->assertSame(0, UserNotice::where('user_id', $member->id)->where('kind', UserNotice::LICENCE_BILLING)->count());
    }

    public function test_a_renewal_and_a_cancellation_have_their_own_words_and_a_failed_payment_is_left_to_its_reminder(): void
    {
        $team = $this->company();
        $batch = $this->paid($team, 1);

        $end = $batch->period_end;
        $this->finance($this->licenceEvent($batch, 'renewed', ['period_start' => $end->toIso8601String(), 'period_end' => $end->copy()->addMonth()->toIso8601String()]))
            ->assertExactJson(['status' => 'applied']);
        $this->assertSame(1, $this->mailsTo($team->owner, 'Your licences were renewed'));

        $this->finance($this->licenceEvent($batch->fresh(), 'cancelled'))->assertOk();
        $this->assertSame(1, $this->mailsTo($team->owner, 'Your licences will not renew'));
        $cancelled = Mail::sent(LicenceNotice::class, fn (LicenceNotice $m) => $m->heading === 'Your licences will not renew')->first();
        $this->assertStringContainsString('1 extra user licence will not renew. They stay active until', $cancelled->lines[0]);

        $before = Mail::sent(LicenceNotice::class)->count();
        $other = $this->paid($this->company(), 1);
        $sentForPaid = Mail::sent(LicenceNotice::class)->count() - $before;
        $this->finance($this->licenceEvent($other, 'payment_failed'))->assertOk();
        $this->assertSame($before + $sentForPaid, Mail::sent(LicenceNotice::class)->count(), 'A failed payment is told by its reminder, not twice.');
    }

    public function test_before_live_nobody_is_told_unless_their_address_is_listed_and_each_skip_is_logged(): void
    {
        Log::spy();
        $team = $this->companyWithMembers();
        $admin = $this->join($team, 'admin');
        $first = $this->pending($team->fresh(), 1);
        $second = $this->pending($team->fresh(), 1);
        $this->preparation();

        $this->finance($this->licenceEvent($first, 'paid'))->assertOk();
        Mail::assertNotSent(LicenceNotice::class);
        $this->assertSame(0, UserNotice::where('kind', UserNotice::LICENCE_BILLING)->count());
        Log::shouldHaveReceived('info')->withArgs(fn ($message, $context = []) => $message === 'billing.message_held' && ($context['kind'] ?? null) === 'billing_paid' && ! in_array($team->owner->email, $context, true));

        $this->list([' '.strtoupper($admin->email).' '])->assertSessionHasNoErrors();
        $this->finance($this->licenceEvent($second, 'paid'))->assertOk();
        $this->assertSame(1, $this->mailsTo($admin, 'Your licences are active'));
        $this->assertSame(0, $this->mailsTo($team->owner, 'Your licences are active'));
    }

    public function test_before_live_a_reminder_nobody_received_is_not_recorded_as_sent(): void
    {
        $team = $this->company();
        $batch = $this->paid($team, 1);
        $batch->forceFill(['period_end' => now()->addDays(3)])->save();
        Mail::fake();
        $this->preparation();

        app(LicenceReminders::class)->run();

        Mail::assertNotSent(LicenceNotice::class);
        $this->assertSame(0, LicenceNoticeSent::where('team_id', $team->id)->where('kind', 'renewal')->count());

        $this->list([$team->owner->email]);
        app(BillingTestRecipients::class)->all();
        app()->forgetScopedInstances();
        app(LicenceReminders::class)->run();
        $this->assertSame(1, $this->mailsTo($team->owner, 'Your licences renew soon'));
    }

    public function test_only_an_administrator_keeps_the_list_and_every_change_is_audited(): void
    {
        $this->list(['someone@example.com'], User::factory()->create())->assertForbidden();
        $this->list(['not an address'])->assertSessionHasErrors('refused');
        $this->list(array_map(fn ($i) => "t$i@example.com", range(1, 11)))->assertSessionHasErrors('refused');
        $this->assertSame([], app(BillingTestRecipients::class)->all());

        $admin = $this->administrator();
        $this->list(['Tester@Example.com', 'tester@example.com'], $admin)->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Saved. 1 test address may receive billing messages until InfoDot is live. The change is in the audit trail.');

        $row = PlatformCatalogueEvent::where('subject_type', 'commercial')->where('subject_key', 'test_recipients')->sole();
        $this->assertSame(['emails' => ['tester@example.com']], $row->after);
        $this->assertSame($admin->id, $row->actor_id);

        $this->actingAs($admin)->get(route('admin.platforms.commercial'))->assertOk()
            ->assertSee('data-commercial-recipients', false)->assertSee('Not used in live mode')->assertSee('Test addresses for billing messages changed');
    }
}
