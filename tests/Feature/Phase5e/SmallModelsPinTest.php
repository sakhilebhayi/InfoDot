<?php

namespace Tests\Feature\Phase5e;

use App\Models\AccountSuspensionEvent;
use App\Models\BusinessFeature;
use App\Models\ContentChange;
use App\Models\EarnerProfile;
use App\Models\SupportAttachment;
use App\Models\SupportEnquiry;
use App\Models\SupportMessage;
use App\Models\Team;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use LogicException;
use Tests\TestCase;

/**
 * Refactoring Phase 5e: pins the small models EarnerProfile, SupportMessage, BusinessFeature, AccountSuspensionEvent and ContentChange as they
 * behave today: table, mass assignment, casts on a saved and re-read row, relations, constants, scopes, helpers and the append-only boot hooks.
 */
class SmallModelsPinTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function makeEnquiry(): SupportEnquiry
    {
        return SupportEnquiry::create([
            'reference' => 'SUP-261212-PIN5E', 'submission_token' => 'token-pin-5e', 'name' => 'Thandi Mokoena', 'email' => 'thandi@example.org',
            'department' => 'technical', 'routed_to' => 'technical', 'message' => 'Blank page',
        ]);
    }

    private function makeCompany(): Team
    {
        $owner = User::factory()->create();

        return Team::factory()->create(['user_id' => $owner->id, 'personal_team' => false]);
    }

    private function makeFeature(Team $team, array $values): BusinessFeature
    {
        $feature = new BusinessFeature;
        $feature->forceFill($values + ['team_id' => $team->id, 'status' => BusinessFeature::ACTIVE])->save();

        return $feature;
    }

    public function test_earner_profile_table_guarded_and_casts(): void
    {
        $model = new EarnerProfile;
        $this->assertSame('earner_profiles', $model->getTable());
        $this->assertSame([], $model->getGuarded());

        $user = User::factory()->create();
        $profile = EarnerProfile::create([
            'user_id' => $user->id, 'adult_confirmed_at' => '2026-12-01 08:00:00', 'terms_version' => 'v1', 'terms_accepted_at' => '2026-12-01 08:05:00',
            'payout_recipient_id' => 77, 'payout_last4' => '1234', 'payout_bank_code' => '250655', 'payout_saved_at' => '2026-12-02 09:00:00',
        ])->fresh();

        $this->assertInstanceOf(CarbonInterface::class, $profile->adult_confirmed_at);
        $this->assertSame('2026-12-01 08:00:00', $profile->adult_confirmed_at->format('Y-m-d H:i:s'));
        $this->assertInstanceOf(CarbonInterface::class, $profile->terms_accepted_at);
        $this->assertInstanceOf(CarbonInterface::class, $profile->payout_saved_at);
        $this->assertSame('1234', $profile->payout_last4);
        $this->assertSame('250655', $profile->payout_bank_code);
        $this->assertSame('v1', $profile->terms_version);
    }

    public function test_earner_profile_user_relation_and_helpers(): void
    {
        $user = User::factory()->create();
        $profile = EarnerProfile::create(['user_id' => $user->id, 'adult_confirmed_at' => now(), 'terms_version' => 'v1', 'terms_accepted_at' => now()])->fresh();

        $this->assertInstanceOf(BelongsTo::class, $profile->user());
        $this->assertSame('user_id', $profile->user()->getForeignKeyName());
        $this->assertTrue($profile->user->is($user));

        $this->assertFalse($profile->canBePaid());
        $profile->payout_recipient_id = 0;
        $this->assertTrue($profile->canBePaid());

        $this->assertSame('v1', config('gigs.terms_version'));
        $this->assertTrue($profile->acceptedCurrentTerms());
        config(['gigs.terms_version' => 'v2']);
        $this->assertFalse($profile->acceptedCurrentTerms());
        $this->assertFalse((new EarnerProfile)->acceptedCurrentTerms());
        config(['gigs.terms_version' => null]);
        $this->assertTrue((new EarnerProfile)->acceptedCurrentTerms());
    }

    public function test_support_message_table_guarded_and_casts(): void
    {
        $model = new SupportMessage;
        $this->assertSame('support_messages', $model->getTable());
        $this->assertSame([], $model->getGuarded());

        $enquiry = $this->makeEnquiry();
        $message = SupportMessage::create(['support_enquiry_id' => $enquiry->id, 'author_kind' => 'person', 'body' => 'Hello'])->fresh();
        $this->assertFalse($message->internal);
        $this->assertNull($message->emailed_at);

        $message->forceFill(['internal' => 1, 'emailed_at' => '2026-12-12 10:00:00'])->save();
        $message = $message->fresh();
        $this->assertTrue($message->internal);
        $this->assertInstanceOf(CarbonInterface::class, $message->emailed_at);
        $this->assertSame('2026-12-12 10:00:00', $message->emailed_at->format('Y-m-d H:i:s'));
    }

    public function test_support_message_relations(): void
    {
        $staff = User::factory()->create();
        $enquiry = $this->makeEnquiry();
        $message = SupportMessage::create(['support_enquiry_id' => $enquiry->id, 'author_kind' => 'staff', 'author_user_id' => $staff->id, 'internal' => true, 'body' => 'Note'])->fresh();
        $attachment = SupportAttachment::create([
            'support_enquiry_id' => $enquiry->id, 'support_message_id' => $message->id, 'original_name' => 'shot.png', 'stored_name' => 'pin5e.png',
            'mime' => 'image/png', 'size' => 10, 'sha256' => str_repeat('b', 64),
        ]);

        $this->assertInstanceOf(BelongsTo::class, $message->enquiry());
        $this->assertSame('support_enquiry_id', $message->enquiry()->getForeignKeyName());
        $this->assertInstanceOf(SupportEnquiry::class, $message->enquiry()->getRelated());
        $this->assertTrue($message->enquiry->is($enquiry));

        $this->assertInstanceOf(BelongsTo::class, $message->author());
        $this->assertSame('author_user_id', $message->author()->getForeignKeyName());
        $this->assertTrue($message->author->is($staff));

        $this->assertInstanceOf(HasMany::class, $message->attachments());
        $this->assertSame('support_message_id', $message->attachments()->getForeignKeyName());
        $this->assertSame([$attachment->id], $message->attachments->pluck('id')->all());
    }

    public function test_business_feature_constants_fillable_and_casts(): void
    {
        $this->assertSame('requested', BusinessFeature::REQUESTED);
        $this->assertSame('active', BusinessFeature::ACTIVE);
        $this->assertSame('declined', BusinessFeature::DECLINED);
        $this->assertSame('ended', BusinessFeature::ENDED);
        $this->assertSame(30, BusinessFeature::MAX_DAYS);

        $model = new BusinessFeature(['reason' => 'Good work', 'status' => 'active', 'team_id' => 9, 'basis' => 'paid']);
        $this->assertSame('business_features', $model->getTable());
        $this->assertSame(['reason'], $model->getFillable());
        $this->assertSame(['reason' => 'Good work'], $model->getAttributes());

        $feature = $this->makeFeature($this->makeCompany(), ['starts_at' => '2026-12-01 00:00:00', 'ends_at' => '2026-12-31 00:00:00'])->fresh();
        $this->assertSame('editorial', $feature->basis);
        $this->assertInstanceOf(CarbonInterface::class, $feature->starts_at);
        $this->assertInstanceOf(CarbonInterface::class, $feature->ends_at);
        $this->assertSame('2026-12-31 00:00:00', $feature->ends_at->format('Y-m-d H:i:s'));
    }

    public function test_business_feature_showing_scope(): void
    {
        $team = $this->makeCompany();
        $showing = $this->makeFeature($team, ['starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);
        $this->makeFeature($team, ['starts_at' => now()->addHour(), 'ends_at' => now()->addDays(2)]);
        $this->makeFeature($team, ['starts_at' => now()->subDays(3), 'ends_at' => now()->subSecond()]);
        $this->makeFeature($team, ['status' => BusinessFeature::REQUESTED, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);
        $this->makeFeature($team, ['status' => BusinessFeature::ENDED, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);
        $this->makeFeature($team, ['starts_at' => null, 'ends_at' => null]);

        $this->assertSame([$showing->id], BusinessFeature::query()->showing()->pluck('id')->all());
    }

    public function test_business_feature_relations(): void
    {
        $team = $this->makeCompany();
        $reviewer = User::factory()->create();
        $feature = $this->makeFeature($team, ['decided_by' => $reviewer->id])->fresh();

        $this->assertInstanceOf(BelongsTo::class, $feature->team());
        $this->assertSame('team_id', $feature->team()->getForeignKeyName());
        $this->assertTrue($feature->team->is($team));

        $this->assertInstanceOf(BelongsTo::class, $feature->decider());
        $this->assertSame('decided_by', $feature->decider()->getForeignKeyName());
        $this->assertInstanceOf(User::class, $feature->decider()->getRelated());
        $this->assertTrue($feature->decider->is($reviewer));
    }

    public function test_account_suspension_event_constants_guarded_and_casts(): void
    {
        $this->assertSame('suspended', AccountSuspensionEvent::SUSPENDED);
        $this->assertSame('restored', AccountSuspensionEvent::RESTORED);
        $this->assertNull(AccountSuspensionEvent::UPDATED_AT);

        $model = new AccountSuspensionEvent;
        $this->assertSame('account_suspension_events', $model->getTable());
        $this->assertSame([], $model->getGuarded());
        $this->assertSame('datetime', $model->getCasts()['created_at']);

        $user = User::factory()->create();
        $event = AccountSuspensionEvent::create(['user_id' => $user->id, 'action' => AccountSuspensionEvent::SUSPENDED, 'reason' => 'Spam'])->fresh();
        $this->assertInstanceOf(CarbonInterface::class, $event->created_at);
        $this->assertArrayNotHasKey('updated_at', $event->getAttributes());
        $this->assertNull($event->actor_id);
    }

    public function test_account_suspension_event_relations(): void
    {
        $user = User::factory()->create();
        $actor = User::factory()->create();
        $event = AccountSuspensionEvent::create(['user_id' => $user->id, 'action' => AccountSuspensionEvent::RESTORED, 'actor_id' => $actor->id])->fresh();

        $this->assertInstanceOf(BelongsTo::class, $event->user());
        $this->assertSame('user_id', $event->user()->getForeignKeyName());
        $this->assertTrue($event->user->is($user));
        $this->assertInstanceOf(BelongsTo::class, $event->actor());
        $this->assertSame('actor_id', $event->actor()->getForeignKeyName());
        $this->assertTrue($event->actor->is($actor));
    }

    public function test_account_suspension_event_refuses_update(): void
    {
        $event = AccountSuspensionEvent::create(['user_id' => User::factory()->create()->id, 'action' => AccountSuspensionEvent::SUSPENDED]);

        $this->assertTrue($event->save());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The suspension trail is append-only.');
        $event->update(['reason' => 'Changed']);
    }

    public function test_account_suspension_event_refuses_delete(): void
    {
        $event = AccountSuspensionEvent::create(['user_id' => User::factory()->create()->id, 'action' => AccountSuspensionEvent::SUSPENDED]);

        try {
            $event->delete();
            $this->fail('Deleting a suspension line should be refused.');
        } catch (LogicException $e) {
            $this->assertSame('The suspension trail is append-only.', $e->getMessage());
        }

        $this->assertSame(1, AccountSuspensionEvent::query()->count());
    }

    public function test_content_change_constants_guarded_and_casts(): void
    {
        $this->assertNull(ContentChange::UPDATED_AT);
        $this->assertSame('edited', ContentChange::EDITED);
        $this->assertSame('withdrawn', ContentChange::WITHDRAWN);
        $this->assertSame('reinstated', ContentChange::REINSTATED);

        $model = new ContentChange;
        $this->assertSame('content_changes', $model->getTable());
        $this->assertSame([], $model->getGuarded());

        $user = User::factory()->create();
        $change = ContentChange::create([
            'subject_type' => 'App\\Models\\Question', 'subject_id' => 5, 'user_id' => $user->id, 'action' => ContentChange::EDITED,
            'before' => ['title' => 'Old title', 'body' => 'Old body'],
        ])->fresh();

        $this->assertSame(['title' => 'Old title', 'body' => 'Old body'], $change->before);
        $this->assertInstanceOf(CarbonInterface::class, $change->created_at);
        $this->assertArrayNotHasKey('updated_at', $change->getAttributes());

        $bare = ContentChange::create(['subject_type' => 'App\\Models\\Answer', 'subject_id' => 6, 'action' => ContentChange::WITHDRAWN])->fresh();
        $this->assertNull($bare->before);
        $this->assertNull($bare->user_id);
    }

    public function test_content_change_user_relation_and_append_only(): void
    {
        $user = User::factory()->create();
        $change = ContentChange::create(['subject_type' => 'App\\Models\\Solution', 'subject_id' => 1, 'user_id' => $user->id, 'action' => ContentChange::REINSTATED])->fresh();

        $this->assertInstanceOf(BelongsTo::class, $change->user());
        $this->assertSame('user_id', $change->user()->getForeignKeyName());
        $this->assertTrue($change->user->is($user));

        foreach ([fn () => $change->update(['action' => ContentChange::EDITED]), fn () => $change->delete()] as $attempt) {
            try {
                $attempt();
                $this->fail('Changing the trail should be refused.');
            } catch (LogicException $e) {
                $this->assertSame('The change trail is append-only.', $e->getMessage());
            }
        }

        $this->assertSame(ContentChange::REINSTATED, ContentChange::query()->firstOrFail()->action);
    }
}
