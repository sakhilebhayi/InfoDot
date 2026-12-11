<?php

namespace Tests\Feature;

use App\Models\BusinessProcess;
use App\Models\Gig;
use App\Models\ProcessRunStep;
use App\Models\Seminar;
use App\Models\Solutions;
use App\Models\Team;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Knowledge\InAppNotices;
use App\Services\Processes\ProcessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Refactoring Phase 2f: the notice words no test read before the notice writer was split (solutions, seminars, a business's standing, gigs,
 * process steps and kinds of subject InfoDot does not know). Each wording is pinned exactly, with its link.
 */
class NoticeWordingTest extends TestCase
{
    use RefreshDatabase;

    private InAppNotices $notices;

    private User $owner;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->notices = app(InAppNotices::class);
        $this->owner = User::factory()->withPersonalTeam()->create(['email_verified_at' => now()]);
        $this->team = Team::forceCreate(['user_id' => $this->owner->id, 'name' => 'Acme Salon', 'personal_team' => false]);
        $this->owner->switchTeam($this->team);
        // The bell is read signed in: solutions and questions are found through the reader's own view of the library.
        $this->actingAs($this->owner);
    }

    /** @return array<string, mixed> */
    private function say(string $kind, string $type, int $id, string $ref = 'x', ?User $to = null): array
    {
        return $this->notices->describe(UserNotice::create(['user_id' => ($to ?? $this->owner)->id, 'kind' => $kind, 'subject_type' => $type,
            'subject_id' => $id, 'ref' => $ref.':'.uniqid(), 'created_at' => now()]));
    }

    private function seminar(array $extra = []): Seminar
    {
        return Seminar::create($extra + ['host_id' => $this->owner->id, 'title' => 'Cash flow basics', 'summary' => 's', 'starts_at' => now()->addDay(),
            'duration_minutes' => 60, 'join_url' => 'https://x.test/a', 'status' => 'published']);
    }

    public function test_a_solution_notice_names_the_solution_and_says_gone_once_it_is_not(): void
    {
        $solution = Solutions::withoutSyncingToSearch(fn () => Solutions::create(['user_id' => $this->owner->id, 'team_id' => $this->owner->current_team_id,
            'solution_title' => 'Count the till twice', 'solution_description' => 'How.', 'tags' => 'cash', 'duration' => 1, 'duration_type' => 'hours', 'steps' => 1]));

        $this->assertSame(['text' => 'Your solution “Count the till twice” was verified by a moderator.', 'url' => route('solutions.view', ['id' => $solution->id])],
            $this->say(UserNotice::SOLUTION_VERIFIED, 'solution', $solution->id));
        $this->assertSame(['text' => 'A solution of yours was verified; it is no longer available.', 'url' => null, 'gone' => true],
            $this->say(UserNotice::SOLUTION_VERIFIED, 'solution', $solution->id + 999));
    }

    public function test_a_draft_seminar_or_an_unknown_kind_of_subject_reads_as_gone(): void
    {
        $this->assertSame(['text' => 'A seminar notice that is no longer available.', 'url' => null, 'gone' => true],
            $this->say(UserNotice::SEMINAR_CHANGED, 'seminar', $this->seminar(['status' => Seminar::DRAFT])->id));
        $this->assertSame(['text' => 'Something happened to your work that is no longer available.', 'url' => null, 'gone' => true],
            $this->say('mystery', 'mystery', 1));
    }

    public function test_seminar_notices_say_who_removed_or_cancelled_it_and_what_happens_to_tickets(): void
    {
        $url = fn (Seminar $s) => route('seminars.show', ['seminar' => $s->id]);
        $hosted = $this->seminar();
        $removed = $this->seminar(['removed_at' => now(), 'removed_refunds' => 'complainants']);

        $this->assertSame('The seminar “Cash flow basics” was cancelled by its host. If you paid for a ticket, it is being refunded in full.', $this->say(UserNotice::SEMINAR_CANCELLED, 'seminar', $hosted->id)['text']);
        $this->assertSame('The seminar “Cash flow basics” was removed by a moderator. If you paid for a ticket and you are due a refund, we will tell you when it is made.', $this->say(UserNotice::SEMINAR_CANCELLED, 'seminar', $removed->id)['text']);
        $this->assertSame('A moderator removed your seminar “Cash flow basics”. Tickets are being refunded to the people who reported it. If you think this was a mistake, you can appeal once on the seminar page.', $this->say(UserNotice::SEMINAR_REMOVED, 'seminar', $removed->id)['text']);
        $this->assertSame('A different moderator looked at your appeal about the seminar “Cash flow basics”. The answer and its reason are on the seminar page.', $this->say(UserNotice::SEMINAR_APPEAL_DECIDED, 'seminar', $hosted->id)['text']);
        $link = $this->say(UserNotice::SEMINAR_LINK_BROKEN, 'seminar', $hosted->id);
        $this->assertSame(['text' => 'Someone could not open the meeting link for your seminar “Cash flow basics”. Please check it and fix it before the start.', 'url' => $url($hosted)], $link);
    }

    public function test_a_business_standing_notice_says_what_happened_to_a_featured_request_or_a_review(): void
    {
        $standing = route('business.standing', $this->team);

        $this->assertSame(['text' => 'The request to feature “Acme Salon” was declined. The reason is on its profile page.', 'url' => route('business.edit', $this->team).'#featured'],
            $this->say(UserNotice::BUSINESS_STANDING, 'business', $this->team->id, 'bs:feature:1:declined'));
        $this->assertSame(['text' => 'InfoDot wrote to “Acme Salon” about a review. Read it on its standing page.', 'url' => $standing],
            $this->say(UserNotice::BUSINESS_STANDING, 'business', $this->team->id, 'bs:review:1:noted'));
        $this->assertSame(['text' => 'Something happened to your work that is no longer available.', 'url' => null, 'gone' => true],
            $this->say(UserNotice::BUSINESS_STANDING, 'business', $this->team->id + 999, 'bs:review:1:noted'));
    }

    public function test_a_gig_notice_of_another_kind_has_general_words_and_a_missing_gig_reads_as_gone(): void
    {
        $gig = Gig::create(['team_id' => $this->team->id, 'posted_by_user_id' => $this->owner->id, 'title' => 'Design a price list', 'brief' => 'b', 'category' => 'design',
            'price_cents' => 50_000, 'fee_cents' => 5_000, 'currency' => 'ZAR', 'due_on' => now()->addDays(5)->toDateString(), 'status' => Gig::OPEN]);

        $this->assertSame(['text' => 'There is news on the gig “Design a price list”.', 'url' => route('gigs.show', $gig)], $this->say(UserNotice::ANSWER_RECEIVED, 'gig', $gig->id));

        $this->assertTrue($this->say(UserNotice::GIG_PAID, 'gig', $gig->id + 999)['gone'] ?? false);
    }

    public function test_a_step_notice_pointing_at_another_process_reads_as_gone(): void
    {
        $service = app(ProcessService::class);
        $make = fn (string $name) => $service->approve($service->create($this->team, $this->owner, ['name' => $name, 'steps' => [['title' => 'Count', 'approval' => true]]])->draft, $this->owner);
        $first = $make('Close the month');
        $other = $make('Open the shop');
        $step = ProcessRunStep::query()->whereKey($service->startRun($other, $this->owner, null, [])->steps()->value('id'))->firstOrFail();

        foreach ([UserNotice::PROCESS_SIGN_OFF_WANTED, UserNotice::PROCESS_STEP_ASSIGNED] as $kind) {
            $this->assertTrue($this->say($kind, 'process', $first->id, 'ps:'.$step->id)['gone'] ?? false, $kind);
            $this->assertArrayNotHasKey('gone', $this->say($kind, 'process', $other->id, 'ps:'.$step->id), $kind);
        }
        $this->assertInstanceOf(BusinessProcess::class, $first);
    }
}
