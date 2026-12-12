<?php

namespace Tests\Feature\CommandsActions;

use App\Models\Attachment;
use App\Models\Questions;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Refactoring Phase 5d: pins attachments:prune as it is today: the --dry count line (expired unbound uploads only, nothing deleted),
 * the two lines of a real run, which rows and files go and which stay, and the log line written only when orphans were removed.
 */
class PruneAttachmentsPinTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Storage::fake('local');
        $this->owner = User::factory()->create();
    }

    /** An attachment row with a file on the fake disk. */
    private function file(array $attributes = []): Attachment
    {
        $path = 'attachments/pin/'.Str::random(12).'.jpg';
        $thumb = 'attachments/pin/'.Str::random(12).'-thumb.jpg';
        Storage::disk('local')->put($path, 'body');
        Storage::disk('local')->put($thumb, 'thumb');

        $attachment = new Attachment;
        $attachment->forceFill($attributes + [
            'user_id' => $this->owner->id, 'kind' => Attachment::IMAGE, 'path' => $path, 'thumb_path' => $thumb,
            'name' => 'pin.jpg', 'mime' => 'image/jpeg', 'size' => 4,
        ])->save();

        return $attachment;
    }

    private function expiredUpload(): Attachment
    {
        return $this->file(['expires_at' => now()->subMinute()]);
    }

    /** Bound to an owner row that does not exist, and untouched for two days. */
    private function orphan(string $type = 'questions'): Attachment
    {
        $attachment = $this->file(['attachable_type' => $type, 'attachable_id' => 999999]);
        DB::table('attachments')->where('id', $attachment->id)->update(['updated_at' => now()->subDays(2)]);

        return $attachment;
    }

    private function gone(Attachment $attachment): bool
    {
        return Attachment::find($attachment->id) === null
            && ! Storage::disk('local')->exists($attachment->path)
            && ! Storage::disk('local')->exists($attachment->thumb_path);
    }

    private function kept(Attachment $attachment): bool
    {
        return Attachment::find($attachment->id) !== null && Storage::disk('local')->exists($attachment->path);
    }

    public function test_with_nothing_to_do_both_lines_say_zero_and_nothing_is_logged(): void
    {
        Log::spy();

        $this->artisan('attachments:prune')
            ->expectsOutput('0 expired unbound attachment(s) deleted.')
            ->expectsOutput('0 attachment(s) whose owner record is gone deleted.')
            ->assertExitCode(0);

        Log::shouldNotHaveReceived('info', ['attachments.orphans_pruned', \Mockery::any()]);
    }

    public function test_dry_counts_only_expired_unbound_uploads_and_deletes_nothing(): void
    {
        $expired = [$this->expiredUpload(), $this->expiredUpload()];
        $orphan = $this->orphan();
        $future = $this->file(['expires_at' => now()->addHour()]);

        $this->artisan('attachments:prune', ['--dry' => true])
            ->expectsOutput('2 expired unbound attachment(s) would be deleted.')
            ->doesntExpectOutputToContain('owner record is gone')
            ->assertExitCode(0);

        foreach ([...$expired, $orphan, $future] as $attachment) {
            $this->assertTrue($this->kept($attachment));
        }
    }

    public function test_a_real_run_removes_expired_uploads_and_orphans_with_their_files_and_logs_the_orphan_count(): void
    {
        Log::spy();
        $expired = $this->expiredUpload();
        $orphans = [$this->orphan(), $this->orphan()];

        $this->artisan('attachments:prune')
            ->expectsOutput('1 expired unbound attachment(s) deleted.')
            ->expectsOutput('2 attachment(s) whose owner record is gone deleted.')
            ->assertExitCode(0);

        foreach ([$expired, ...$orphans] as $attachment) {
            $this->assertTrue($this->gone($attachment), 'row, file and thumbnail are removed');
        }
        Log::shouldHaveReceived('info')->with('attachments.orphans_pruned', ['count' => 2])->once();
    }

    public function test_what_is_not_expired_or_not_orphaned_is_left_alone(): void
    {
        $notYet = $this->file(['expires_at' => now()->addHour()]);
        $noExpiry = $this->file();
        $question = Questions::forceCreate([
            'user_id' => $this->owner->id, 'team_id' => $this->owner->current_team_id, 'visibility' => Questions::VISIBILITY_PUBLIC,
            'question' => 'Is this kept?', 'description' => 'x',
        ]);
        $boundButExpired = $this->file(['attachable_type' => 'questions', 'attachable_id' => $question->id, 'expires_at' => now()->subDay()]);
        DB::table('attachments')->where('id', $boundButExpired->id)->update(['updated_at' => now()->subDays(3)]);
        $freshOrphan = $this->file(['attachable_type' => 'questions', 'attachable_id' => 999998]);
        $unknownType = $this->orphan('not_a_model');

        $this->artisan('attachments:prune')
            ->expectsOutput('0 expired unbound attachment(s) deleted.')
            ->expectsOutput('0 attachment(s) whose owner record is gone deleted.')
            ->assertExitCode(0);

        foreach ([$notYet, $noExpiry, $boundButExpired, $freshOrphan, $unknownType] as $attachment) {
            $this->assertTrue($this->kept($attachment));
        }
    }

    public function test_an_orphan_whose_owner_class_is_stored_by_full_name_is_also_removed(): void
    {
        $orphan = $this->orphan(Questions::class);

        $this->artisan('attachments:prune')
            ->expectsOutput('1 attachment(s) whose owner record is gone deleted.')
            ->assertExitCode(0);

        $this->assertTrue($this->gone($orphan));
    }
}
