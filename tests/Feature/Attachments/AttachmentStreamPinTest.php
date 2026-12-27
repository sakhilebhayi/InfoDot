<?php

namespace Tests\Feature\Attachments;

use App\Models\Attachment;
use App\Models\User;
use App\Services\Attachments\AttachmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Refactoring Phase 5b: pins how an attachment is streamed: every form of Range header, the headers on each answer,
 * and which answers carry the sandboxing policy.
 */
class AttachmentStreamPinTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Attachment $video;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->withPersonalTeam()->create();
        // The stored name is tidied on upload: the quotes in the file name are dropped.
        $bytes = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat('A', 4096);
        $this->video = app(AttachmentService::class)->upload($this->user, UploadedFile::fake()->createWithContent('demo "clip".mp4', $bytes));
    }

    /** @param array<string, string> $headers */
    private function fetch(array $headers = [], array $query = []): TestResponse
    {
        return $this->actingAs($this->user)->get(route('attachments.show', [$this->video] + $query), $headers);
    }

    public function test_the_whole_file_and_its_headers(): void
    {
        $size = $this->video->size;
        $response = $this->fetch();

        $response->assertOk()
            ->assertHeader('Content-Type', 'video/mp4')
            ->assertHeader('Content-Length', (string) $size)
            ->assertHeader('Accept-Ranges', 'bytes')
            ->assertHeader('Content-Disposition', 'inline; filename="demo  clip.mp4"')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', "sandbox; default-src 'none'")
            ->assertHeaderMissing('Content-Range');
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('max-age=3600', (string) $response->headers->get('Cache-Control'));
        $this->assertSame($size, strlen($response->streamedContent()));
    }

    public function test_a_download_is_an_attachment(): void
    {
        $this->fetch([], ['download' => 1])->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="demo  clip.mp4"');
    }

    public function test_the_suffix_form_gives_the_last_bytes(): void
    {
        $size = $this->video->size;
        $response = $this->fetch(['Range' => 'bytes=-4']);

        $response->assertStatus(206)->assertHeader('Content-Range', 'bytes '.($size - 4).'-'.($size - 1).'/'.$size)->assertHeader('Content-Length', '4');
        $this->assertSame('AAAA', $response->streamedContent());
    }

    public function test_a_suffix_longer_than_the_file_starts_at_zero(): void
    {
        $size = $this->video->size;

        $this->fetch(['Range' => 'bytes=-'.($size + 50)])->assertStatus(206)->assertHeader('Content-Range', 'bytes 0-'.($size - 1).'/'.$size);
    }

    public function test_an_open_ended_range_runs_to_the_end(): void
    {
        $size = $this->video->size;

        $this->fetch(['Range' => 'bytes=10-'])->assertStatus(206)->assertHeader('Content-Range', 'bytes 10-'.($size - 1).'/'.$size)->assertHeader('Content-Length', (string) ($size - 10));
    }

    public function test_an_end_past_the_file_is_cut_to_the_last_byte(): void
    {
        $size = $this->video->size;

        $this->fetch(['Range' => 'bytes=4-999999'])->assertStatus(206)->assertHeader('Content-Range', 'bytes 4-'.($size - 1).'/'.$size);
    }

    public function test_a_start_after_the_end_is_unsatisfiable(): void
    {
        $size = $this->video->size;

        $this->fetch(['Range' => 'bytes=9-4'])->assertStatus(416)->assertHeader('Content-Range', 'bytes */'.$size);
    }

    public function test_ranges_that_do_not_match_the_one_range_form_give_the_whole_file(): void
    {
        foreach (['bytes=-', 'bytes=0-4,6-9', 'items=0-4', 'bytes = 0-4', 'nonsense'] as $range) {
            $this->fetch(['Range' => $range])->assertOk()->assertHeaderMissing('Content-Range');
        }
    }

    public function test_spaces_around_the_range_are_ignored(): void
    {
        $this->fetch(['Range' => '  bytes=4-11  '])->assertStatus(206)->assertHeader('Content-Range', 'bytes 4-11/'.$this->video->size);
    }

    public function test_a_missing_file_is_not_found(): void
    {
        Storage::disk(Attachment::DISK)->delete($this->video->path);

        $this->fetch()->assertNotFound();
    }

    public function test_an_inline_pdf_has_no_sandbox_of_its_own_but_a_downloaded_one_does(): void
    {
        $this->video->forceFill(['kind' => Attachment::PDF, 'mime' => 'application/pdf'])->save();

        // The controller sets no policy on an inline PDF, so the site-wide one from SecurityHeaders is what it carries.
        $inline = (string) $this->fetch()->assertOk()->headers->get('Content-Security-Policy');
        $this->assertStringNotContainsString('sandbox', $inline);
        $this->assertStringStartsWith("default-src 'self'", $inline);
        $this->fetch([], ['download' => 1])->assertOk()->assertHeader('Content-Security-Policy', "sandbox; default-src 'none'");
    }
}
