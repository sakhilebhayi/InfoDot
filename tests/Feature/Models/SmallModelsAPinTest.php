<?php

namespace Tests\Feature\Models;

use App\Models\AcquisitionTouch;
use App\Models\Associates;
use App\Models\Attachment;
use App\Models\BookingProvider;
use App\Models\BusinessCollection;
use App\Models\BusinessCollectionItem;
use App\Models\BusinessInvestigation;
use App\Models\BusinessProject;
use App\Models\BusinessReport;
use App\Models\CompanyProfileImport;
use App\Models\DotPlatform;
use App\Models\File;
use App\Models\Folder;
use App\Models\Gig;
use App\Models\GigEvent;
use App\Models\JourneyAnswer;
use App\Models\JourneySetting;
use App\Models\LicenceAssignment;
use App\Models\LicenceBatch;
use App\Models\Obj;
use App\Models\PartnerBusiness;
use App\Models\PlatformBranding;
use App\Models\ProcessTemplate;
use App\Models\Referral;
use App\Models\ReferralCode;
use App\Models\SupportAttachment;
use App\Models\SupportEnquiry;
use App\Models\Team;
use App\Models\Traits\RelatesToTeams;
use App\Models\User;
use App\Models\WorkingHour;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Refactoring Phase 4h: pins the small models PlatformBranding, JourneySetting, BusinessCollectionItem, WorkingHour, LicenceAssignment,
 * BusinessCollection, Associates, JourneyAnswer, PartnerBusiness, BusinessProject, Referral, GigEvent, File, AcquisitionTouch, Obj (with the
 * RelatesToTeams trait), SupportAttachment, CompanyProfileImport and BusinessReport as they behave today: constants, mass assignment, casts,
 * relations, boot hooks, scopes and helpers. Where a definition looks wrong (Associates::user()), what it does today is pinned, not fixed.
 */
class SmallModelsAPinTest extends TestCase
{
    use RefreshDatabase;

    private function makeOwner(): User
    {
        return User::factory()->withPersonalTeam()->create();
    }

    private function teamOf(User $user): Team
    {
        return $user->ownedTeams()->firstOrFail();
    }

