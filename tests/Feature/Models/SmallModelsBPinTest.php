<?php

namespace Tests\Feature\Models;

use App\Models\Answer;
use App\Models\BusinessAnnouncement;
use App\Models\BusinessPack;
use App\Models\BusinessPackRating;
use App\Models\BusinessPackSuggestion;
use App\Models\DotPlatform;
use App\Models\EnquiryBlock;
use App\Models\Gig;
use App\Models\GigRating;
use App\Models\GigReport;
use App\Models\Like;
use App\Models\PartnerCommission;
use App\Models\PlatformActivity;
use App\Models\Referral;
use App\Models\ReferralCode;
use App\Models\Seminar;
use App\Models\SeminarRegistration;
use App\Models\SeminarRemovalAppeal;
use App\Models\SeminarTicketSale;
use App\Models\SolutionConfirmation;
use App\Models\SolutionRecommendation;
use App\Models\Solutions;
use App\Models\SolutionVersion;
use App\Models\SsoPlatformSession;
use App\Models\Team;
use App\Models\TeamLicence;
use App\Models\Topic;
use App\Models\User;
use App\Models\UserAchievement;
use App\Models\UserTopicBadge;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Refactoring Phase 4h: pins the relations, casts, scopes, constants and helper methods of eighteen small models
 * (SsoPlatformSession, GigRating, GigReport, Like, BusinessAnnouncement, SeminarRemovalAppeal, PlatformActivity,
 * SolutionVersion, SolutionRecommendation, BusinessPack, PartnerCommission, ReferralCode, UserTopicBadge, EnquiryBlock,
 * TeamLicence, SeminarTicketSale, UserAchievement, SolutionConfirmation) exactly as they behave today.
 */
class SmallModelsBPinTest extends TestCase
{
    use RefreshDatabase;

    private const NOW = '2026-12-12 10:00:00';

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function person(): User
    {
        return User::factory()->create();
    }

    private function company(): Team
    {
        return Team::factory()->create();
    }

