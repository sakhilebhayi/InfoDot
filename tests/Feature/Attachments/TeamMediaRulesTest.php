<?php

namespace Tests\Feature\Attachments;

use App\Models\Attachment;
use App\Models\Team;
use App\Models\User;
use App\Services\Attachments\TeamMediaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Refactoring Phase 2g: the paths of TeamMediaService no test reached, pinned before put() is broken into steps. Every refusal is checked
 * by its exact words, and nothing may be stored when a picture is refused.
 */
class TeamMediaRulesTest extends TestCase
{
    use RefreshDatabase;

    private TeamMediaService $media;

    private User $owner;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->media = app(TeamMediaService::class);
        $this->owner = User::factory()->withPersonalTeam()->create();
        $this->team = $this->owner->currentTeam;
    }

    /** @param  callable(): mixed  $call */
    private function refusal(callable $call): string
    {
        try {
            $call();
        } catch (ValidationException $e) {
            return (string) collect($e->errors())->flatten()->first();
        }

        $this->fail('Expected the picture to be refused.');
    }

    private function png(int $w, int $h): string
    {
        $image = imagecreatetruecolor($w, $h);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function assertNothingStored(): void
    {
        $this->assertSame(0, Attachment::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_an_unknown_role_and_a_picture_with_nothing_to_belong_to_are_refused(): void
    {
        $file = UploadedFile::fake()->image('a.png', 400, 400);

        $this->assertSame('Unknown image role.', $this->refusal(fn () => $this->media->put($this->owner, $this->team, 'banner', $file)));
        $this->assertSame('That picture has nothing to belong to.', $this->refusal(fn () => $this->media->put($this->owner, $this->team, 'offering', $file)));
        $this->assertSame('That picture has nothing to belong to.', $this->refusal(fn () => $this->media->put($this->owner, $this->team, 'gallery', $file, null, null, 7)));
        $this->assertNothingStored();
    }

    public function test_a_broken_or_oversized_upload_is_refused(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'tm');
        file_put_contents($path, $this->png(400, 400));
        $broken = new UploadedFile($path, 'a.png', 'image/png', UPLOAD_ERR_PARTIAL, true);
        $this->assertSame('The upload did not arrive intact. Try again.', $this->refusal(fn () => $this->media->put($this->owner, $this->team, 'logo', $broken)));

        config(['attachments.kinds.image.max_bytes' => 1048576]);
        $big = UploadedFile::fake()->image('big.png', 400, 400)->size(2048);
        $this->assertSame('An image may be at most 1 MB.', $this->refusal(fn () => $this->media->put($this->owner, $this->team, 'logo', $big)));
        $this->assertNothingStored();
    }

    public function test_a_picture_that_cannot_be_read_or_decoded_is_refused(): void
    {
        // A PNG cut off before it says how big it is.
        $noHeader = UploadedFile::fake()->createWithContent('a.png', substr($this->png(400, 400), 0, 20));
        $this->assertSame('That image could not be read.', $this->refusal(fn () => $this->media->put($this->owner, $this->team, 'logo', $noHeader)));

        // The header says 400 by 400, but the picture itself is cut off after it.
        $truncated = UploadedFile::fake()->createWithContent('b.png', substr($this->png(400, 400), 0, 40));
        $this->assertSame('That image could not be decoded.', $this->refusal(fn () => $this->media->put($this->owner, $this->team, 'logo', $truncated)));
        $this->assertNothingStored();
    }

    public function test_a_picture_with_too_many_pixels_or_too_big_for_memory_is_refused(): void
    {
        config(['attachments.max_image_pixels' => 1000]);
        $this->assertSame(
            'That image has too many pixels to handle safely. Export a smaller copy.',
            $this->refusal(fn () => $this->media->put($this->owner, $this->team, 'logo', UploadedFile::fake()->image('a.png', 400, 400))),
        );
        config(['attachments.max_image_pixels' => 50_000_000]);

        $file = UploadedFile::fake()->image('b.png', 400, 400);
        $limit = ini_get('memory_limit');
        ini_set('memory_limit', (string) (memory_get_usage(true) + 16 * 1024 * 1024));
        try {
            $words = $this->refusal(fn () => $this->media->put($this->owner, $this->team, 'logo', $file));
        } finally {
            ini_set('memory_limit', $limit);
        }

        $this->assertSame('That image is too large to process here. Export a smaller copy (about 4000 pixels on the long side) and try again.', $words);
        $this->assertNothingStored();
    }

    public function test_a_cover_wider_than_its_shape_is_cut_from_the_middle(): void
    {
        $cover = $this->media->put($this->owner, $this->team, 'cover', UploadedFile::fake()->image('wide.jpg', 2400, 500));

        $this->assertSame(['width' => 1600, 'height' => 500], array_intersect_key($cover->meta, ['width' => 1, 'height' => 1]));
        $this->assertSame([1600, 500], array_slice(getimagesizefromstring(Storage::disk('local')->get($cover->path)), 0, 2));
    }

    public function test_a_brochure_must_arrive_whole_and_within_its_size(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'tm');
        file_put_contents($path, "%PDF-1.4\n%%EOF");
        $broken = new UploadedFile($path, 'b.pdf', 'application/pdf', UPLOAD_ERR_PARTIAL, true);
        $this->assertSame('The upload did not arrive intact. Try again.', $this->refusal(fn () => $this->media->putBrochure($this->owner, $this->team, $broken, 'Prices')));

        config(['attachments.kinds.pdf.max_bytes' => 1048576]);
        $big = UploadedFile::fake()->create('big.pdf', 2048, 'application/pdf');
        $this->assertSame('A brochure may be at most 1 MB.', $this->refusal(fn () => $this->media->putBrochure($this->owner, $this->team, $big, 'Prices')));
        $this->assertNothingStored();
    }
}
