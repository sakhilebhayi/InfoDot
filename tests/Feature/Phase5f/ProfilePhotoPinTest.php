<?php

namespace Tests\Feature\Phase5f;

use App\Models\User;
use App\Services\Profile\ProfilePhoto;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

/**
 * Refactoring Phase 5f: pins ProfilePhoto::store as it is today: a picture is re-encoded to a JPEG no larger than 640 on its long side
 * with transparency flattened to white and EXIF orientation applied; a file that cannot be re-encoded is kept as uploaded up to 1 MB and
 * refused above it; a failed save is refused with its own message; the previous file is removed; the disk comes from the Jetstream config.
 */
class ProfilePhotoPinTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function photos(): ProfilePhoto
    {
        return app(ProfilePhoto::class);
    }

    /** @return array{0: int, 1: int} */
    private function sizeOf(string $path, string $disk = 'public'): array
    {
        $info = getimagesizefromstring(Storage::disk($disk)->get($path));

        return [$info[0], $info[1]];
    }

    private function refusalOf(callable $store): string
    {
        try {
            $store();
        } catch (ValidationException $e) {
            return $e->errors()['photo'][0];
        }

        $this->fail('No ValidationException was thrown.');
    }

    /** A JPEG whose EXIF block says how the camera was held. */
    private function jpegWithOrientation(int $width, int $height, int $orientation): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();

        $tiff = 'MM'.pack('n', 42).pack('N', 8).pack('n', 1).pack('n', 0x0112).pack('n', 3).pack('N', 1).pack('n', $orientation).pack('n', 0).pack('N', 0);
        $app1 = "Exif\0\0".$tiff;
        $segment = "\xFF\xE1".pack('n', strlen($app1) + 2).$app1;

        return UploadedFile::fake()->createWithContent('portrait.jpg', substr($jpeg, 0, 2).$segment.substr($jpeg, 2));
    }

    public function test_the_upload_limits(): void
    {
        $this->assertSame(10240, ProfilePhoto::MAX_KILOBYTES);
        $this->assertSame('jpg,jpeg,png,webp', ProfilePhoto::MIMES);
    }

    public function test_a_small_picture_is_re_encoded_to_a_jpeg_at_its_own_size(): void
    {
        $user = User::factory()->create();

        $this->photos()->store($user, UploadedFile::fake()->image('me.png', 300, 200));

        $path = $user->fresh()->profile_photo_path;
        $this->assertMatchesRegularExpression('~^profile-photos/[A-Za-z0-9]{40}\.jpg$~', $path);
        $this->assertSame([300, 200], $this->sizeOf($path));
        $this->assertSame('image/jpeg', getimagesizefromstring(Storage::disk('public')->get($path))['mime']);
        $this->assertSame('public', Storage::disk('public')->getVisibility($path));
    }

    public function test_a_tall_picture_is_scaled_so_its_height_is_640(): void
    {
        $user = User::factory()->create();

        $this->photos()->store($user, UploadedFile::fake()->image('tall.jpg', 600, 1200));

        $this->assertSame([320, 640], $this->sizeOf($user->fresh()->profile_photo_path));
    }

    public function test_transparency_is_flattened_to_white(): void
    {
        $image = imagecreatetruecolor(20, 20);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        $user = User::factory()->create();

        $this->photos()->store($user, UploadedFile::fake()->createWithContent('clear.png', $png));

        $stored = imagecreatefromstring(Storage::disk('public')->get($user->fresh()->profile_photo_path));
        $rgb = imagecolorsforindex($stored, imagecolorat($stored, 10, 10));
        $this->assertGreaterThan(250, $rgb['red']);
        $this->assertGreaterThan(250, $rgb['green']);
        $this->assertGreaterThan(250, $rgb['blue']);
    }

    public function test_exif_orientation_six_turns_the_picture_upright(): void
    {
        $user = User::factory()->create();

        $this->photos()->store($user, $this->jpegWithOrientation(400, 200, 6));

        $this->assertSame([200, 400], $this->sizeOf($user->fresh()->profile_photo_path));
    }

    public function test_exif_orientation_three_keeps_the_shape(): void
    {
        $user = User::factory()->create();

        $this->photos()->store($user, $this->jpegWithOrientation(400, 200, 3));

        $this->assertSame([400, 200], $this->sizeOf($user->fresh()->profile_photo_path));
    }

    public function test_a_file_that_cannot_be_re_encoded_is_kept_as_uploaded_when_small(): void
    {
        $user = User::factory()->create();

        $this->photos()->store($user, UploadedFile::fake()->createWithContent('notes.txt', 'not a picture'));

        $path = $user->fresh()->profile_photo_path;
        $this->assertStringStartsWith('profile-photos/', $path);
        $this->assertStringEndsNotWith('.jpg', $path);
        $this->assertSame('not a picture', Storage::disk('public')->get($path));
    }

    public function test_a_picture_too_big_to_decode_is_kept_as_uploaded(): void
    {
        $image = imagecreatetruecolor(1, 1);
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        $huge = substr($png, 0, 16).pack('N', 100000).pack('N', 100000).substr($png, 24);
        $user = User::factory()->create();

        $this->photos()->store($user, UploadedFile::fake()->createWithContent('huge.png', $huge));

        $this->assertSame($huge, Storage::disk('public')->get($user->fresh()->profile_photo_path));
    }

    public function test_exactly_one_megabyte_that_cannot_be_re_encoded_is_still_kept(): void
    {
        $user = User::factory()->create();

        $this->photos()->store($user, UploadedFile::fake()->create('edge.bin', 1024));

        $this->assertNotNull($user->fresh()->profile_photo_path);
    }

    public function test_over_one_megabyte_that_cannot_be_re_encoded_is_refused_with_its_message(): void
    {
        $user = User::factory()->create();

        $message = $this->refusalOf(fn () => $this->photos()->store($user, UploadedFile::fake()->create('big.bin', 1025)));

        $this->assertSame('That picture is too large to process. Choose a smaller one.', $message);
        $this->assertNull($user->fresh()->profile_photo_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_a_save_that_fails_is_refused_with_its_message_and_the_old_picture_stays(): void
    {
        $user = User::factory()->create(['profile_photo_path' => 'profile-photos/old.jpg']);
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('put')->once()->andReturn(false);
        $disk->shouldNotReceive('delete');
        Storage::shouldReceive('disk')->with('public')->andReturn($disk);

        $message = $this->refusalOf(fn () => $this->photos()->store($user, UploadedFile::fake()->image('me.jpg', 100, 100)));

        $this->assertSame('Your picture could not be saved. Try again.', $message);
        $this->assertSame('profile-photos/old.jpg', $user->fresh()->profile_photo_path);
    }

    public function test_the_previous_picture_is_removed_once_the_new_one_is_saved(): void
    {
        Storage::disk('public')->put('profile-photos/old.jpg', 'old');
        Storage::disk('public')->put('profile-photos/other.jpg', 'other');
        $user = User::factory()->create(['profile_photo_path' => 'profile-photos/old.jpg']);

        $this->photos()->store($user, UploadedFile::fake()->image('me.jpg', 100, 100));

        Storage::disk('public')->assertMissing('profile-photos/old.jpg');
        Storage::disk('public')->assertExists('profile-photos/other.jpg');
        Storage::disk('public')->assertExists($user->fresh()->profile_photo_path);
    }

    public function test_the_disk_is_read_from_the_jetstream_config(): void
    {
        Storage::fake('photos');
        config(['jetstream.profile_photo_disk' => 'photos']);
        $user = User::factory()->create();

        $this->photos()->store($user, UploadedFile::fake()->image('me.jpg', 100, 100));

        Storage::disk('photos')->assertExists($user->fresh()->profile_photo_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}