    private function gigFor(Team $team): Gig
    {
        $id = DB::table('gigs')->insertGetId([
            'uuid' => (string) Str::uuid(), 'team_id' => $team->id, 'title' => 'Logo', 'brief' => 'A logo', 'category' => 'design',
            'price_cents' => 50000, 'fee_cents' => 5000, 'due_on' => '2026-12-31', 'status' => 'open',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Gig::findOrFail($id);
    }

    private function seminarBy(User $host): int
    {
        return DB::table('seminars')->insertGetId([
            'host_id' => $host->id, 'title' => 'Tax basics', 'summary' => 'Short', 'starts_at' => '2026-12-20 10:00:00',
            'duration_minutes' => 60, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function solutionBy(User $author, string $visibility): int
    {
        return DB::table('solutions')->insertGetId([
            'user_id' => $author->id, 'solution_title' => 'Invoice on time', 'visibility' => $visibility,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function answerBy(User $author): int
    {
        $question = DB::table('questions')->insertGetId([
            'user_id' => $author->id, 'question' => 'How?', 'visibility' => 'public', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('answers')->insertGetId([
            'uuid' => (string) Str::uuid(), 'question_id' => $question, 'user_id' => $author->id, 'body' => 'Like this',
            'body_hash' => Answer::hashBody('Like this'), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function topicNamed(string $slug): int
    {
        return DB::table('topics')->insertGetId(['slug' => $slug, 'name' => 'Topic '.$slug, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function packAttributes(array $overrides = []): array
    {
        return array_merge([
            'slug' => 'pin-pack-'.Str::random(6), 'title' => 'Pin pack', 'offer' => 'An offer', 'who_buys' => 'People', 'price_note' => 'R100',
            'needs' => 'A phone', 'first_customer' => 'Ask', 'templates' => 'Hi', 'legal_tax' => 'None', 'first_1000' => 'One',
            'starts_with' => 'phone', 'place' => 'online', 'skills' => ['talk'], 'enjoys' => ['people'], 'tools' => ['tasks'],
        ], $overrides);
    }

    private function assertBelongsTo(BelongsTo $relation, string $related, string $foreignKey): void
    {
        $this->assertInstanceOf($related, $relation->getRelated());
        $this->assertSame($foreignKey, $relation->getForeignKeyName());
    }

    public function test_sso_platform_session(): void
    {
        $user = $this->person();
        $platformId = DB::table('dot_platforms')->insertGetId([
            'name' => 'Dot.Pin', 'slug' => 'pin', 'domain' => 'pin.test', 'oauth_client_id' => 'pin-client', 'redirect_uris' => '[]',
            'scopes' => '[]', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $session = SsoPlatformSession::create(['user_id' => $user->id, 'dot_platform_id' => $platformId, 'last_issued_at' => '2026-12-01 08:30:00']);
        $session = $session->fresh();

        $this->assertSame([], $session->getGuarded());
        $this->assertInstanceOf(Carbon::class, $session->last_issued_at);
        $this->assertSame('2026-12-01 08:30:00', $session->last_issued_at->format('Y-m-d H:i:s'));

        $this->assertBelongsTo($session->user(), User::class, 'user_id');
        $this->assertSame($user->id, $session->user->id);

        $this->assertBelongsTo($session->platform(), DotPlatform::class, 'dot_platform_id');
        $this->assertSame($platformId, $session->platform->id);
        $this->assertSame('pin-client', $session->platform->oauth_client_id);
    }

    public function test_gig_rating(): void
    {
        $this->assertSame('business_rates_earner', GigRating::BUSINESS_RATES_EARNER);
        $this->assertSame('earner_rates_business', GigRating::EARNER_RATES_BUSINESS);

        $gig = $this->gigFor($this->company());
        $rating = GigRating::create(['gig_id' => $gig->id, 'direction' => GigRating::BUSINESS_RATES_EARNER, 'score' => 5, 'comment' => 'Great']);

        $this->assertSame([], $rating->getGuarded());
        $this->assertBelongsTo($rating->gig(), Gig::class, 'gig_id');
        $this->assertSame($gig->id, $rating->fresh()->gig->id);
    }

    public function test_gig_report(): void
    {
        $this->assertSame(['gig' => 'The gig itself', 'business' => 'The business', 'earner' => 'The earner'], GigReport::ABOUT);

        $gig = $this->gigFor($this->company());
        $report = GigReport::create(['gig_id' => $gig->id, 'about' => 'gig', 'reason' => 'Spam'])->fresh();

        $this->assertSame([], $report->getGuarded());
        $this->assertSame('open', $report->status);
        $this->assertNull($report->resolved_at);

        $report->update(['resolved_at' => '2026-12-02 09:00:00']);
        $this->assertInstanceOf(Carbon::class, $report->fresh()->resolved_at);
        $this->assertSame('2026-12-02 09:00:00', $report->fresh()->resolved_at->format('Y-m-d H:i:s'));

        $this->assertBelongsTo($report->gig(), Gig::class, 'gig_id');
        $this->assertSame($gig->id, $report->gig->id);
    }

    public function test_like_fillable_soft_deletes_and_relations(): void
    {
        $author = $this->person();
        $other = $this->person();
        $third = $this->person();
        $public = $this->solutionBy($author, 'public');
        $company = $this->solutionBy($author, 'company');
        $type = (new Solutions)->getMorphClass();
        $this->assertSame('solutions', $type);

        $this->assertSame(['like'], (new Like)->getFillable());
        $filled = new Like(['like' => true, 'user_id' => 9, 'parent_id' => 3, 'likable_id' => 1]);
        $this->assertSame(['like' => true], $filled->getAttributes());

        $root = (new Like)->forceFill(['user_id' => $author->id, 'like' => true, 'likable_type' => $type, 'likable_id' => $public]);
        $root->save();
        Carbon::setTestNow('2026-12-12 10:00:05');
        $newer = (new Like)->forceFill(['user_id' => $third->id, 'parent_id' => $root->id, 'like' => true, 'likable_type' => $type, 'likable_id' => $public]);
        $newer->save();
        Carbon::setTestNow('2026-12-12 10:00:01');
        $older = (new Like)->forceFill(['user_id' => $other->id, 'parent_id' => $root->id, 'like' => false, 'likable_type' => $type, 'likable_id' => $public]);
        $older->save();
        Carbon::setTestNow();
        $hidden = (new Like)->forceFill(['user_id' => $other->id, 'like' => true, 'likable_type' => $type, 'likable_id' => $company]);
        $hidden->save();

        // like has no cast: the database integer comes back as it is.
        $this->assertSame(1, $root->fresh()->like);
        $this->assertSame(0, $older->fresh()->like);

        // scopeParent keeps only rows without a parent.
        $this->assertEqualsCanonicalizing([$root->id, $hidden->id], Like::query()->parent()->pluck('id')->all());

        // children: HasMany on parent_id, oldest first.
        $children = $root->children();
        $this->assertInstanceOf(HasMany::class, $children);
        $this->assertSame('parent_id', $children->getForeignKeyName());
        $this->assertSame([$older->id, $newer->id], $root->children->pluck('id')->all());

        $this->assertBelongsTo($root->user(), User::class, 'user_id');
        $this->assertSame($author->id, $root->user->id);

        $this->assertInstanceOf(MorphTo::class, $root->likable());
        $this->assertInstanceOf(Solutions::class, $root->likable);
        $this->assertSame($public, $root->likable->id);
        // The solution's visibility scope still applies through likable: a company solution with nobody signed in is not found.
        $this->assertNull($hidden->fresh()->likable);

        $root->delete();
        $this->assertNotNull(Like::withTrashed()->find($root->id)->deleted_at);
        $this->assertNull(Like::find($root->id));
    }

    public function test_business_announcement_fillable_casts_and_relations(): void
    {
        $this->assertSame(['title', 'body', 'published_at', 'ends_at'], (new BusinessAnnouncement)->getFillable());
        $filled = new BusinessAnnouncement(['title' => 'T', 'team_id' => 5, 'user_id' => 6]);
        $this->assertSame(['title' => 'T'], $filled->getAttributes());

        $team = $this->company();
        $author = $this->person();
        $a = (new BusinessAnnouncement)->forceFill(['team_id' => $team->id, 'user_id' => $author->id, 'title' => 'New branch', 'body' => 'Open',
            'published_at' => '2026-12-01 08:00:00']);
        $a->save();
        $a = $a->fresh();

        $this->assertInstanceOf(Carbon::class, $a->published_at);
        $this->assertNull($a->ends_at);

        $this->assertBelongsTo($a->team(), Team::class, 'team_id');
        $this->assertSame($team->id, $a->team->id);
        $this->assertBelongsTo($a->author(), User::class, 'user_id');
        $this->assertSame($author->id, $a->author->id);

        $a->forceFill(['user_id' => null])->save();
        $this->assertNull($a->fresh()->author);
    }

    public function test_business_announcement_showing_edges(): void
    {
        Carbon::setTestNow(self::NOW);
        $team = $this->company();
        $make = function (string $published, ?string $ends) use ($team): BusinessAnnouncement {
            $a = (new BusinessAnnouncement)->forceFill(['team_id' => $team->id, 'title' => $published.'|'.$ends, 'body' => 'b',
                'published_at' => $published, 'ends_at' => $ends]);
            $a->save();

            return $a->fresh();
        };

        $cases = [
            'published now, no end' => [$make('2026-12-12 10:00:00', null), true],
            'published before, no end' => [$make('2026-12-11 10:00:00', null), true],
            'published in a second' => [$make('2026-12-12 10:00:01', null), false],
            'ends in a second' => [$make('2026-12-11 10:00:00', '2026-12-12 10:00:01'), true],
            'ends exactly now' => [$make('2026-12-11 10:00:00', '2026-12-12 10:00:00'), false],
            'ended before' => [$make('2026-12-10 10:00:00', '2026-12-11 10:00:00'), false],
        ];

        $showing = BusinessAnnouncement::query()->showing()->pluck('id')->all();
        foreach ($cases as $label => [$a, $expected]) {
            $this->assertSame($expected, $a->isShowing(), $label);
            $this->assertSame($expected, in_array($a->id, $showing, true), $label.' (scope)');
        }
    }

    public function test_seminar_removal_appeal(): void
    {
        $this->assertSame('open', SeminarRemovalAppeal::OPEN);
        $this->assertSame('reinstated', SeminarRemovalAppeal::REINSTATED);
        $this->assertSame('denied', SeminarRemovalAppeal::DENIED);
        $this->assertSame(['seminar_id', 'host_id', 'message', 'status', 'resolved_by', 'resolution_note', 'resolved_at'], (new SeminarRemovalAppeal)->getFillable());

        $host = $this->person();
        $seminarId = $this->seminarBy($host);
        $appeal = SeminarRemovalAppeal::create(['seminar_id' => $seminarId, 'host_id' => $host->id, 'message' => 'Please'])->fresh();

        $this->assertSame(SeminarRemovalAppeal::OPEN, $appeal->status);
        $this->assertNull($appeal->resolved_at);
        $appeal->update(['resolved_at' => '2026-12-03 12:00:00', 'status' => SeminarRemovalAppeal::DENIED]);
        $this->assertInstanceOf(Carbon::class, $appeal->fresh()->resolved_at);

        $this->assertBelongsTo($appeal->seminar(), Seminar::class, 'seminar_id');
        $this->assertSame($seminarId, $appeal->seminar->id);
    }

    public function test_platform_activity(): void
    {
        $this->assertSame(['everyone', 'approvers', 'person'], PlatformActivity::AUDIENCES);
        $this->assertSame(['overdue', 'due_today', 'due_soon', 'approval', 'reply', 'review', 'in_progress', 'information'], PlatformActivity::KINDS);
        $this->assertSame(['platform', 'team_id', 'external_id', 'audience', 'user_id', 'title', 'what', 'url', 'priority', 'kind', 'due_on', 'happened_at'],
            (new PlatformActivity)->getFillable());

        $team = $this->company();
        $unsaved = new PlatformActivity(['team_id' => (string) $team->id, 'user_id' => null]);
        $this->assertSame($team->id, $unsaved->team_id);
        $this->assertNull($unsaved->user_id);

        $activity = PlatformActivity::create(['platform' => 'tasks', 'team_id' => $team->id, 'external_id' => 'x-1', 'audience' => 'everyone',
            'title' => 'Task', 'what' => 'Due', 'url' => 'https://tasks.test/1', 'due_on' => '2026-12-15 14:30:00', 'happened_at' => '2026-12-12 09:15:00'])->fresh();

        $this->assertSame('normal', $activity->priority);
        $this->assertNull($activity->kind);
        $this->assertInstanceOf(Carbon::class, $activity->due_on);
        $this->assertSame('2026-12-15 00:00:00', $activity->due_on->format('Y-m-d H:i:s'));
        $this->assertInstanceOf(Carbon::class, $activity->happened_at);
        $this->assertSame('2026-12-12 09:15:00', $activity->happened_at->format('Y-m-d H:i:s'));
        $this->assertIsInt($activity->team_id);

        $this->assertBelongsTo($activity->team(), Team::class, 'team_id');
        $this->assertSame($team->id, $activity->team->id);
    }

    public function test_solution_version(): void
    {
        $author = $this->person();
        $contributor = $this->person();
        $solution = $this->solutionBy($author, 'public');

        $this->assertFalse((new SolutionVersion)->usesTimestamps());
        $this->assertSame(['solution_id', 'version', 'solution_title', 'solution_description', 'steps', 'author_id', 'contributor_id', 'summary', 'created_at'],
            (new SolutionVersion)->getFillable());

        $first = SolutionVersion::create(['solution_id' => $solution, 'version' => 1, 'solution_title' => 'T', 'steps' => [['title' => 'One']],
            'author_id' => $author->id])->fresh();
        // No timestamps: created_at stays empty unless the caller gives it.
        $this->assertNull($first->created_at);
        $this->assertSame([['title' => 'One']], $first->steps);
        $this->assertNull($first->contributor);

        $second = SolutionVersion::create(['solution_id' => $solution, 'version' => 2, 'solution_title' => 'T', 'steps' => [],
            'author_id' => $author->id, 'contributor_id' => $contributor->id, 'created_at' => '2026-12-05 10:00:00'])->fresh();
        $this->assertInstanceOf(Carbon::class, $second->created_at);
        $this->assertSame([], $second->steps);

        $this->assertBelongsTo($second->contributor(), User::class, 'contributor_id');
        $this->assertSame($contributor->id, $second->contributor->id);
    }

    public function test_solution_recommendation(): void
    {
        $author = $this->person();
        $recommender = $this->person();
        $answer = $this->answerBy($author);
        $company = $this->solutionBy($author, 'company');

        $this->assertFalse((new SolutionRecommendation)->usesTimestamps());
        $this->assertSame(['answer_id', 'solution_id', 'recommender_id', 'created_at'], (new SolutionRecommendation)->getFillable());

        $rec = SolutionRecommendation::create(['answer_id' => $answer, 'solution_id' => $company, 'recommender_id' => $recommender->id])->fresh();
        $this->assertNull($rec->created_at);

        $this->assertBelongsTo($rec->answer(), Answer::class, 'answer_id');
        $this->assertSame($answer, $rec->answer->id);

        $this->assertBelongsTo($rec->solution(), Solutions::class, 'solution_id');
        // Unscoped: a company solution is found even with nobody signed in.
        $this->assertSame($company, $rec->solution->id);
        $this->assertNull(Solutions::find($company));

        $this->assertBelongsTo($rec->recommender(), User::class, 'recommender_id');
        $this->assertSame($recommender->id, $rec->recommender->id);

        $dated = SolutionRecommendation::create(['answer_id' => $answer, 'solution_id' => $this->solutionBy($author, 'public'), 'recommender_id' => $author->id,
            'created_at' => '2026-12-04 11:00:00'])->fresh();
        $this->assertInstanceOf(Carbon::class, $dated->created_at);
    }

    public function test_business_pack_constants_casts_scope_and_relations(): void
    {
        $this->assertSame(200000, BusinessPack::TOP_BUDGET_BAND_CENTS);
        $this->assertSame('in_review', BusinessPack::IN_REVIEW);
        $this->assertSame('published', BusinessPack::PUBLISHED);
        $this->assertSame('withdrawn', BusinessPack::WITHDRAWN);
        $this->assertSame(['phone' => 'A phone', 'laptop' => 'A laptop', 'skill' => 'A skill you already have'], BusinessPack::STARTS_WITH);
        $this->assertSame(['online' => 'Online', 'local' => 'In your town', 'both' => 'Online or in your town'], BusinessPack::PLACES);
        $this->assertSame([
            'steps' => 'Step by step', 'who_buys' => 'Who buys it', 'price_note' => 'What people charge', 'needs' => 'What you need',
            'first_customer' => 'Your first customer', 'templates' => 'Templates', 'legal_tax' => 'Legal and tax',
            'first_1000' => 'Your first R1 000', 'sources' => 'Sources and further reading',
        ], BusinessPack::SECTIONS);
        $this->assertSame('slug', (new BusinessPack)->getRouteKeyName());

        $published = BusinessPack::create($this->packAttributes(['status' => BusinessPack::PUBLISHED, 'budget_cents' => '1500', 'hours_per_week' => '4',
            'reviewed_at' => '2026-12-01 10:00:00', 'published_at' => '2026-12-02 10:00:00']))->fresh();
        $draft = BusinessPack::create($this->packAttributes())->fresh();

        $this->assertSame(BusinessPack::IN_REVIEW, $draft->status);
        $this->assertSame(0, $draft->budget_cents);
        $this->assertSame(3, $draft->hours_per_week);
        $this->assertSame(1, $draft->version);
        $this->assertNull($draft->published_at);
        $this->assertSame(1500, $published->budget_cents);
        $this->assertSame(4, $published->hours_per_week);
        $this->assertSame(['talk'], $published->skills);
        $this->assertSame(['people'], $published->enjoys);
        $this->assertSame(['tasks'], $published->tools);
        $this->assertInstanceOf(Carbon::class, $published->reviewed_at);
        $this->assertInstanceOf(Carbon::class, $published->published_at);

        $ids = BusinessPack::query()->published()->pluck('id')->all();
        $this->assertContains($published->id, $ids);
        $this->assertNotContains($draft->id, $ids);
        $this->assertSame([BusinessPack::PUBLISHED], BusinessPack::query()->published()->distinct()->pluck('status')->all());

        $user = $this->person();
        $rating = BusinessPackRating::create(['business_pack_id' => $published->id, 'user_id' => $user->id, 'score' => 4]);
        $suggestion = BusinessPackSuggestion::create(['business_pack_id' => $published->id, 'suggestion' => 'Add a step']);

        $this->assertInstanceOf(HasMany::class, $published->ratings());
        $this->assertSame('business_pack_id', $published->ratings()->getForeignKeyName());
        $this->assertSame([$rating->id], $published->ratings->pluck('id')->all());
        $this->assertInstanceOf(HasMany::class, $published->suggestions());
        $this->assertSame('business_pack_id', $published->suggestions()->getForeignKeyName());
        $this->assertSame([$suggestion->id], $published->suggestions->pluck('id')->all());
        $this->assertCount(0, $draft->ratings);
    }

    public function test_business_pack_lines_and_first_steps(): void
    {
        $pack = new BusinessPack([
            'first_1000' => "  Ask a neighbour \n\nPost a flyer\r\n0\nCall back\nFourth step",
            'needs' => '',
        ]);

        // Trimmed, blanks dropped, and a line that is exactly "0" dropped too (array_filter without a callback).
        $this->assertSame(['Ask a neighbour', 'Post a flyer', 'Call back', 'Fourth step'], $pack->lines('first_1000'));
        $this->assertSame([], $pack->lines('needs'));
        $this->assertSame([], $pack->lines('no_such_section'));
        $this->assertSame(['Ask a neighbour', 'Post a flyer', 'Call back'], $pack->firstSteps());
        $this->assertSame([], (new BusinessPack)->firstSteps());
    }

    public function test_business_pack_money_words(): void
    {
        $cases = [
            0 => ['Nothing to start, beyond what you already have', 'R0 extra', false],
            15050 => ['About R150.50 to start', 'About R150.50', false],
            200000 => ['About R2 000 to start', 'About R2 000', false],
            200001 => ['More than R2 000 to start: read what you need before you begin', 'More than R2 000', true],
            950000 => ['More than R2 000 to start: read what you need before you begin', 'More than R2 000', true],
        ];

        foreach ($cases as $cents => [$cost, $label, $above]) {
            $pack = new BusinessPack(['budget_cents' => $cents]);
            $this->assertSame($cost, $pack->costToStart(), (string) $cents);
            $this->assertSame($label, $pack->budgetLabel(), (string) $cents);
            $this->assertSame($above, $pack->needsMoreThanTheTopBand(), (string) $cents);
        }
    }

    public function test_business_pack_tool_names(): void
    {
        $this->assertSame(['Dot.Tasks', 'Dot.docs', 'Dot.Widgets'], (new BusinessPack(['tools' => ['tasks', 'docs', 'widgets']]))->toolNames());
        $this->assertSame([], (new BusinessPack(['tools' => []]))->toolNames());
        $this->assertSame([], (new BusinessPack)->toolNames());
    }

    public function test_partner_commission(): void
    {
        $this->assertSame('held', PartnerCommission::HELD);
        $this->assertSame('paying', PartnerCommission::PAYING);
        $this->assertSame('paid', PartnerCommission::PAID);
        $this->assertSame('reversed', PartnerCommission::REVERSED);

        Carbon::setTestNow(self::NOW);
        $partner = $this->person();
        $team = $this->company();
        $base = ['partner_user_id' => $partner->id, 'payment_minor' => '10000', 'commission_minor' => '1500'];

        $made = PartnerCommission::create($base + ['event_id' => 'e1', 'team_id' => $team->id, 'hold_until' => '2026-12-11 10:00:00']);
        $this->assertTrue(Str::isUuid($made->uuid));
        // The database default for status is not on the model: in memory it is empty (so not payable) until read back.
        $this->assertNull($made->status);
        $this->assertFalse($made->isPayable());
        $made = $made->fresh();
        $this->assertSame(PartnerCommission::HELD, $made->status);
        $this->assertTrue($made->isPayable());
        $this->assertSame(10000, $made->payment_minor);
        $this->assertSame(1500, $made->commission_minor);
        $this->assertInstanceOf(Carbon::class, $made->hold_until);
        $this->assertNull($made->paid_at);

        $kept = PartnerCommission::create($base + ['event_id' => 'e2', 'uuid' => 'fixed-uuid', 'hold_until' => self::NOW, 'status' => 'held']);
        $this->assertSame('fixed-uuid', $kept->uuid);
        $this->assertFalse($kept->fresh()->isPayable(), 'hold ending exactly now is not past');

        $future = new PartnerCommission(['status' => 'held', 'hold_until' => '2026-12-13 10:00:00']);
        $this->assertFalse($future->isPayable());
        $paying = new PartnerCommission(['status' => 'paying', 'hold_until' => '2026-12-01 10:00:00']);
        $this->assertFalse($paying->isPayable());

        $this->assertBelongsTo($made->team(), Team::class, 'team_id');
        $this->assertSame($team->id, $made->team->id);
        $this->assertNull($kept->fresh()->team);
    }

    public function test_referral_code(): void
    {
        $team = $this->company();
        $code = ReferralCode::create(['team_id' => $team->id, 'code' => 'PIN123']);

        $this->assertSame([], $code->getGuarded());
        $this->assertNull($code->active);
        $code = $code->fresh();
        $this->assertTrue($code->active);
        $code->update(['active' => 0]);
        $this->assertFalse($code->fresh()->active);

        $this->assertBelongsTo($code->team(), Team::class, 'team_id');
        $this->assertSame($team->id, $code->team->id);

        $referred = $this->person();
        $referral = Referral::create(['referral_code_id' => $code->id, 'referrer_team_id' => $team->id, 'referred_user_id' => $referred->id,
            'state' => 'registered', 'registered_at' => now()]);
        $this->assertInstanceOf(HasMany::class, $code->referrals());
        $this->assertSame('referral_code_id', $code->referrals()->getForeignKeyName());
        $this->assertSame([$referral->id], $code->referrals->pluck('id')->all());
    }

    public function test_user_topic_badge(): void
    {
        $this->assertNull(UserTopicBadge::CREATED_AT);
        $this->assertSame(['user_id', 'topic_id', 'level', 'work_count', 'rules_version'], (new UserTopicBadge)->getFillable());

        $user = $this->person();
        $topic = $this->topicNamed('pin-topic');
        $badge = UserTopicBadge::create(['user_id' => $user->id, 'topic_id' => $topic, 'level' => 'gold', 'work_count' => '12', 'rules_version' => '2'])->fresh();

        $this->assertSame(12, $badge->work_count);
        $this->assertSame(2, $badge->rules_version);
        $this->assertNull($badge->created_at);
        $this->assertNotNull($badge->updated_at);

        $this->assertBelongsTo($badge->user(), User::class, 'user_id');
        $this->assertSame($user->id, $badge->user->id);
        $this->assertBelongsTo($badge->topic(), Topic::class, 'topic_id');
        $this->assertSame($topic, $badge->topic->id);
    }

    public function test_enquiry_block(): void
    {
        $this->assertNull(EnquiryBlock::UPDATED_AT);
        $this->assertSame(['id'], (new EnquiryBlock)->getGuarded());
        $this->assertSame(['team_id' => 1], (new EnquiryBlock(['id' => 99, 'team_id' => 1]))->getAttributes());

        Carbon::setTestNow(self::NOW);
        $team = $this->company();
        $user = $this->person();
        $block = EnquiryBlock::create(['team_id' => $team->id, 'user_id' => $user->id, 'blocked_by' => $team->user_id])->fresh();

        $this->assertInstanceOf(Carbon::class, $block->created_at);
        $this->assertSame(self::NOW, $block->created_at->format('Y-m-d H:i:s'));
        $this->assertNull($block->updated_at);

        $this->assertBelongsTo($block->user(), User::class, 'user_id');
        $this->assertSame($user->id, $block->user->id);
    }

    public function test_team_licence(): void
    {
        $fresh = new TeamLicence;
        $this->assertSame(0, $fresh->purchased_seats);
        $this->assertSame('free', $fresh->payment_status);
        $this->assertNull($fresh->included_seats);
        $this->assertSame(['team_id', 'included_seats', 'purchased_seats', 'payment_status', 'payment_ref', 'grace_until', 'grandfathered_until', 'grandfather_snapshot'],
            $fresh->getFillable());

        Carbon::setTestNow(self::NOW);
        $team = $this->company();
        $licence = TeamLicence::query()->firstOrNew(['team_id' => $team->id]);
        $licence->fill(['included_seats' => '3', 'purchased_seats' => '2', 'grace_until' => '2026-12-20 00:00:00',
            'grandfather_snapshot' => ['members' => 4]])->save();
        $licence = $licence->fresh();

        $this->assertSame(3, $licence->included_seats);
        $this->assertSame(2, $licence->purchased_seats);
        $this->assertInstanceOf(Carbon::class, $licence->grace_until);
        $this->assertSame(['members' => 4], $licence->grandfather_snapshot);

        $this->assertFalse((new TeamLicence)->isGrandfathered());
        $this->assertTrue((new TeamLicence(['grandfathered_until' => '2026-12-12 10:00:01']))->isGrandfathered());
        $this->assertFalse((new TeamLicence(['grandfathered_until' => self::NOW]))->isGrandfathered());
        $this->assertFalse((new TeamLicence(['grandfathered_until' => '2026-12-01 00:00:00']))->isGrandfathered());

        $this->assertBelongsTo($licence->team(), Team::class, 'team_id');
        $this->assertSame($team->id, $licence->team->id);
    }

    public function test_seminar_ticket_sale(): void
    {
        $this->assertSame('paid', SeminarTicketSale::PAID);
        $this->assertSame('partially_refunded', SeminarTicketSale::PARTIALLY_REFUNDED);
        $this->assertSame('refunded', SeminarTicketSale::REFUNDED);
        $this->assertSame('chargeback', SeminarTicketSale::CHARGEBACK);
        $this->assertSame(['paid', 'partially_refunded'], SeminarTicketSale::HOLDING);
        $this->assertSame(['registration_id', 'seminar_id', 'user_id', 'ticket_ref', 'amount_cents', 'currency', 'state', 'refunded_cents',
            'paid_at', 'refund_requested_at', 'refunded_at'], (new SeminarTicketSale)->getFillable());

        $buyer = $this->person();
        $seminarId = $this->seminarBy($this->person());
        $registrationId = DB::table('seminar_registrations')->insertGetId(['seminar_id' => $seminarId, 'user_id' => $buyer->id,
            'created_at' => now(), 'updated_at' => now()]);

        $sale = SeminarTicketSale::create(['registration_id' => $registrationId, 'seminar_id' => $seminarId, 'user_id' => $buyer->id,
            'ticket_ref' => 'T-1', 'amount_cents' => '5000', 'currency' => 'ZAR', 'refunded_cents' => '2000', 'paid_at' => '2026-12-01 10:00:00'])->fresh();

        $this->assertSame(SeminarTicketSale::PAID, $sale->state);
        $this->assertSame(5000, $sale->amount_cents);
        $this->assertSame(2000, $sale->refunded_cents);
        $this->assertInstanceOf(Carbon::class, $sale->paid_at);
        $this->assertNull($sale->refund_requested_at);
        $this->assertNull($sale->refunded_at);
        $this->assertSame(3000, $sale->refundableCents());
        $this->assertSame(0, (new SeminarTicketSale(['amount_cents' => 1000, 'refunded_cents' => 1500]))->refundableCents());
        $this->assertSame(0, (new SeminarTicketSale)->refundableCents());

        $this->assertSame('R-'.str_pad((string) $sale->id, 6, '0', STR_PAD_LEFT), $sale->receiptNumber());
        $this->assertSame('R-000042', (new SeminarTicketSale)->forceFill(['id' => 42])->receiptNumber());
        $this->assertSame('R-1234567', (new SeminarTicketSale)->forceFill(['id' => 1234567])->receiptNumber());
        $this->assertSame('R-000000', (new SeminarTicketSale)->receiptNumber());

        $this->assertBelongsTo($sale->seminar(), Seminar::class, 'seminar_id');
        $this->assertSame($seminarId, $sale->seminar->id);
        $this->assertBelongsTo($sale->registration(), SeminarRegistration::class, 'registration_id');
        $this->assertSame($registrationId, $sale->registration->id);
    }

    public function test_user_achievement(): void
    {
        $this->assertSame(['user_id', 'key', 'earned_at', 'revoked_at', 'rule_version'], (new UserAchievement)->getFillable());

        $user = $this->person();
        $row = UserAchievement::create(['user_id' => $user->id, 'key' => 'first_answer', 'earned_at' => '2026-12-01 10:00:00', 'rule_version' => '3'])->fresh();

        $this->assertInstanceOf(Carbon::class, $row->earned_at);
        $this->assertNull($row->revoked_at);
        $this->assertSame(3, $row->rule_version);
        $this->assertTrue($row->isActive());

        $row->update(['revoked_at' => '2026-12-02 10:00:00']);
        $row = $row->fresh();
        $this->assertInstanceOf(Carbon::class, $row->revoked_at);
        $this->assertFalse($row->isActive());

        $this->assertBelongsTo($row->user(), User::class, 'user_id');
        $this->assertSame($user->id, $row->user->id);
    }

    public function test_solution_confirmation(): void
    {
        $this->assertSame(['solution_id', 'user_id', 'business_industry', 'applied_part', 'results', 'timeframe', 'recommend'],
            (new SolutionConfirmation)->getFillable());

        $author = $this->person();
        $confirmer = $this->person();
        $public = $this->solutionBy($author, 'public');
        $company = $this->solutionBy($author, 'company');

        $plain = SolutionConfirmation::create(['solution_id' => $public, 'user_id' => $confirmer->id])->fresh();
        $this->assertNull($plain->recommend);
        $yes = SolutionConfirmation::create(['solution_id' => $public, 'user_id' => $author->id, 'recommend' => 1])->fresh();
        $this->assertTrue($yes->recommend);
        $no = SolutionConfirmation::create(['solution_id' => $company, 'user_id' => $confirmer->id, 'recommend' => '0'])->fresh();
        $this->assertFalse($no->recommend);

        $this->assertBelongsTo($plain->solution(), Solutions::class, 'solution_id');
        $this->assertSame($public, $plain->solution->id);
        // Scoped, unlike SolutionRecommendation::solution(): a company solution is not found with nobody signed in.
        $this->assertNull($no->solution);

        $this->assertBelongsTo($plain->user(), User::class, 'user_id');
        $this->assertSame($confirmer->id, $plain->user->id);
    }
}
