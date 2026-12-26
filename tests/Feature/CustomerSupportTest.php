<?php

namespace Tests\Feature;

use App\Mail\EnquiryActivity;
use App\Models\Enquiry;
use App\Models\EnquiryAnswerTimes;
use App\Models\EnquiryMessage;
use App\Models\Team;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Enquiries\EnquiryService;
use App\Services\Knowledge\NoticeWords;
use App\Services\Workspace\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Business Operating System R7: help requests in the business inbox get a priority, an answer-by time, a late list and a question to the customer. */
class CustomerSupportTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $member;

    private User $customer;

    private Team $acme;

    private int $sent = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        // A Wednesday, 10:00 in Johannesburg.
        Carbon::setTestNow('2027-02-03 08:00:00');
        $this->owner = User::factory()->withPersonalTeam()->create(['name' => 'Olive Owner']);
        $this->member = User::factory()->withPersonalTeam()->create(['name' => 'Moses Member']);
        $this->customer = User::factory()->withPersonalTeam()->create(['name' => 'Cara Customer']);
        $this->acme = Team::forceCreate(['user_id' => $this->owner->id, 'name' => 'Acme Pumps', 'personal_team' => false]);
        $this->acme->profileOrNew()->forceFill(['visibility' => 'public'])->save();
        $this->acme->users()->attach($this->member, ['role' => 'member']);
        $this->switch(true);
    }

    private function switch(bool $on): void
    {
        DB::table('platform_features')->where('key', 'customer_support')->update(['state' => $on ? 'available' : 'development']);
        $this->app->forgetScopedInstances();
    }

    private function request(string $category = 'support', string $subject = 'The pump has stopped'): Enquiry
    {
        $this->sent++;

        return app(EnquiryService::class)->start($this->customer, $this->acme, ['subject' => $subject, 'category' => $category, 'body' => 'It stopped working this morning, number '.$this->sent.'.'])->fresh();
    }

    /** @param array<string, mixed> $times */
    private function times(array $times): void
    {
        $this->actingAs($this->owner)->post(route('business.inbox.answer-times', $this->acme), $times)->assertRedirect(route('business.inbox', $this->acme))->assertSessionHasNoErrors();
    }

    /** @param array<string, mixed> $data */
    private function handle(Enquiry $e, array $data, ?User $as = null): void
    {
        $this->actingAs($as ?? $this->owner)->post(route('business.inbox.update', [$this->acme, $e]), $data)->assertRedirect()->assertSessionHasNoErrors();
    }

    private function by(Enquiry $e): ?string
    {
        return $e->fresh()->answer_by?->toDateTimeString();
    }

    public function test_no_support_features_appear_while_it_is_switched_off(): void
    {
        // Off before the first request: a controller already built in this test keeps the switch it was given.
        $this->switch(false);
        (new EnquiryAnswerTimes)->forceFill(['team_id' => $this->acme->id, 'normal' => 1])->save();
        $e = $this->request();
        $this->assertNull($this->by($e));

        $this->actingAs($this->owner)->get(route('business.inbox', $this->acme))->assertOk()->assertDontSee('Answer times')->assertDontSee('Late support requests')->assertDontSee('Support requests');
        $this->get(route('business.inbox', [$this->acme, 'status' => 'late']))->assertSessionHasErrors('status');
        $this->get(route('business.inbox.show', [$this->acme, $e]))->assertOk()->assertDontSee('Priority')->assertDontSee('Answer by');
        $this->post(route('business.inbox.answer-times', $this->acme), ['normal' => 2])->assertNotFound();

        $this->handle($e, ['status' => 'resolved', 'priority' => 'high']);
        $this->assertSame('normal', $e->fresh()->priority);
        $this->assertNull($e->fresh()->solved_asked_at);
        $this->assertSame(0, UserNotice::where('kind', UserNotice::ENQUIRY_RESOLVED)->count());
        $this->actingAs($this->customer)->get(route('inbox.show', $e))->assertOk()->assertDontSee('Did this solve it?');
        $this->post(route('inbox.solved', $e), ['solved' => 1])->assertNotFound();
    }

    public function test_no_time_is_set_until_the_business_sets_one_and_then_waiting_requests_get_it(): void
    {
        $e = $this->request();
        $quote = $this->request('quote', 'A new pump');
        $this->assertNull($this->by($e));

        $this->times(['high' => 1, 'normal' => 24, 'weekends' => 1]);
        $this->assertSame('2027-02-04 08:00:00', $this->by($e));
        $this->assertNull($this->by($quote), 'only support requests have a time');

        $before = $e->fresh()->updated_at->toDateTimeString();
        Carbon::setTestNow('2027-02-03 08:30:00');
        $this->times(['high' => 1, 'normal' => 48, 'weekends' => 1]);
        $this->assertSame('2027-02-05 08:00:00', $this->by($e));
        $this->assertSame($before, $e->fresh()->updated_at->toDateTimeString(), 'a new answer time does not move the conversation up the inbox');

        $this->handle($e, ['priority' => 'high']);
        $this->assertSame('2027-02-03 09:00:00', $this->by($e));
        $this->handle($e, ['priority' => 'low']);
        $this->assertNull($this->by($e), 'no time was set for low');
        $this->assertSame(2, EnquiryMessage::where('enquiry_id', $e->id)->where('body', 'like', 'Priority:%')->count());
    }

    public function test_weekends_are_passed_over_in_the_business_s_own_time_zone(): void
    {
        // Friday 18:00 in Johannesburg.
        Carbon::setTestNow('2027-02-05 16:00:00');
        $e = $this->request();
        $this->times(['normal' => 8]);
        // Six hours are left on Friday, so two hours into Monday, local time.
        $this->assertSame('2027-02-08 00:00:00', $this->by($e));
        $this->times(['normal' => 168]);
        $this->assertSame('2027-02-16 16:00:00', $this->by($e));
        $this->times(['normal' => 8, 'weekends' => 1]);
        $this->assertSame('2027-02-06 00:00:00', $this->by($e));

        // A message on Sunday counts from Monday morning.
        Carbon::setTestNow('2027-02-07 10:00:00');
        $this->times(['normal' => 8]);
        $this->assertSame('2027-02-08 06:00:00', $this->by($this->request()));
    }

    public function test_an_answer_stops_the_clock_and_the_next_message_starts_it_again(): void
    {
        $this->times(['normal' => 4, 'weekends' => 1]);
        $e = $this->request();
        $service = app(EnquiryService::class);

        Carbon::setTestNow('2027-02-03 09:00:00');
        $service->reply($e, $this->customer, 'It is also leaking.');
        $service->reply($e->fresh(), $this->owner, 'Ask the workshop.', [], true);
        $this->assertSame('2027-02-03 12:00:00', $this->by($e), 'a second message and an internal note change nothing');

        $service->reply($e->fresh(), $this->owner, 'Switch it off, we are coming.');
        $this->assertNull($this->by($e));

        Carbon::setTestNow('2027-02-04 08:00:00');
        $service->reply($e->fresh(), $this->customer, 'It is off now.');
        $this->assertSame('2027-02-04 12:00:00', $this->by($e));
        $this->handle($e, ['status' => 'resolved']);
        $this->assertNull($this->by($e));
        $this->handle($e, ['status' => 'open']);
        $this->assertSame('2027-02-04 12:00:00', $this->by($e));
    }

    public function test_the_late_list_shows_each_person_what_is_theirs_and_customers_see_none_of_it(): void
    {
        $this->times(['normal' => 4, 'high' => 1, 'weekends' => 1]);
        $late = $this->request(subject: 'Late pump');
        $given = $this->request(subject: 'Late valve');
        $this->handle($given, ['priority' => 'high', 'assigned_to' => $this->member->id]);
        Carbon::setTestNow('2027-02-03 13:00:00');
        $this->ageEarlierEnquiries();
        $fresh = $this->request(subject: 'New pipe');

        $list = fn (User $u) => $this->actingAs($u)->get(route('business.inbox', [$this->acme, 'status' => 'late']))->assertOk();
        $list($this->owner)->assertSeeInOrder(['Late valve', 'Late pump'])->assertDontSee('New pipe')->assertSee('Late support requests (2)')->assertSee('high priority')->assertSee('answer by Wed 3 Feb, 14:00');
        $list($this->member)->assertSee('Late valve')->assertDontSee('Late pump')->assertSee('Late support requests (1)')->assertDontSee('Save answer times');

        $why = collect(app(Workspace::class)->customers($this->acme, $this->owner)['items'])->pluck('why', 'title');
        $this->assertSame(['Late valve', 'Late pump', 'New pipe'], $why->keys()->all());
        $this->assertSame('Late, the answer was due Wed 3 Feb, 14:00', $why['Late pump']);

        $this->actingAs($this->customer)->get(route('inbox.show', $given))->assertOk()->assertDontSee('priority')->assertDontSee('Answer by')->assertDontSee('Late</span>', false);
        $this->get(route('inbox'))->assertOk()->assertDontSee('answer by')->assertDontSee('high priority');
        $this->post(route('business.inbox.answer-times', $this->acme), ['normal' => 1])->assertForbidden();
        $this->actingAs($this->member)->post(route('business.inbox.answer-times', $this->acme), ['normal' => 1])->assertForbidden();
        $this->assertSame(4, EnquiryAnswerTimes::where('team_id', $this->acme->id)->value('normal'));
        $this->assertNotNull($late);
        $this->assertNotNull($fresh);
    }

    public function test_the_customer_is_asked_once_and_yes_is_recorded(): void
    {
        $e = $this->request();
        $this->handle($e, ['status' => 'resolved']);
        $notice = UserNotice::where('user_id', $this->customer->id)->where('kind', UserNotice::ENQUIRY_RESOLVED)->sole();
        $this->assertSame('Acme Pumps marked your request “The pump has stopped” as resolved. Say whether it was.', app(NoticeWords::class)->describe($notice->load('user'))['text'] ?? null);
        Mail::assertQueued(EnquiryActivity::class, fn (EnquiryActivity $m) => $m->toCustomer && $m->envelope()->subject === 'Acme Pumps marked your request as resolved');

        $this->actingAs($this->customer)->get(route('inbox.show', $e))->assertSee('Did this solve it?');
        $this->actingAs($this->owner)->post(route('inbox.solved', $e), ['solved' => 1])->assertNotFound();
        $this->actingAs($this->customer)->post(route('inbox.solved', $e), ['solved' => 1])->assertRedirect();
        $this->assertTrue($e->fresh()->solved);
        $this->assertSame('resolved', $e->fresh()->status);

        $this->get(route('inbox.show', $e))->assertDontSee('Did this solve it?')->assertSee('You said this is solved.');
        $this->post(route('inbox.solved', $e), ['solved' => 0, 'still' => 'Changed my mind.'])->assertRedirect();
        $this->assertTrue($e->fresh()->solved, 'one answer each time it is resolved');
        $this->actingAs($this->owner)->get(route('business.inbox', $this->acme))->assertSee('1 of 1 customer answer in the last 90 days said the support request was solved.');
    }

    public function test_saving_the_form_again_asks_nothing_new_and_a_later_message_withdraws_the_yes(): void
    {
        $e = $this->request();
        $this->handle($e, ['status' => 'resolved']);
        // What the form really sends: every field, with only the follow-up date changed.
        $again = fn (string $day) => $this->handle($e, ['status' => 'resolved', 'priority' => 'normal', 'assigned_to' => '', 'follow_up_on' => $day]);
        $again('2027-02-10');
        $this->actingAs($this->customer)->post(route('inbox.solved', $e), ['solved' => 1]);
        $again('2027-02-11');
        $this->assertTrue($e->fresh()->solved);
        $this->assertSame(1, UserNotice::where('kind', UserNotice::ENQUIRY_RESOLVED)->count());

        Carbon::setTestNow('2027-02-05 08:00:00');
        $this->actingAs($this->customer)->post(route('inbox.reply', $e), ['body' => 'It has stopped once more.'])->assertSessionHasNoErrors();
        $this->assertSame('open', $e->fresh()->status);
        $this->assertNull($e->fresh()->solved, 'the earlier yes no longer holds');
        $this->actingAs($this->owner)->get(route('business.inbox.show', [$this->acme, $e]))->assertDontSee('Solved, says the customer');
    }

    public function test_not_yet_needs_words_opens_the_request_again_and_tells_the_business(): void
    {
        $this->times(['normal' => 4, 'weekends' => 1]);
        $e = $this->request();
        $this->handle($e, ['status' => 'resolved']);

        $this->actingAs($this->customer)->post(route('inbox.solved', $e), ['solved' => 0])->assertSessionHasErrors('still');
        $this->assertNull($e->fresh()->solved);

        Carbon::setTestNow('2027-02-04 08:00:00');
        $this->post(route('inbox.solved', $e), ['solved' => 0, 'still' => 'It stops after ten minutes.'])->assertRedirect()->assertSessionHasNoErrors();
        $e->refresh();
        $this->assertFalse($e->solved);
        $this->assertSame('open', $e->status);
        $this->assertNotNull($e->answer_by);
        $this->assertDatabaseHas('enquiry_messages', ['enquiry_id' => $e->id, 'kind' => 'customer', 'body' => 'It stops after ten minutes.']);
        $this->assertDatabaseHas('user_notices', ['user_id' => $this->owner->id, 'kind' => UserNotice::ENQUIRY_REPLY]);

        // Resolved again, asked again.
        $this->handle($e, ['status' => 'resolved']);
        $this->actingAs($this->customer)->get(route('inbox.show', $e))->assertSee('Did this solve it?');
    }

    public function test_another_enquiry_can_be_made_a_support_request_and_an_ordinary_one_asks_nothing(): void
    {
        $this->times(['normal' => 4, 'weekends' => 1]);
        $e = $this->request('general');
        $this->handle($e, ['status' => 'resolved']);
        $this->actingAs($this->customer)->get(route('inbox.show', $e))->assertDontSee('Did this solve it?');

        $this->handle($e, ['status' => 'open', 'support_request' => 1]);
        $this->assertSame('support', $e->fresh()->category);
        $this->assertSame('2027-02-03 12:00:00', $this->by($e));
        $this->actingAs($this->owner)->get(route('business.inbox', [$this->acme, 'about' => 'support']))->assertSee('The pump has stopped');
    }

    public function test_the_inbox_shows_times_where_people_are_and_not_the_server_s(): void
    {
        $e = $this->request();
        $this->actingAs($this->owner)->get(route('business.inbox.show', [$this->acme, $e]))->assertSee('3 Feb 2027, 10:00')->assertDontSee('08:00');
        $this->get(route('business.inbox', $this->acme))->assertSee('10:00</time>', false);
        $this->actingAs($this->customer)->get(route('inbox.show', $e))->assertSee('10:00</time>', false);
    }

    /** Earlier enquiries become older ones, so the daily limit for one customer is not what is tested. */
    private function ageEarlierEnquiries(): void
    {
        DB::table('enquiries')->update(['created_at' => now()->subDays(2)]);
    }
}
