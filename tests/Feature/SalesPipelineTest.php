<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Enquiry;
use App\Models\EnquiryMessage;
use App\Models\Team;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Attachments\AttachmentAccess;
use App\Services\Enquiries\EnquiryService;
use App\Services\Enquiries\SalesPipeline;
use App\Services\Journey\BusinessFacts;
use App\Services\Knowledge\NoticeWords;
use App\Services\Platforms\PlatformRecommendations;
use App\Services\Workspace\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Business Operating System R7: possible sales in the business inbox, and people added by hand whose details are looked after. */
class SalesPipelineTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $member;

    private User $customer;

    private Team $acme;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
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
        DB::table('platform_features')->whereIn('key', ['sales_pipeline', 'customer_support'])->update(['state' => $on ? 'available' : 'development']);
        $this->app->forgetScopedInstances();
    }

    private function enquiry(string $category = 'quote', string $subject = 'A borehole pump'): Enquiry
    {
        return app(EnquiryService::class)->start($this->customer, $this->acme, ['subject' => $subject, 'category' => $category, 'body' => 'Please tell me about it: '.$subject.' and '.$category.'.'])->fresh();
    }

    /** @param array<string, mixed> $with */
    private function lead(User $by, array $with = []): Enquiry
    {
        $this->actingAs($by)->post(route('business.inbox.sales.store', $this->acme), $with + [
            'name' => 'Thandi Walk-in', 'phone' => '082 000 0000', 'source' => 'call', 'subject' => 'Two pumps for a farm', 'category' => 'quote', 'value' => 45000, 'month' => '2027-04', 'note' => 'Prefers mornings.',
        ])->assertSessionHasNoErrors()->assertRedirect();

        return Enquiry::whereNotNull('lead_source')->latest('id')->firstOrFail();
    }

    /** @param array<string, mixed> $data */
    private function sale(Enquiry $e, array $data, ?User $as = null): void
    {
        $this->actingAs($as ?? $this->owner)->post(route('business.inbox.sale', [$this->acme, $e]), $data)->assertSessionHasNoErrors()->assertRedirect();
    }

    private function url(string $query = ''): string
    {
        return route('business.inbox.sales', $this->acme).$query;
    }

    public function test_none_of_it_exists_while_it_is_switched_off(): void
    {
        $this->switch(false);
        $e = $this->enquiry();
        $this->assertNull($e->sale_stage);
        $this->actingAs($this->owner)->get(route('business.inbox', $this->acme))->assertOk()->assertDontSee('/inbox/sales');
        $this->get(route('business.inbox.show', [$this->acme, $e]))->assertOk()->assertDontSee('Add to sales')->assertDontSee('Expected value');
        $this->get($this->url())->assertNotFound();
        $this->get($this->url('/add'))->assertNotFound();
        $this->post(route('business.inbox.sales.store', $this->acme), [])->assertNotFound();
        $this->post(route('business.inbox.sale', [$this->acme, $e]), ['stage' => 'new'])->assertNotFound();
    }

    public function test_a_lead_disappears_with_the_switch_and_nobody_is_reminded_of_it(): void
    {
        $lead = $this->lead($this->owner);
        $lead->forceFill(['follow_up_on' => '2027-02-03'])->save();
        $this->switch(false);
        $this->assertFalse($this->owner->can('handle', $lead->fresh()));
        $this->assertSame(0, app(EnquiryService::class)->sendFollowUps());
        $this->assertStringNotContainsString('Two pumps', (string) json_encode(app(Workspace::class)->today($this->acme, $this->owner)));
        $this->switch(true);
        $this->assertStringContainsString('Two pumps', (string) json_encode(app(Workspace::class)->today($this->acme, $this->owner)));
        $this->assertSame(1, app(EnquiryService::class)->sendFollowUps());
    }

    public function test_a_lead_and_its_files_cannot_be_opened_while_it_is_switched_off(): void
    {
        $sales = app(SalesPipeline::class);
        $lead = $sales->add($this->acme, $this->owner, ['name' => 'Thandi Walk-in', 'phone' => '+27 82 000 0000', 'email' => null, 'source' => 'call', 'subject' => 'Two pumps', 'category' => 'quote', 'value' => null, 'month' => null, 'note' => 'A photo.']);
        $note = EnquiryMessage::where('enquiry_id', $lead->id)->where('kind', 'note')->firstOrFail();
        $file = $this->fileOn($note, $this->member);
        $this->assertTrue(app(AttachmentAccess::class)->canView($this->owner, $file));
        $this->switch(false);
        $this->assertFalse(app(AttachmentAccess::class)->canView($this->owner, $file->fresh()));
        $this->actingAs($this->owner)->get(route('attachments.show', $file))->assertNotFound();
        $this->get(route('business.inbox.show', [$this->acme, $lead]))->assertNotFound();
        $this->post(route('business.inbox.reply', [$this->acme, $lead]), ['body' => 'Another note.', 'internal' => 1])->assertNotFound();
        $this->post(route('business.inbox.update', [$this->acme, $lead]), ['assigned_to' => $this->member->id])->assertNotFound();
    }

    public function test_a_member_cannot_reach_a_sale_that_is_not_theirs(): void
    {
        $e = $this->enquiry();
        $lead = $this->lead($this->owner);
        $this->actingAs($this->member)->post(route('business.inbox.sale', [$this->acme, $e]), ['stage' => 'won'])->assertNotFound();
        $this->post(route('business.inbox.sale', [$this->acme, $lead]), ['stage' => 'won'])->assertNotFound();
        $this->post(route('business.inbox.clear', [$this->acme, $lead]))->assertNotFound();
        $this->assertSame('Thandi Walk-in', $lead->fresh()->lead_name);
    }

    public function test_it_works_without_support_requests(): void
    {
        DB::table('platform_features')->where('key', 'customer_support')->update(['state' => 'development']);
        $this->app->forgetScopedInstances();
        $lead = $this->lead($this->owner);
        $this->get($this->url())->assertOk()->assertSee('Two pumps for a farm');
        $this->get(route('business.inbox.show', [$this->acme, $lead]))->assertOk();
        $this->get(route('business.inbox', $this->acme))->assertOk()->assertSee('/inbox/sales');
    }

    private function fileOn(EnquiryMessage $note, User $by): Attachment
    {
        return Attachment::forceCreate(['uuid' => (string) Str::uuid(), 'user_id' => $by->id, 'attachable_type' => $note->getMorphClass(), 'attachable_id' => $note->id, 'kind' => 'image', 'name' => 'thandi.jpg', 'path' => 'x/thandi.jpg', 'mime' => 'image/jpeg', 'size' => 10]);
    }

    public function test_enquiries_about_buying_start_as_new_and_others_can_be_added_or_taken_out(): void
    {
        $quote = $this->enquiry();
        $general = $this->enquiry('general', 'Opening hours');
        $this->assertSame('new', $quote->sale_stage);
        $this->assertNull($general->sale_stage);

        $this->actingAs($this->owner)->get(route('business.inbox.show', [$this->acme, $general]))->assertSee('Add to sales');
        $this->sale($general, ['stage' => 'new']);
        $this->get($this->url())->assertSee('Opening hours')->assertSee('A borehole pump');

        $this->sale($quote, ['stage' => '', 'value' => 500]);
        $this->assertNull($quote->fresh()->sale_stage);
        $this->assertNull($quote->fresh()->sale_value);
        $this->get($this->url())->assertDontSee('A borehole pump');
        $this->assertDatabaseHas('enquiry_messages', ['enquiry_id' => $quote->id, 'kind' => 'event', 'body' => 'Taken out of the sales list']);
    }

    public function test_a_lost_sale_needs_a_reason_and_settling_it_leaves_the_conversation_alone(): void
    {
        $e = $this->enquiry();
        $this->actingAs($this->owner)->post(route('business.inbox.sale', [$this->acme, $e]), ['stage' => 'lost'])->assertSessionHasErrors('reason');
        $this->sale($e, ['stage' => 'lost', 'reason' => 'price', 'value' => 900]);
        $e->refresh();
        $this->assertSame(['lost', 'price', 'new'], [$e->sale_stage, $e->sale_lost_reason, $e->status]);
        $this->assertNotNull($e->sale_settled_at);

        // Saving again keeps the day it was settled and writes nothing new; moving it back clears both.
        Carbon::setTestNow('2027-02-05 08:00:00');
        $events = EnquiryMessage::where('enquiry_id', $e->id)->count();
        $this->sale($e, ['stage' => 'lost', 'reason' => 'price', 'value' => 900]);
        $this->assertSame('2027-02-03', $e->fresh()->sale_settled_at->toDateString());
        $this->assertSame($events, EnquiryMessage::where('enquiry_id', $e->id)->count());
        $this->sale($e, ['stage' => 'quoted', 'reason' => 'price', 'value' => 900]);
        $this->assertNull($e->fresh()->sale_lost_reason);
        $this->assertNull($e->fresh()->sale_settled_at);

        // The customer writing again does not move a won sale.
        $this->sale($e, ['stage' => 'won', 'value' => 900]);
        app(EnquiryService::class)->reply($e->fresh(), $this->customer, 'When will you come?');
        $this->assertSame('won', $e->fresh()->sale_stage);
    }

    public function test_a_support_request_leaves_the_open_sales(): void
    {
        $e = $this->enquiry();
        $this->actingAs($this->owner)->post(route('business.inbox.update', [$this->acme, $e]), ['support_request' => 1])->assertSessionHasNoErrors();
        $this->assertSame('support', $e->fresh()->category);
        $this->assertNull($e->fresh()->sale_stage);
    }

    public function test_the_list_adds_up_only_what_was_typed_and_each_person_sees_their_own(): void
    {
        $this->sale($this->enquiry(), ['stage' => 'quoted', 'value' => 1000, 'month' => '2027-03']);
        $mine = $this->lead($this->member);
        $this->sale($this->enquiry('product', 'A pressure tank'), ['stage' => 'quoted']);

        $this->actingAs($this->owner)->get($this->url())->assertOk()->assertSee('R1 000, from the 1 with a value')->assertSee('R45 000')->assertSee('expected March 2027')
            ->assertSee('A pressure tank')->assertSee('Two pumps for a farm')->assertSee('added by hand');
        $this->get($this->url('?who=unassigned'))->assertDontSee('Two pumps for a farm');
        $this->get($this->url('?stage=quoted'))->assertSee('A pressure tank')->assertDontSee('Two pumps for a farm');
        $this->get($this->url('?stage=won'))->assertSee('Nothing in Won');
        $this->get($this->url('/add'))->assertOk()->assertSee('Add someone')->assertDontSee('Enquiry</', false);

        $this->actingAs($this->member)->get($this->url())->assertOk()->assertSee('Two pumps for a farm')->assertDontSee('A pressure tank')->assertDontSee('R1 000');
        $this->get(route('business.inbox.show', [$this->acme, $mine]))->assertOk();
        $this->actingAs($this->customer)->get($this->url())->assertNotFound();
        $this->get(route('business.inbox.show', [$this->acme, $mine]))->assertNotFound();
        $this->post(route('business.inbox.clear', [$this->acme, $mine]))->assertNotFound();
    }

    public function test_a_person_added_by_hand_has_notes_and_no_conversation(): void
    {
        $lead = $this->lead($this->member);
        $this->assertSame($this->member->id, $lead->assigned_to);
        $this->assertSame('+27 82 000 0000', $lead->lead_phone);
        $this->assertStringNotContainsString('82 000', (string) DB::table('enquiries')->where('id', $lead->id)->value('lead_phone'), 'encrypted at rest');

        $page = route('business.inbox.show', [$this->acme, $lead]);
        $this->actingAs($this->member)->get($page)->assertOk()->assertSee('Thandi Walk-in')->assertSee('tel:+27820000000', false)->assertSee('Prefers mornings.')->assertSee('They called')
            ->assertDontSee('Reply to')->assertDontSee('former InfoDot user')->assertDontSee('Not yet</dd>', false)->assertDontSee('Not a sale');
        $this->post(route('business.inbox.reply', [$this->acme, $lead]), ['body' => 'Hello there'])->assertSessionHasErrors('body');
        $this->post(route('business.inbox.reply', [$this->acme, $lead]), ['body' => 'Called back, no answer.', 'internal' => 1])->assertSessionHasNoErrors();
        $this->post(route('business.inbox.sale', [$this->acme, $lead]), ['stage' => ''])->assertSessionHasErrors('stage');

        $this->sale($lead, ['stage' => 'won', 'value' => 45000], $this->member);
        $this->assertSame('resolved', $lead->fresh()->status);

        $this->post(route('business.inbox.sales.store', $this->acme), ['name' => 'No contact', 'source' => 'call', 'subject' => 'Something', 'category' => 'quote'])->assertSessionHasErrors(['phone', 'email']);
        $this->post(route('business.inbox.sales.store', $this->acme), ['name' => 'Bad phone', 'phone' => '12', 'source' => 'call', 'subject' => 'Something', 'category' => 'quote'])->assertSessionHasErrors('phone');

        // Given to someone else, the notice names it as it names an enquiry.
        $this->actingAs($this->owner)->post(route('business.inbox.update', [$this->acme, $lead]), ['assigned_to' => ''])->assertSessionHasNoErrors();
        $this->post(route('business.inbox.update', [$this->acme, $lead]), ['assigned_to' => $this->member->id])->assertSessionHasNoErrors();
        $notice = UserNotice::where('user_id', $this->member->id)->where('kind', UserNotice::ENQUIRY_ASSIGNED)->firstOrFail();
        $this->assertStringContainsString('Two pumps for a farm', (string) (app(NoticeWords::class)->describe($notice)['text'] ?? ''));
    }

    public function test_a_lead_is_never_counted_as_an_enquiry_received(): void
    {
        $this->lead($this->owner);
        $stats = app(EnquiryService::class)->stats($this->acme);
        $this->assertSame([[], 0], [$stats['by_status'], $stats['last_30_days']]);
        $this->assertSame(0, app(PlatformRecommendations::class)->facts($this->acme)['enquiries']);
        $this->assertSame(0, (int) (app(BusinessFacts::class)->for($this->acme)['enquiries']['total'] ?? 0));
        $this->assertSame([], app(Workspace::class)->customers($this->acme, $this->owner)['items']);
        $this->assertSame(0, app(EnquiryService::class)->unreadCount($this->owner));
        $this->actingAs($this->owner)->get(route('business.inbox', [$this->acme, 'status' => 'all']))->assertDontSee('Two pumps for a farm');
        $this->get(route('inbox'))->assertOk()->assertDontSee('Business inboxes you answer for');
    }

    public function test_the_customer_never_sees_the_sale(): void
    {
        $e = $this->enquiry();
        $this->sale($e, ['stage' => 'lost', 'reason' => 'price', 'value' => 98765, 'month' => '2027-05']);
        foreach ([route('inbox.show', $e), route('inbox')] as $url) {
            $this->actingAs($this->customer)->get($url)->assertOk()->assertSee('A borehole pump')->assertDontSee('98 765')->assertDontSee('The price')->assertDontSee('Sale:')->assertDontSee('May 2027');
        }
        $events = EnquiryMessage::where('enquiry_id', $e->id)->where('kind', 'event')->pluck('body');
        $this->assertNotEmpty($events);
        foreach ($events as $body) {
            $this->get(route('inbox.show', $e))->assertDontSee($body);
        }
        $this->post(route('business.inbox.sale', [$this->acme, $e]), ['stage' => 'won'])->assertNotFound();
        $this->assertSame(0, UserNotice::where('user_id', $this->customer->id)->count());
    }

    public function test_details_are_removed_on_request_and_only_the_figures_stay(): void
    {
        $lead = $this->lead($this->member);
        $note = EnquiryMessage::where('enquiry_id', $lead->id)->where('kind', 'note')->firstOrFail();
        $file = $this->fileOn($note, $this->member);

        $this->actingAs($this->member)->post(route('business.inbox.clear', [$this->acme, $lead]))->assertRedirect($this->url());
        $row = (array) DB::table('enquiries')->where('id', $lead->id)->first();
        $this->assertSame(['Details removed', null, null, null, 'new', 45000], [$row['subject'], $row['lead_name'], $row['lead_phone'], $row['lead_email'], $row['sale_stage'], (int) $row['sale_value']]);
        $this->assertSame(0, EnquiryMessage::where('enquiry_id', $lead->id)->count());
        $this->assertNull(Attachment::find($file->id));

        $this->get($this->url())->assertOk()->assertSee('No open sales')->assertDontSee('R45 000');
        $this->get(route('business.inbox.show', [$this->acme, $lead]))->assertOk()->assertSee('were removed on 3 February 2027')->assertDontSee('Add note')->assertDontSee('Handling</h2>', false);
        $this->post(route('business.inbox.reply', [$this->acme, $lead]), ['body' => 'It was Thandi.', 'internal' => 1])->assertSessionHasErrors('body');
        $this->post(route('business.inbox.update', [$this->acme, $lead]), ['follow_up_on' => '2027-02-10'])->assertSessionHasErrors('body');
        $this->post(route('business.inbox.sale', [$this->acme, $lead]), ['stage' => 'won'])->assertSessionHasErrors('stage');

        // A sale that was won still counts after the person's details are gone.
        $won = $this->lead($this->member, ['value' => 7000]);
        $this->sale($won, ['stage' => 'won', 'value' => 7000], $this->member);
        $this->post(route('business.inbox.clear', [$this->acme, $won]))->assertRedirect();
        $this->get($this->url('?stage=won'))->assertSee('R7 000')->assertSee('Details removed')->assertDontSee('Thandi');

        // An enquiry somebody sent is theirs as well, so it is not cleared this way.
        $this->actingAs($this->owner)->post(route('business.inbox.clear', [$this->acme, $this->enquiry()]))->assertNotFound();
    }

    public function test_details_go_two_years_after_the_last_change_even_while_it_is_switched_off(): void
    {
        $old = $this->lead($this->owner);
        $kept = $this->lead($this->owner, ['name' => 'Still talking']);
        $sent = $this->enquiry();
        Carbon::setTestNow('2028-06-01 08:00:00');
        app(EnquiryService::class)->reply($kept->fresh(), $this->owner, 'Called again.', [], true);
        Carbon::setTestNow('2029-02-04 08:00:00');
        $this->switch(false);
        $this->artisan('enquiries:clear-old-leads')->expectsOutput('Cleared: 1')->assertSuccessful();
        $this->assertNull($old->fresh()->lead_name);
        $this->assertSame('Still talking', $kept->fresh()->lead_name);
        $this->assertSame('A borehole pump', $sent->fresh()->subject);
        $this->artisan('enquiries:clear-old-leads')->expectsOutput('Cleared: 0');
    }
}
