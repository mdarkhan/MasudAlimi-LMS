<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\PaymentAccount;
use App\Services\Media\AudioBucket;
use App\Services\Media\UploadMirror;
use App\Services\Settings\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeAudioBucket;
use Tests\TestCase;

/** A deploy empties the uploads folder on the live server: every uploaded picture must come back by itself. */
class LastingUploadsTest extends TestCase
{
    use RefreshDatabase;

    private FakeAudioBucket $bucket;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bucket = new FakeAudioBucket;
        $this->app->instance(AudioBucket::class, $this->bucket);
        $this->root = storage_path('framework/testing/lasting-uploads-'.getmypid());
        config(['filesystems.disks.public.root' => $this->root, 'filesystems.disks.public.mirror' => true]);
        Storage::forgetDisk('public');
        app(SettingService::class)->set([
            'r2_account_id' => 'acc', 'r2_access_key_id' => 'key', 'r2_secret_access_key' => 'secret', 'r2_bucket' => 'b',
        ], null);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        Storage::forgetDisk('public');
        parent::tearDown();
    }

    private function deploy(): void
    {
        File::deleteDirectory($this->root);
        clearstatcache();
    }

    public function test_an_uploaded_picture_is_shown_again_after_a_deploy(): void
    {
        $path = UploadedFile::fake()->image('qr.png')->store('payments', 'public');
        $bytes = file_get_contents($this->root.'/'.$path);
        $this->assertSame($bytes, $this->bucket->files['uploads/'.$path]);

        $this->deploy();

        $response = $this->get('/storage/'.$path)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringContainsString('immutable', $response->headers->get('Cache-Control'));
        $this->assertSame([], $response->headers->getCookies());
        $this->assertSame($bytes, file_get_contents($this->root.'/'.$path));
        $this->assertCount(1, File::allFiles($this->root), 'no half-written file is left behind');
    }

    public function test_the_app_itself_also_finds_a_wiped_file(): void
    {
        Storage::disk('public')->put('courses/a.webp', 'picture');
        $this->deploy();
        $this->assertTrue(Storage::disk('public')->exists('courses/a.webp'));
        $this->deploy();
        $this->assertSame('picture', Storage::disk('public')->get('courses/a.webp'));
    }

    public function test_deleting_an_upload_deletes_its_copy_even_after_a_deploy(): void
    {
        Storage::disk('public')->put('courses/a.webp', 'picture');
        $this->deploy();
        Storage::disk('public')->delete('courses/a.webp');

        $this->assertSame([], $this->bucket->objects);
        $this->get('/storage/courses/a.webp')->assertNotFound();
    }

    public function test_other_objects_in_the_bucket_are_never_served(): void
    {
        foreach (['backups/db.sql.gz.enc', 'uploads/secret.txt', 'uploads/x.png'] as $key) {
            $this->bucket->files[$key] = 'x';
            $this->bucket->objects[$key] = 1;
        }
        foreach (['backups/db.sql.gz.enc', '../backups/db.sql.gz.enc', 'a/..%2f..%2fbackups/db.png', 'secret.txt', 'x.png', 'payments/none.png'] as $path) {
            $this->get('/storage/'.$path)->assertNotFound();
        }
        $this->assertFalse(UploadMirror::accepts("a/b.png\n"));
    }

    public function test_an_upload_still_works_while_the_bucket_is_down_and_is_copied_later(): void
    {
        $this->app->instance(AudioBucket::class, new class extends FakeAudioBucket
        {
            public function putFile(string $key, string $localPath, string $contentType): void
            {
                throw new \RuntimeException('down');
            }
        });
        $this->assertTrue(Storage::disk('public')->put('zakat/sign.png', 'ink'));

        $this->app->instance(AudioBucket::class, $this->bucket);
        $this->artisan('uploads:sync')->assertSuccessful();
        $this->assertSame('ink', $this->bucket->files['uploads/zakat/sign.png']);
    }

    public function test_sync_does_not_list_the_bucket_again_while_nothing_changed_here(): void
    {
        $bucket = new class extends FakeAudioBucket
        {
            public int $lists = 0;

            public function list(string $prefix): array
            {
                $this->lists++;

                return parent::list($prefix);
            }
        };
        $this->app->instance(AudioBucket::class, $bucket);
        Storage::disk('public')->put('courses/a.webp', 'picture');

        $this->artisan('uploads:sync')->assertSuccessful();
        $this->artisan('uploads:sync')->assertSuccessful();
        $this->assertSame(1, $bucket->lists);

        Storage::disk('public')->put('courses/b.webp', 'another');
        $this->artisan('uploads:sync')->assertSuccessful();
        $this->assertSame(2, $bucket->lists);
    }

    public function test_a_copy_that_fails_during_sync_is_tried_again_next_time(): void
    {
        Storage::disk('public')->put('courses/a.webp', 'picture');
        unset($this->bucket->files['uploads/courses/a.webp'], $this->bucket->objects['uploads/courses/a.webp']);

        $this->app->instance(AudioBucket::class, new class extends FakeAudioBucket
        {
            public function putFile(string $key, string $localPath, string $contentType): void
            {
                throw new \RuntimeException('down');
            }
        });
        $this->artisan('uploads:sync')->assertSuccessful();

        $this->app->instance(AudioBucket::class, $this->bucket);
        $this->artisan('uploads:sync')->assertSuccessful();
        $this->assertSame('picture', $this->bucket->files['uploads/courses/a.webp']);
    }

    public function test_a_laptop_copy_never_touches_the_bucket(): void
    {
        $this->bucket->objects['uploads/courses/live.webp'] = 4;
        config(['filesystems.disks.public.mirror' => false]);
        Storage::disk('public')->put('courses/a.webp', 'picture');
        Storage::disk('public')->delete('courses/live.webp');
        $this->artisan('uploads:sync')->assertSuccessful();

        $this->assertSame(['uploads/courses/live.webp' => 4], $this->bucket->objects);
    }

    public function test_the_wiped_live_pictures_are_put_back_only_where_they_are_used(): void
    {
        $cover = 'courses/xktdTkfBieNZ5wvxA0IKfiMwHZSkMMB5L1vTmPQb.webp';
        $course = Course::query()->create(['title' => 'সূরা নূর', 'slug' => 'surah-nur', 'is_published' => true, 'sort_order' => 1]);
        $course->forceFill(['cover_path' => $cover])->save();
        PaymentAccount::query()->create(['kind' => 'bangla_qr', 'label' => 'QR', 'is_active' => true, 'sort_order' => 1])
            ->forceFill(['qr_path' => 'payments/bangla-qr-ajka-shop.webp'])->save();

        (require database_path('migrations/2026_12_25_000900_restore_lost_uploads.php'))->restore();

        $this->assertFileEquals(database_path('data/covers/surah-nur.webp'), $this->root.'/'.$cover);
        $this->assertFileEquals(database_path('data/payments/bangla-qr-ajka-shop.webp'), $this->root.'/payments/bangla-qr-ajka-shop.webp');
        $this->assertFileDoesNotExist($this->root.'/payments/bkash-bangla-qr-3399.webp');
        $this->assertArrayHasKey('uploads/'.$cover, $this->bucket->objects);
    }
}