    private function makeProcessTemplate(): ProcessTemplate
    {
        $id = DB::table('process_templates')->insertGetId([
            'slug' => 'pin-process-'.Str::random(6), 'title' => 'Pin process', 'function' => 'finance', 'maturity' => 'essential',
            'summary' => 'A summary', 'steps' => '[]', 'sources' => 'none', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ProcessTemplate::query()->findOrFail($id);
    }

    public function test_platform_branding_constants_table_and_mass_assignment(): void
    {
        $this->assertSame(['light', 'dark'], PlatformBranding::MODES);
        $this->assertSame('/\A#[0-9a-fA-F]{6}\z/', PlatformBranding::HEX);
        $this->assertSame(1, preg_match(PlatformBranding::HEX, '#a1B2c3'));
        $this->assertSame(0, preg_match(PlatformBranding::HEX, '#fff'));
        $this->assertSame(0, preg_match(PlatformBranding::HEX, "#a1b2c3\n"));
        $this->assertSame(0, preg_match(PlatformBranding::HEX, 'red'));

        $model = new PlatformBranding;
        $this->assertSame('platform_branding', $model->getTable());
        $this->assertSame([], $model->getGuarded());

        $filled = new PlatformBranding(['id' => 5, 'dot_platform_id' => 2, 'display_name' => 'X', 'updated_by' => 3]);
        $this->assertSame(['id' => 5, 'dot_platform_id' => 2, 'display_name' => 'X', 'updated_by' => 3], $filled->getAttributes());
    }

    public function test_platform_branding_casts_defaults_and_relations(): void
    {
        $editor = User::factory()->create();
        $platform = DotPlatform::create(['name' => 'Dot.Pin', 'slug' => 'pin', 'domain' => 'https://pin.test', 'oauth_client_id' => 'client-pin', 'redirect_uris' => [], 'scopes' => ['openid'], 'status' => 'active']);

        $branding = PlatformBranding::create(['dot_platform_id' => $platform->id, 'approved_redirect_domains' => ['pin.test', 'www.pin.test'], 'updated_by' => $editor->id])->fresh();

        $this->assertTrue($branding->active);
        $this->assertSame(1, $branding->version);
        $this->assertSame('light', $branding->mode);
        $this->assertSame(['pin.test', 'www.pin.test'], $branding->approved_redirect_domains);

        $branding->forceFill(['active' => 0, 'version' => '4'])->save();
        $branding = $branding->fresh();
        $this->assertFalse($branding->active);
        $this->assertSame(4, $branding->version);

        $this->assertInstanceOf(BelongsTo::class, $branding->platform());
        $this->assertSame('dot_platform_id', $branding->platform()->getForeignKeyName());
        $this->assertTrue($branding->platform->is($platform));
        $this->assertInstanceOf(BelongsTo::class, $branding->editor());
        $this->assertSame('updated_by', $branding->editor()->getForeignKeyName());
        $this->assertTrue($branding->editor->is($editor));
    }

    public function test_journey_setting_constants_guarded_cast_and_team(): void
    {
        $this->assertSame('none', JourneySetting::NONE);
        $this->assertSame('planning', JourneySetting::PLANNING);
        $this->assertSame('yes', JourneySetting::YES);
        $this->assertSame([
            'none' => 'No, it is just me (or the founders)',
            'planning' => 'Not yet, but we plan to hire within a year',
            'yes' => 'Yes, we employ people',
        ], JourneySetting::EMPLOYS);

        $this->assertSame(['id'], (new JourneySetting)->getGuarded());
        $this->assertSame(['team_id' => 7, 'employs' => 'yes'], (new JourneySetting(['id' => 99, 'team_id' => 7, 'employs' => 'yes']))->getAttributes());

        $team = $this->teamOf($this->makeOwner());
        $setting = JourneySetting::create(['team_id' => $team->id, 'employs' => JourneySetting::PLANNING, 'chosen_level' => '3'])->fresh();

        $this->assertSame(3, $setting->chosen_level);
        $this->assertSame('planning', $setting->employs);
        $this->assertNull($setting->updated_by);
        $this->assertInstanceOf(BelongsTo::class, $setting->team());
        $this->assertTrue($setting->team->is($team));
    }

    public function test_journey_answer_constants_guarded_and_relations(): void
    {
        $this->assertSame('in_place', JourneyAnswer::IN_PLACE);
        $this->assertSame('informal', JourneyAnswer::INFORMAL);
        $this->assertSame('not_yet', JourneyAnswer::NOT_YET);
        $this->assertSame('not_for_us', JourneyAnswer::NOT_FOR_US);
        $this->assertSame([
            'in_place' => 'In place',
            'informal' => 'We do it informally',
            'not_yet' => 'Not yet',
            'not_for_us' => 'Not for us',
        ], JourneyAnswer::ANSWERS);
        $this->assertSame(['id'], (new JourneyAnswer)->getGuarded());

        $owner = $this->makeOwner();
        $template = $this->makeProcessTemplate();
        $answer = JourneyAnswer::create(['team_id' => $this->teamOf($owner)->id, 'process_template_id' => $template->id, 'answer' => JourneyAnswer::NOT_YET, 'answered_by' => $owner->id])->fresh();

        $this->assertInstanceOf(BelongsTo::class, $answer->template());
        $this->assertSame('process_template_id', $answer->template()->getForeignKeyName());
        $this->assertTrue($answer->template->is($template));
        $this->assertInstanceOf(BelongsTo::class, $answer->answerer());
        $this->assertSame('answered_by', $answer->answerer()->getForeignKeyName());
        $this->assertTrue($answer->answerer->is($owner));
        $this->assertNull($answer->reason);

        // No team() relation is defined on the model today.
        $this->assertFalse(method_exists(JourneyAnswer::class, 'team'));
    }

    public function test_business_collection_suggested_fillable_user_and_items_newest_first(): void
    {
        $this->assertSame(['Suppliers', 'Potential partners', 'Service providers', 'Contractors', 'To contact later'], BusinessCollection::SUGGESTED);
        $this->assertSame(['name'], (new BusinessCollection)->getFillable());
        $this->assertSame(['name' => 'Suppliers'], (new BusinessCollection(['name' => 'Suppliers', 'user_id' => 4]))->getAttributes());

        $owner = $this->makeOwner();
        $collection = new BusinessCollection(['name' => 'Suppliers']);
        $collection->user_id = $owner->id;
        $collection->save();

        $teamA = $this->teamOf($owner);
        $teamB = Team::factory()->create();
        $first = $collection->items()->create(['team_id' => $teamA->id, 'note' => 'first']);
        $second = $collection->items()->create(['team_id' => $teamB->id]);

        $this->assertInstanceOf(BelongsTo::class, $collection->user());
        $this->assertTrue($collection->fresh()->user->is($owner));
        $this->assertInstanceOf(HasMany::class, $collection->items());
        $this->assertSame('business_collection_id', $collection->items()->getForeignKeyName());
        $this->assertSame([$second->id, $first->id], $collection->fresh()->items->pluck('id')->all());
    }

    public function test_business_collection_item_fillable_and_relations(): void
    {
        $this->assertSame(['team_id', 'note'], (new BusinessCollectionItem)->getFillable());
        $this->assertSame(['team_id' => 3, 'note' => 'n'], (new BusinessCollectionItem(['team_id' => 3, 'note' => 'n', 'business_collection_id' => 9]))->getAttributes());

        $owner = $this->makeOwner();
        $collection = new BusinessCollection(['name' => 'Contractors']);
        $collection->user_id = $owner->id;
        $collection->save();
        $team = Team::factory()->create();

        $item = $collection->items()->create(['team_id' => $team->id, 'note' => 'call back'])->fresh();

        $this->assertSame('call back', $item->note);
        $this->assertInstanceOf(BelongsTo::class, $item->team());
        $this->assertTrue($item->team->is($team));
        $this->assertInstanceOf(BelongsTo::class, $item->collection());
        $this->assertSame('business_collection_id', $item->collection()->getForeignKeyName());
        $this->assertTrue($item->collection->is($collection));
    }

    public function test_working_hour_days_fillable_cast_and_relations(): void
    {
        $this->assertSame([1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'], WorkingHour::DAYS);
        $this->assertSame(['booking_provider_id', 'weekday', 'starts_at', 'ends_at'], (new WorkingHour)->getFillable());
        $this->assertArrayNotHasKey('team_id', (new WorkingHour(['team_id' => 1, 'weekday' => 2]))->getAttributes());

        $owner = $this->makeOwner();
        $team = $this->teamOf($owner);
        $providerId = DB::table('booking_providers')->insertGetId(['team_id' => $team->id, 'user_id' => $owner->id, 'public_name' => 'Thandi', 'created_at' => now(), 'updated_at' => now()]);

        $hour = new WorkingHour(['booking_provider_id' => $providerId, 'weekday' => '3', 'starts_at' => '09:00', 'ends_at' => '17:00']);
        $hour->team_id = $team->id;
        $hour->save();
        $hour = $hour->fresh();

        $this->assertSame(3, $hour->weekday);
        $this->assertSame('09:00', $hour->starts_at);
        $this->assertSame('17:00', $hour->ends_at);
        $this->assertInstanceOf(BelongsTo::class, $hour->team());
        $this->assertTrue($hour->team->is($team));
        $this->assertInstanceOf(BelongsTo::class, $hour->provider());
        $this->assertSame('booking_provider_id', $hour->provider()->getForeignKeyName());
        $this->assertInstanceOf(BookingProvider::class, $hour->provider);
        $this->assertSame($providerId, $hour->provider->id);
    }

    public function test_licence_assignment_constants_casts_default_state_and_relations(): void
    {
        $this->assertSame('active', LicenceAssignment::ACTIVE);
        $this->assertSame('reserved', LicenceAssignment::RESERVED);
        $this->assertSame('lapsed', LicenceAssignment::LAPSED);
        $this->assertSame('released', LicenceAssignment::RELEASED);
        $this->assertSame(['lapsed', 'released'], LicenceAssignment::WITHOUT);
        $this->assertSame(['id'], (new LicenceAssignment)->getGuarded());

        $owner = $this->makeOwner();
        $team = $this->teamOf($owner);
        $batch = LicenceBatch::create(['team_id' => $team->id, 'quantity' => 2, 'interval' => 'month', 'unit_price_minor' => 9900, 'total_minor' => 19800, 'currency' => 'ZAR']);

        $assignment = LicenceAssignment::create(['team_id' => $team->id, 'user_id' => $owner->id, 'batch_id' => $batch->id, 'assigned_at' => '2026-12-01 10:00:00'])->fresh();

        $this->assertSame('active', $assignment->state);
        $this->assertInstanceOf(CarbonInterface::class, $assignment->assigned_at);
        $this->assertSame('2026-12-01 10:00:00', $assignment->assigned_at->format('Y-m-d H:i:s'));
        $this->assertNull($assignment->released_at);

        $assignment->update(['state' => LicenceAssignment::RELEASED, 'released_at' => '2026-12-05 08:30:00']);
        $this->assertInstanceOf(CarbonInterface::class, $assignment->fresh()->released_at);

        $this->assertInstanceOf(BelongsTo::class, $assignment->team());
        $this->assertTrue($assignment->team->is($team));
        $this->assertInstanceOf(BelongsTo::class, $assignment->user());
        $this->assertTrue($assignment->user->is($owner));
        $this->assertInstanceOf(BelongsTo::class, $assignment->batch());
        $this->assertSame('batch_id', $assignment->batch()->getForeignKeyName());
        $this->assertTrue($assignment->batch->is($batch));
    }

    public function test_associates_fillable_and_soft_deletes(): void
    {
        $this->assertSame(['user_id', 'associate_id'], (new Associates)->getFillable());
        $this->assertContains(SoftDeletes::class, class_uses(Associates::class));

        $a = User::factory()->create();
        $b = User::factory()->create();
        $row = Associates::create(['user_id' => $a->id, 'associate_id' => $b->id]);

        $row->delete();
        $this->assertSame(0, Associates::query()->count());
        $this->assertSame(1, Associates::withTrashed()->count());
        $this->assertNotNull(Associates::withTrashed()->first()->deleted_at);
    }

    public function test_associates_user_relation_is_belongs_to_many_on_a_missing_pivot_and_throws(): void
    {
        // Likely bug: the associates table has user_id, yet user() is belongsToMany, which needs a pivot table that does not exist.
        $a = User::factory()->create();
        $b = User::factory()->create();
        $row = Associates::create(['user_id' => $a->id, 'associate_id' => $b->id]);

        $relation = $row->user();
        $this->assertInstanceOf(BelongsToMany::class, $relation);
        $this->assertSame('associates_user', $relation->getTable());
        $this->assertSame('associates_id', $relation->getForeignPivotKeyName());
        $this->assertSame('user_id', $relation->getRelatedPivotKeyName());

        $this->expectException(QueryException::class);
        $row->user()->get();
    }

    public function test_partner_business_guarded_casts_and_team(): void
    {
        $this->assertSame([], (new PartnerBusiness)->getGuarded());

        $partner = User::factory()->create();
        $team = $this->teamOf($this->makeOwner());
        $row = PartnerBusiness::create(['partner_user_id' => $partner->id, 'team_id' => $team->id, 'how' => 'link', 'first_paid_at' => '2026-12-01 09:00:00', 'ends_at' => '2027-12-01 09:00:00'])->fresh();

        $this->assertInstanceOf(CarbonInterface::class, $row->first_paid_at);
        $this->assertInstanceOf(CarbonInterface::class, $row->ends_at);
        $this->assertSame('2027-12-01', $row->ends_at->toDateString());
        $this->assertSame('link', $row->how);
        $this->assertInstanceOf(BelongsTo::class, $row->team());
        $this->assertTrue($row->team->is($team));

        // There is no relation to the partner user today; partner_user_id is read as a plain column.
        $this->assertFalse(method_exists(PartnerBusiness::class, 'partner'));
        $this->assertSame($partner->id, $row->partner_user_id);
    }

    public function test_business_project_fillable_casts_default_sort_and_team(): void
    {
        $this->assertSame(['title', 'summary', 'year', 'location'], (new BusinessProject)->getFillable());
        $this->assertSame(['title' => 'T'], (new BusinessProject(['title' => 'T', 'team_id' => 1, 'sort' => 4]))->getAttributes());

        $team = $this->teamOf($this->makeOwner());
        $project = new BusinessProject(['title' => 'Clinic fit-out', 'summary' => 'Shelving', 'year' => '2025', 'location' => 'Durban']);
        $project->team_id = $team->id;
        $project->save();
        $project = $project->fresh();

        $this->assertSame(2025, $project->year);
        $this->assertSame(0, $project->sort);
        $this->assertSame('Durban', $project->location);
        $this->assertInstanceOf(BelongsTo::class, $project->team());
        $this->assertTrue($project->team->is($team));
    }

    public function test_referral_constants_casts_and_relations(): void
    {
        $this->assertSame('registered', Referral::REGISTERED);
        $this->assertSame('verified', Referral::VERIFIED);
        $this->assertSame('activated', Referral::ACTIVATED);
        $this->assertSame('reversed', Referral::REVERSED);
        $this->assertSame('refused', Referral::REFUSED);
        $this->assertSame([], (new Referral)->getGuarded());

        $team = $this->teamOf($this->makeOwner());
        $codeId = DB::table('referral_codes')->insertGetId(['team_id' => $team->id, 'code' => 'PINCODE', 'created_at' => now(), 'updated_at' => now()]);
        $referred = User::factory()->create();

        $referral = Referral::create([
            'referral_code_id' => $codeId, 'referrer_team_id' => $team->id, 'referred_user_id' => $referred->id, 'state' => Referral::VERIFIED,
            'registered_at' => '2026-12-01 08:00:00', 'verified_at' => '2026-12-02 08:00:00', 'activated_at' => '2026-12-03 08:00:00', 'reversed_at' => '2026-12-04 08:00:00',
        ])->fresh();

        foreach (['registered_at', 'verified_at', 'activated_at', 'reversed_at'] as $i => $column) {
            $this->assertInstanceOf(CarbonInterface::class, $referral->{$column});
            $this->assertSame('2026-12-0'.($i + 1).' 08:00:00', $referral->{$column}->format('Y-m-d H:i:s'));
        }

        $this->assertInstanceOf(BelongsTo::class, $referral->code());
        $this->assertSame('referral_code_id', $referral->code()->getForeignKeyName());
        $this->assertInstanceOf(ReferralCode::class, $referral->code);
        $this->assertSame('PINCODE', $referral->code->code);
        $this->assertInstanceOf(BelongsTo::class, $referral->referred());
        $this->assertSame('referred_user_id', $referral->referred()->getForeignKeyName());
        $this->assertTrue($referral->referred->is($referred));
    }

    public function test_gig_event_has_no_timestamps_casts_detail_and_actor(): void
    {
        $event = new GigEvent;
        $this->assertFalse($event->usesTimestamps());
        $this->assertSame([], $event->getGuarded());

        $owner = $this->makeOwner();
        $gig = Gig::create(['team_id' => $this->teamOf($owner)->id, 'posted_by_user_id' => $owner->id, 'title' => 'Design a price list', 'brief' => 'b', 'category' => 'design',
            'price_cents' => 50_000, 'fee_cents' => 5_000, 'currency' => 'ZAR', 'due_on' => now()->addDays(5)->toDateString(), 'status' => Gig::OPEN]);

        $row = GigEvent::create(['gig_id' => $gig->id, 'actor_user_id' => $owner->id, 'type' => 'posted', 'detail' => ['price_cents' => 50_000], 'created_at' => '2026-12-01 12:00:00'])->fresh();

        $this->assertSame(['price_cents' => 50_000], $row->detail);
        $this->assertInstanceOf(CarbonInterface::class, $row->created_at);
        $this->assertSame('2026-12-01 12:00:00', $row->created_at->format('Y-m-d H:i:s'));
        $this->assertInstanceOf(BelongsTo::class, $row->actor());
        $this->assertSame('actor_user_id', $row->actor()->getForeignKeyName());
        $this->assertTrue($row->actor->is($owner));

        // Because timestamps are off, created_at is not filled in, and the column is NOT NULL.
        $this->expectException(QueryException::class);
        GigEvent::create(['gig_id' => $gig->id, 'type' => 'posted']);
    }

    public function test_file_fillable_uuid_on_creating_and_storage_delete_on_deleting(): void
    {
        Storage::fake('local');
        $this->assertSame(['name', 'size', 'path'], (new File)->getFillable());

        $team = $this->teamOf($this->makeOwner());
        Storage::disk('local')->put('files/a.pdf', 'pdf');

        $file = new File(['name' => 'a.pdf', 'size' => 3, 'path' => 'files/a.pdf', 'team_id' => 999]);
        $this->assertArrayNotHasKey('team_id', $file->getAttributes());
        $file->team_id = $team->id;
        $file->save();

        $this->assertTrue(Str::isUuid((string) $file->uuid));
        $this->assertIsString($file->fresh()->uuid);
        $this->assertTrue(Str::isUuid($file->fresh()->uuid));

        $file->delete();
        Storage::disk('local')->assertMissing('files/a.pdf');
        $this->assertSame(0, File::query()->count());
    }

    public function test_file_size_for_humans(): void
    {
        $size = fn (int $bytes) => (new File(['size' => $bytes]))->sizeForHumans();

        $this->assertSame('0b', $size(0));
        $this->assertSame('1024b', $size(1024));
        $this->assertSame('1kb', $size(1025));
        $this->assertSame('1.5kb', $size(1536));
        $this->assertSame('1024kb', $size(1024 * 1024));
        $this->assertSame('2.5mb', $size((int) (2.5 * 1024 * 1024)));
        $this->assertSame('3gb', $size(3 * 1024 ** 3));
        $this->assertSame('2tb', $size(2 * 1024 ** 4));
        // The petabyte unit is spelt 'pd' today.
        $this->assertSame('2pd', $size(2 * 1024 ** 5));
    }

    public function test_file_team_scope_limits_rows_to_the_signed_in_users_current_team(): void
    {
        Storage::fake('local');
        $mine = $this->makeOwner();
        $theirs = $this->makeOwner();

        foreach ([$mine, $theirs] as $owner) {
            $file = new File(['name' => 'f', 'size' => 1, 'path' => 'p']);
            $file->team_id = $this->teamOf($owner)->id;
            $file->save();
        }

        $this->assertSame(2, File::query()->count());
        $this->actingAs($mine);
        $this->assertSame([$this->teamOf($mine)->id], File::query()->pluck('team_id')->all());
        $this->assertSame(2, File::withoutGlobalScope('team')->count());
    }

    public function test_acquisition_touch_has_no_updated_at_casts_touched_at_and_user(): void
    {
        $this->assertNull(AcquisitionTouch::UPDATED_AT);
        $this->assertSame([], (new AcquisitionTouch)->getGuarded());

        $user = User::factory()->create();
        $touch = AcquisitionTouch::create(['user_id' => $user->id, 'channel' => 'direct', 'touched_at' => '2026-12-01 07:00:00'])->fresh();

        $this->assertInstanceOf(CarbonInterface::class, $touch->touched_at);
        $this->assertSame('2026-12-01 07:00:00', $touch->touched_at->format('Y-m-d H:i:s'));
        $this->assertInstanceOf(CarbonInterface::class, $touch->created_at);
        $this->assertArrayNotHasKey('updated_at', $touch->getAttributes());
        $this->assertInstanceOf(BelongsTo::class, $touch->user());
        $this->assertTrue($touch->user->is($user));
    }

    private function makeFolder(Team $team, string $name): Folder
    {
        $folder = new Folder(['name' => $name]);
        $folder->team_id = $team->id;
        $folder->save();

        return $folder;
    }

    private function makeObj(Team $team, Model $target, ?int $parentId = null): Obj
    {
        $obj = new Obj(['parent_id' => $parentId, 'team_id' => 999]);
        $obj->team_id = $team->id;
        $obj->objectable()->associate($target);
        $obj->save();

        return $obj;
    }

    public function test_obj_table_fillable_uuid_and_morph_to(): void
    {
        $obj = new Obj(['parent_id' => 3, 'team_id' => 5]);
        $this->assertSame('objects', $obj->getTable());
        $this->assertSame(['parent_id'], $obj->getFillable());
        $this->assertSame(['parent_id' => 3], $obj->getAttributes());
        $this->assertTrue($obj->asYouType);
        $this->assertContains(RelatesToTeams::class, class_uses(Obj::class));

        $team = $this->teamOf($this->makeOwner());
        $folder = $this->makeFolder($team, 'Docs');
        $row = $this->makeObj($team, $folder);

        $this->assertTrue(Str::isUuid((string) $row->uuid));
        $fresh = $row->fresh();
        $this->assertSame('folder', $fresh->objectable_type);
        $this->assertInstanceOf(MorphTo::class, $fresh->objectable());
        $this->assertTrue($fresh->objectable->is($folder));
    }

    public function test_obj_deleting_cascades_to_its_objectable_and_descendants(): void
    {
        Storage::fake('local');
        $team = $this->teamOf($this->makeOwner());
        $folder = $this->makeFolder($team, 'Docs');
        $root = $this->makeObj($team, $folder);

        Storage::disk('local')->put('files/b.pdf', 'pdf');
        $file = new File(['name' => 'b.pdf', 'size' => 3, 'path' => 'files/b.pdf']);
        $file->team_id = $team->id;
        $file->save();
        $child = $this->makeObj($team, $file, $root->id);

        // Team::created already made the team's own root folder object, which this delete leaves alone.
        $teamRoot = Obj::query()->where('team_id', $team->id)->whereNull('parent_id')->where('id', '!=', $root->id)->sole();
        $this->assertSame(3, Obj::query()->count());

        $root->fresh()->delete();

        $this->assertSame([$teamRoot->id], Obj::query()->pluck('id')->all());
        $this->assertNull(Obj::query()->find($root->id));
        $this->assertNull(Folder::query()->find($folder->id));
        $this->assertNull(File::query()->find($file->id));
        $this->assertNull(Obj::query()->find($child->id));
        Storage::disk('local')->assertMissing('files/b.pdf');
    }

    public function test_obj_to_searchable_array(): void
    {
        Storage::fake('local');
        $team = $this->teamOf($this->makeOwner());
        $root = $this->makeObj($team, $this->makeFolder($team, 'Docs'));
        $file = new File(['name' => 'c.pdf', 'size' => 3, 'path' => 'files/c.pdf']);
        $file->team_id = $team->id;
        $file->save();
        $child = $this->makeObj($team, $file, $root->id);

        $this->assertSame(['id' => $child->id, 'team_id' => $team->id, 'name' => 'c.pdf', 'path' => 'Docs/c.pdf'], $child->fresh()->toSearchableArray());
        $this->assertSame(['id' => $root->id, 'team_id' => $team->id, 'name' => 'Docs', 'path' => 'Docs'], $root->fresh()->toSearchableArray());
    }

    public function test_obj_to_searchable_array_throws_when_the_objectable_is_gone(): void
    {
        $team = $this->teamOf($this->makeOwner());
        $folder = $this->makeFolder($team, 'Gone');
        $obj = $this->makeObj($team, $folder);
        DB::table('folders')->where('id', $folder->id)->delete();

        $this->expectException(\ErrorException::class);
        $obj->fresh()->toSearchableArray();
    }

    public function test_relates_to_teams_for_current_team_scope(): void
    {
        $mine = $this->makeOwner();
        $theirs = $this->makeOwner();
        $myObj = $this->makeObj($this->teamOf($mine), $this->makeFolder($this->teamOf($mine), 'Mine'));
        $this->makeObj($this->teamOf($theirs), $this->makeFolder($this->teamOf($theirs), 'Theirs'));

        // Each team also has the root folder object Team::created makes, so each team owns two rows.
        $expected = Obj::withoutGlobalScope('team')->where('team_id', $this->teamOf($mine)->id)->orderBy('id')->pluck('id')->all();
        $this->assertCount(2, $expected);
        $this->assertContains($myObj->id, $expected);

        $this->actingAs($mine);
        $this->assertSame($expected, Obj::withoutGlobalScope('team')->forCurrentTeam()->orderBy('id')->pluck('id')->all());
        $this->assertSame(4, Obj::withoutGlobalScope('team')->count());
    }

    public function test_relates_to_teams_for_current_team_throws_when_nobody_is_signed_in(): void
    {
        $this->expectException(\ErrorException::class);
        Obj::query()->forCurrentTeam()->get();
    }

    public function test_support_attachment_guarded_enquiry_and_path(): void
    {
        $this->assertSame([], (new SupportAttachment)->getGuarded());
        $this->assertSame('support/abc123.pdf', (new SupportAttachment(['stored_name' => 'abc123.pdf']))->path());
        $this->assertSame('support/', (new SupportAttachment)->path());

        $enquiry = SupportEnquiry::create([
            'reference' => 'SUP-261212-PINPIN', 'submission_token' => 'token-pin', 'name' => 'Thandi Mokoena', 'email' => 'thandi@example.org',
            'department' => 'technical', 'routed_to' => 'technical', 'message' => 'Blank page',
        ]);
        $attachment = SupportAttachment::create(['support_enquiry_id' => $enquiry->id, 'original_name' => 'shot.png', 'stored_name' => 'r4nd0m.png', 'mime' => 'image/png', 'size' => 10, 'sha256' => str_repeat('a', 64)])->fresh();

        $this->assertInstanceOf(BelongsTo::class, $attachment->enquiry());
        $this->assertSame('support_enquiry_id', $attachment->enquiry()->getForeignKeyName());
        $this->assertTrue($attachment->enquiry->is($enquiry));
        $this->assertSame('support/r4nd0m.png', $attachment->path());
    }

    public function test_company_profile_import_constants_casts_and_relations(): void
    {
        $this->assertSame('manual', CompanyProfileImport::MANUAL);
        $this->assertSame('website', CompanyProfileImport::WEBSITE);
        $this->assertSame('document', CompanyProfileImport::DOCUMENT);
        $this->assertSame(['manual', 'website', 'document'], CompanyProfileImport::SOURCES);
        $this->assertSame('draft', CompanyProfileImport::DRAFT);
        $this->assertSame('confirmed', CompanyProfileImport::CONFIRMED);
        $this->assertSame('abandoned', CompanyProfileImport::ABANDONED);
        $this->assertSame([], (new CompanyProfileImport)->getGuarded());

        $owner = $this->makeOwner();
        $team = $this->teamOf($owner);
        $extracted = ['name' => ['value' => 'Acme', 'confidence' => 0.9, 'source' => 'website']];
        $conflicts = ['city' => ['values' => [['value' => 'Durban', 'confidence' => 0.5, 'source' => 'website']]]];

        $import = CompanyProfileImport::create([
            'user_id' => $owner->id, 'team_id' => $team->id, 'source' => CompanyProfileImport::WEBSITE, 'extracted' => $extracted, 'conflicts' => $conflicts,
            'confirmed' => ['name' => 'Acme'], 'confirmed_at' => '2026-12-01 10:00:00', 'expires_at' => '2026-12-31 10:00:00',
        ])->fresh();

        $this->assertSame('draft', $import->status);
        $this->assertSame($extracted, $import->extracted);
        $this->assertSame($conflicts, $import->conflicts);
        $this->assertSame(['name' => 'Acme'], $import->confirmed);
        $this->assertInstanceOf(CarbonInterface::class, $import->confirmed_at);
        $this->assertSame('2026-12-31', $import->expires_at->toDateString());
        $this->assertInstanceOf(BelongsTo::class, $import->user());
        $this->assertTrue($import->user->is($owner));
        $this->assertInstanceOf(BelongsTo::class, $import->team());
        $this->assertTrue($import->team->is($team));
    }

    public function test_business_report_constants(): void
    {
        $this->assertSame('open', BusinessReport::OPEN);
        $this->assertSame('investigating', BusinessReport::INVESTIGATING);
        $this->assertSame('actioned', BusinessReport::ACTIONED);
        $this->assertSame('dismissed', BusinessReport::DISMISSED);
        $this->assertSame(['open' => 'Open', 'investigating' => 'Under investigation', 'actioned' => 'Action taken', 'dismissed' => 'No problem found'], BusinessReport::STATUSES);
        $this->assertSame([
            'impersonation' => 'It is pretending to be another business',
            'stolen_branding' => 'It is using another business’s logo or branding',
            'incorrect_info' => 'Its information is wrong',
            'fake_registration' => 'Its registration details look false',
            'fraudulent_contact' => 'Its contact details lead somewhere fraudulent',
            'misleading' => 'It misrepresents its services',
            'fraud' => 'It is involved in fraud',
            'suspicious' => 'The profile looks suspicious',
            'inappropriate' => 'Its content is inappropriate',
            'other' => 'Something else',
        ], BusinessReport::CATEGORIES);
        $this->assertSame(['impersonation', 'stolen_branding', 'fraud', 'fraudulent_contact', 'fake_registration'], BusinessReport::SERIOUS);
        $this->assertSame(['urgent' => 'Urgent', 'high' => 'High', 'normal' => 'Normal'], BusinessReport::PRIORITIES);
        $this->assertSame(['category', 'detail'], (new BusinessReport)->getFillable());
        $this->assertSame('business_report', (new BusinessReport)->getMorphClass());
    }

    public function test_business_report_category_label_and_is_open(): void
    {
        $this->assertSame('It is involved in fraud', (new BusinessReport(['category' => 'fraud']))->categoryLabel());
        $this->assertSame('made_up', (new BusinessReport(['category' => 'made_up']))->categoryLabel());

        $open = fn (?string $status) => (new BusinessReport)->forceFill(['status' => $status])->isOpen();
        $this->assertTrue($open('open'));
        $this->assertTrue($open('investigating'));
        $this->assertFalse($open('actioned'));
        $this->assertFalse($open('dismissed'));
        $this->assertFalse($open(null));
    }

    public function test_business_report_casts_defaults_and_relations(): void
    {
        $reporter = User::factory()->create();
        $resolver = User::factory()->create();
        $team = $this->teamOf($this->makeOwner());
        $investigationId = DB::table('business_investigations')->insertGetId(['team_id' => $team->id, 'concern' => 'reported_concern', 'summary' => 's', 'created_at' => now(), 'updated_at' => now()]);

        $report = new BusinessReport(['category' => 'fraud', 'detail' => 'They took a deposit.', 'priority' => 'urgent', 'team_id' => 1]);
        $this->assertSame(['category' => 'fraud', 'detail' => 'They took a deposit.'], $report->getAttributes());
        $report->forceFill(['team_id' => $team->id, 'reporter_id' => $reporter->id, 'priority' => 'urgent', 'investigation_id' => $investigationId, 'resolved_by' => $resolver->id, 'resolved_at' => '2026-12-02 11:00:00'])->save();
        $report = $report->fresh();

        $this->assertSame('open', $report->status);
        $this->assertTrue($report->isOpen());
        $this->assertInstanceOf(CarbonInterface::class, $report->resolved_at);
        $this->assertSame('2026-12-02 11:00:00', $report->resolved_at->format('Y-m-d H:i:s'));

        $this->assertInstanceOf(BelongsTo::class, $report->team());
        $this->assertTrue($report->team->is($team));
        $this->assertInstanceOf(BelongsTo::class, $report->reporter());
        $this->assertSame('reporter_id', $report->reporter()->getForeignKeyName());
        $this->assertTrue($report->reporter->is($reporter));
        $this->assertInstanceOf(BelongsTo::class, $report->resolver());
        $this->assertSame('resolved_by', $report->resolver()->getForeignKeyName());
        $this->assertTrue($report->resolver->is($resolver));
        $this->assertInstanceOf(BelongsTo::class, $report->investigation());
        $this->assertSame('investigation_id', $report->investigation()->getForeignKeyName());
        $this->assertInstanceOf(BusinessInvestigation::class, $report->investigation);
        $this->assertSame($investigationId, $report->investigation->id);

        $attach = fn (int $sort, string $name) => DB::table('attachments')->insertGetId([
            'uuid' => (string) Str::uuid(), 'user_id' => $reporter->id, 'team_id' => $team->id, 'attachable_type' => 'business_report', 'attachable_id' => $report->id,
            'kind' => 'image', 'path' => 'x/'.$name, 'name' => $name, 'mime' => 'image/png', 'size' => 1, 'sort_order' => $sort, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $second = $attach(2, 'b.png');
        $first = $attach(1, 'a.png');

        $this->assertInstanceOf(MorphMany::class, $report->evidence());
        $this->assertContainsOnlyInstancesOf(Attachment::class, $report->evidence);
        $this->assertSame([$first, $second], $report->evidence()->pluck('id')->all());
    }
}
