<?php

namespace Tests\Feature\Attachments;

use App\Models\Answer;
use App\Models\Attachment;
use App\Models\Comment;
use App\Models\Questions;
use App\Models\User;
use App\Services\Attachments\AttachmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Refactoring Phase 2g: the paths of AttachmentService no test reached, pinned before the class is reshaped. Every refusal is checked
 * by its exact words, so a reworded message shows up here.
 */
class AttachmentRulesTest extends TestCase
{
    use RefreshDatabase;

    private AttachmentService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->service = app(AttachmentService::class);
    }

    private function member(): User
    {
        return User::factory()->withPersonalTeam()->create();
    }

    private function question(User $author): Questions
    {
        $question = new Questions;
        $question->forceFill([
            'user_id' => $author->id, 'team_id' => $author->current_team_id,
            'visibility' => Questions::VISIBILITY_PUBLIC, 'question' => 'How do I price a service?', 'description' => 'Details.',
        ])->save();

        return $question;
    }

    /** @param  callable(): mixed  $call */
    private function refusal(callable $call): string
    {
        try {
            $call();
        } catch (ValidationException $e) {
            return (string) collect($e->errors())->flatten()->first();
        }

        $this->fail('Expected the call to be refused.');
    }

    public function test_an_upload_that_did_not_arrive_intact_or_is_empty_is_refused(): void
    {
        $user = $this->member();
        $path = tempnam(sys_get_temp_dir(), 'att');
        file_put_contents($path, 'partial');
        $broken = new UploadedFile($path, 'photo.png', 'image/png', UPLOAD_ERR_PARTIAL, true);

        $this->assertSame('The upload did not arrive intact. Try again.', $this->refusal(fn () => $this->service->upload($user, $broken)));
        $this->assertSame('The upload did not arrive intact. Try again.', $this->refusal(fn () => $this->service->upload($user, UploadedFile::fake()->createWithContent('empty.png', ''))));
        $this->assertSame(0, Attachment::count());
    }

    public function test_an_image_with_too_many_pixels_is_refused_before_it_is_stored(): void
    {
        config(['attachments.max_image_pixels' => 50]);

        $this->assertSame(
            'That image has too many pixels to handle safely. Export a smaller copy.',
            $this->refusal(fn () => $this->service->upload($this->member(), UploadedFile::fake()->image('big.png', 10, 10))),
        );
        $this->assertSame(0, Attachment::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_binding_refuses_too_many_files_and_one_that_is_not_the_persons_own(): void
    {
        $owner = $this->member();
        $other = $this->member();
        $question = $this->question($owner);
        config(['attachments.max_per_item' => 2]);

        $three = [['uuid' => (string) Str::uuid()], ['uuid' => (string) Str::uuid()], ['uuid' => (string) Str::uuid()]];
        $this->assertSame('At most 2 attachments per item.', $this->refusal(fn () => $this->service->bind($three, $question, $owner)));

        $theirs = $this->service->upload($other, UploadedFile::fake()->image('theirs.png'));
        $this->assertSame(
            'One of the attachments is no longer available (uploads are kept for a day before a form uses them). Remove it and upload it again.',
            $this->refusal(fn () => $this->service->bind([['uuid' => $theirs->uuid]], $question, $owner)),
        );
        $this->assertNull($theirs->fresh()->attachable_id);
    }

    public function test_a_file_listed_twice_is_bound_once_in_its_first_place(): void
    {
        $owner = $this->member();
        $question = $this->question($owner);
        $a = $this->service->upload($owner, UploadedFile::fake()->image('a.png'));
        $b = $this->service->upload($owner, UploadedFile::fake()->image('b.png'));

        $this->service->bind([['uuid' => $a->uuid, 'caption' => 'First'], ['uuid' => $b->uuid], ['uuid' => $a->uuid, 'caption' => 'Again']], $question, $owner);

        $this->assertSame([$a->uuid, $b->uuid], $question->attachments()->pluck('uuid')->all());
        $this->assertSame('First', $a->fresh()->caption);
        $this->assertSame(0, $a->fresh()->sort_order);
    }

    public function test_a_bound_pdf_has_its_text_read_once_the_response_is_sent(): void
    {
        $owner = $this->member();
        $question = $this->question($owner);
        $pdf = $this->service->upload($owner, UploadedFile::fake()->createWithContent('notes.pdf', $this->pdfBytes()));

        $this->service->bind([['uuid' => $pdf->uuid]], $question, $owner);
        $this->assertNull($pdf->fresh()->extracted_text, 'nothing is read while the request is still running');

        $this->app->terminate();

        $this->assertStringContainsString('Cash in hand', (string) $pdf->fresh()->extracted_text);
    }

    public function test_reading_text_leaves_images_alone_and_survives_a_broken_pdf(): void
    {
        $owner = $this->member();
        $image = $this->service->upload($owner, UploadedFile::fake()->image('a.png'));
        $this->service->extractText($image);
        $this->assertNull($image->fresh()->extracted_text);

        $pdf = $this->service->upload($owner, UploadedFile::fake()->createWithContent('notes.pdf', $this->pdfBytes()));
        Storage::disk('local')->put($pdf->path, "%PDF-1.4\nnot really a pdf");
        $this->service->extractText($pdf);

        $this->assertNull($pdf->fresh()->extracted_text);
        $this->assertNull($pdf->fresh()->meta);
    }

    public function test_a_payload_that_is_not_a_list_of_uploads_is_refused(): void
    {
        $words = 'The attachments could not be read. Remove them and add them again.';

        $this->assertSame([], AttachmentService::parsePayload(null));
        $this->assertSame([], AttachmentService::parsePayload(' [] '));
        $this->assertSame($words, $this->refusal(fn () => AttachmentService::parsePayload('{not json')));
        $this->assertSame($words, $this->refusal(fn () => AttachmentService::parsePayload('[{"uuid":"not-a-uuid"}]')));
        $this->assertSame($words, $this->refusal(fn () => AttachmentService::parsePayload('["just a string"]')));

        $uuid = (string) Str::uuid();
        $this->assertSame([['uuid' => $uuid, 'caption' => '']], AttachmentService::parsePayload(json_encode([['uuid' => $uuid]])));
    }

    public function test_a_file_on_a_comment_follows_the_question_the_comment_is_on(): void
    {
        $author = $this->member();
        $stranger = $this->member();
        $question = $this->question($author);
        $comment = new Comment(['body' => 'Context.']);
        $comment->forceFill(['user_id' => $author->id, 'commentable_type' => $question->getMorphClass(), 'commentable_id' => $question->id])->save();
        $file = $this->service->upload($author, UploadedFile::fake()->image('c.png'));
        $this->service->bind([['uuid' => $file->uuid]], $comment, $author);

        $this->assertTrue($this->service->canView($stranger, $file->fresh()));

        $question->forceFill(['hidden_at' => now()])->save();
        $this->assertFalse($this->service->canView($stranger, $file->fresh()));
        $this->assertTrue($this->service->canView($author, $file->fresh()));
    }

    public function test_a_file_on_an_answer_that_is_not_published_is_kept_to_the_people_involved(): void
    {
        $asker = $this->member();
        $helper = $this->member();
        $stranger = $this->member();
        $question = $this->question($asker);
        $answer = Answer::create(['question_id' => $question->id, 'user_id' => $helper->id, 'body' => 'Work out the cost floor.', 'body_hash' => sha1('x'), 'status' => Answer::PUBLISHED]);
        $file = $this->service->upload($helper, UploadedFile::fake()->image('a.png'));
        $this->service->bind([['uuid' => $file->uuid]], $answer, $helper);

        $this->assertTrue($this->service->canView($stranger, $file->fresh()));

        $answer->forceFill(['status' => 'pending'])->save();
        $this->assertFalse($this->service->canView($stranger, $file->fresh()));
        $this->assertTrue($this->service->canView($helper, $file->fresh()));
        $this->assertTrue($this->service->canView($asker, $file->fresh()), 'the author of the question the answer is on');
    }

    public function test_a_file_whose_owner_record_is_gone_or_unknown_is_seen_by_nobody(): void
    {
        $owner = $this->member();
        $question = $this->question($owner);
        $file = $this->service->upload($owner, UploadedFile::fake()->image('a.png'));
        $this->service->bind([['uuid' => $file->uuid]], $question, $owner);

        $file->forceFill(['attachable_id' => 999999])->save();
        $this->assertFalse($this->service->canView($owner, $file->fresh()), 'the question is gone');

        $file->forceFill(['attachable_type' => User::class, 'attachable_id' => $owner->id])->save();
        $this->assertFalse($this->service->canView($owner, $file->fresh()), 'a user is not content a file can belong to');

        $file->forceFill(['attachable_type' => 'team', 'attachable_id' => 999999, 'role' => 'logo'])->save();
        $this->assertFalse($this->service->canView($owner, $file->fresh()), 'business media of a business that is gone');
    }

    public function test_orphan_pruning_skips_kinds_it_cannot_check(): void
    {
        $owner = $this->member();
        $unknown = $this->service->upload($owner, UploadedFile::fake()->image('a.png'));
        $unknown->forceFill(['attachable_type' => 'no_such_kind', 'attachable_id' => 1, 'updated_at' => now()->subDays(3)])->saveQuietly();

        $this->assertSame(0, $this->service->pruneOrphans());
        $this->assertNotNull($unknown->fresh());
    }

    private function pdfBytes(): string
    {
        $stream = 'BT /F1 12 Tf 20 700 Td (Cash in hand) Tj ET';
        $objects = [
            "1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n",
            "2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n",
            "3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 612 792]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>endobj\n",
            '4 0 obj<</Length '.strlen($stream).">>stream\n".$stream."\nendstream endobj\n",
            "5 0 obj<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>endobj\n",
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $object) {
            $offsets[] = strlen($pdf);
            $pdf .= $object;
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer<</Size 6/Root 1 0 R>>\nstartxref\n".$xref."\n%%EOF";
    }
}
