<?php

namespace Tests\Feature;

use App\Services\Backup\BackupService;
use App\Services\Media\AudioBucket;
use App\Services\Settings\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\FakeAudioBucket;
use Tests\TestCase;

/** Daily encrypted database backup to R2. */
class BackupTest extends TestCase
{
    use RefreshDatabase;

    private FakeAudioBucket $bucket;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bucket = new FakeAudioBucket;
        $this->app->instance(AudioBucket::class, $this->bucket);
        app(SettingService::class)->set([
            'r2_account_id' => str_repeat('a', 32), 'r2_access_key_id' => 'AKEY', 'r2_secret_access_key' => 'secret', 'r2_bucket' => 'b',
        ]);
    }

    public function test_a_backup_is_encrypted_and_decrypts_back_to_the_whole_database(): void
    {
        $student = $this->makeStudent(['name' => 'ব্যাকআপ পরীক্ষা শিক্ষার্থী']);

        $this->artisan('backup:run')->assertSuccessful();

        $this->assertCount(1, $this->bucket->files);
        $key = array_key_first($this->bucket->files);
        $this->assertStringStartsWith('backups/db-', $key);
        $this->assertMatchesRegularExpression('#^backups/db-\d{4}-\d{2}-\d{2}-\d{6}-[a-z0-9]{20}\.sql\.gz\.enc$#', $key);
        $this->assertStringNotContainsString('ব্যাকআপ পরীক্ষা', $this->bucket->files[$key]);   // encrypted at rest

        $path = app(BackupService::class)->decryptToFile($key);
        $sql = gzdecode((string) file_get_contents($path));
        @unlink($path);
        $this->assertStringContainsString('CREATE TABLE `users`', $sql);
        $this->assertStringContainsString('ব্যাকআপ পরীক্ষা শিক্ষার্থী', $sql);
        $this->assertStringContainsString('SET FOREIGN_KEY_CHECKS=0', $sql);
        $this->assertNotSame('', app(SettingService::class)->get('backup_last_at'));
    }

    public function test_backups_older_than_30_days_are_removed_but_never_the_newest(): void
    {
        $this->bucket->objects['backups/db-old.sql.gz.enc'] = 10;
        $this->bucket->modified['backups/db-old.sql.gz.enc'] = new \DateTimeImmutable('-40 days');
        $this->bucket->objects['backups/db-recent.sql.gz.enc'] = 10;
        $this->bucket->modified['backups/db-recent.sql.gz.enc'] = new \DateTimeImmutable('-5 days');
        $this->bucket->objects['lessons/audio.mp3'] = 10;   // lesson audio is never touched
        $this->bucket->modified['lessons/audio.mp3'] = new \DateTimeImmutable('-400 days');

        app(BackupService::class)->run();

        $this->assertSame(['backups/db-old.sql.gz.enc'], $this->bucket->deleted);
        $this->assertArrayHasKey('lessons/audio.mp3', $this->bucket->objects);
    }

    public function test_a_failure_alerts_super_admins_once(): void
    {
        Mail::fake();
        $super = $this->makeSuperAdmin();
        app(SettingService::class)->set(['r2_bucket' => '']);   // not configured

        $this->assertNull(app(BackupService::class)->run());
        $this->assertNull(app(BackupService::class)->run());

        $this->assertSame(1, DB::table('app_notifications')->where('user_id', $super->id)->where('type', 'backup_failed')->count());
    }

    public function test_only_super_admins_reach_backups_and_downloads_are_limited_to_backup_keys(): void
    {
        $this->actingAs($this->makeAdmin())->get(route('admin.backups.index'))->assertForbidden();

        $super = $this->makeSuperAdmin();
        $this->actingAs($super)->post(route('admin.backups.store'))->assertSessionHas('success');
        $this->actingAs($super)->get(route('admin.backups.index'))->assertOk()->assertSee(__('backups.download'));
        $key = array_key_first($this->bucket->files);
        $res = $this->actingAs($super)->get(route('admin.backups.download', ['key' => $key]))->assertOk();
        $this->assertMatchesRegularExpression('/filename="?db-\d{4}-\d{2}-\d{2}-\d{6}\.sql\.gz"?/', (string) $res->headers->get('content-disposition'));
        $this->actingAs($super)->get(route('admin.backups.download', ['key' => 'lessons/audio.mp3']))->assertNotFound();
    }
}
