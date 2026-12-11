<?php

namespace Tests\Feature;

use App\Services\Notifications\NotificationService;
use App\Services\Push\PrayerReminderService;
use App\Services\Calendar\PrayerTimeService;
use App\Services\Settings\SettingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Phone app + push notifications, prayer reminders, and the super admin's feature switches. */
class PushAndFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private array $sub = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc123', 'keys' => ['p256dh' => 'BPublicKeyExample', 'auth' => 'authSecret']];

    public function test_a_subscribed_student_gets_every_bell_notification_queued_as_a_push(): void
    {
        $student = $this->makeStudent();
        $this->actingAs($student)->postJson(route('push.subscribe'), $this->sub)->assertOk();
        $this->assertSame(1, DB::table('push_subscriptions')->where('user_id', $student->id)->count());

        app(NotificationService::class)->notify($student, 'test', 'ফলাফল প্রকাশিত', 'সীরাত-০১', route('student.results.index'));
        $row = DB::table('push_outbox')->sole();
        $this->assertSame('ফলাফল প্রকাশিত', $row->title);
        $this->assertStringContainsString('/notifications/', $row->url);

        // Someone without a subscription: bell only.
        app(NotificationService::class)->notify($this->makeStudent(), 'test', 'x', null, '/');
        $this->assertSame(1, DB::table('push_outbox')->count());

        $this->actingAs($student)->postJson(route('push.unsubscribe'), ['endpoint' => $this->sub['endpoint']])->assertOk();
        $this->assertSame(0, DB::table('push_subscriptions')->count());
    }

    public function test_prayer_reminders_go_once_at_the_start_of_each_prayer_to_students_who_asked(): void
    {
        $on = $this->makeStudent(['prayer_reminders' => true]);
        $off = $this->makeStudent();
        foreach ([$on, $off] as $i => $s) {
            DB::table('push_subscriptions')->insert(['user_id' => $s->id, 'endpoint_hash' => hash('sha256', 'e'.$i), 'endpoint' => 'https://push.test/'.$i, 'public_key' => 'k', 'auth_token' => 'a', 'created_at' => now()]);
        }
        $asr = app(PrayerTimeService::class)->timesFor(CarbonImmutable::parse('2026-12-08 12:00', 'Asia/Dhaka'))['asr'];

        $this->assertSame(1, app(PrayerReminderService::class)->run($asr->addMinute()));
        $this->assertSame(0, app(PrayerReminderService::class)->run($asr->addMinutes(2)));   // once
        $this->assertSame(0, app(PrayerReminderService::class)->run($asr->subMinutes(5)));   // not before
        $this->assertSame($on->id, (int) DB::table('push_outbox')->value('user_id'));

        $this->actingAs($off)->postJson(route('push.prayer'), ['on' => true])->assertJson(['on' => true]);
        $this->assertTrue((bool) $off->fresh()->prayer_reminders);
    }

    public function test_the_app_manifest_and_service_worker_are_linked_with_the_logo_icons(): void
    {
        $html = $this->get(route('home'))->assertOk()->getContent();
        $this->assertStringContainsString('manifest.webmanifest', $html);
        $this->assertStringContainsString('apple-touch-icon.png', $html);
        $this->assertFileExists(public_path('icons/maskable-512.png'));
        $manifest = $this->get(route('manifest'))->assertOk()->json();
        $this->assertSame('standalone', $manifest['display']);
        // the icons follow the chosen logo (owner 2026-12-10), and every listed file exists
        foreach ($manifest['icons'] as $icon) {
            $this->assertStringContainsString('/images/logos/emblem/', $icon['src']);
            $this->assertFileExists(public_path(parse_url($icon['src'], PHP_URL_PATH)));
        }
    }

    public function test_switching_a_feature_off_hides_it_everywhere(): void
    {
        $super = $this->makeSuperAdmin();
        $this->actingAs($super)->get(route('admin.features.edit'))->assertOk()->assertSee(__('features.certificates'));

        $this->actingAs($super)->put(route('admin.features.update'), ['features' => ['push' => '1']])->assertSessionHas('success');
        $s = app(SettingService::class);
        $this->assertFalse((bool) $s->get('feature_pwa'));
        $this->assertFalse((bool) $s->get('feature_announcements'));
        $this->assertTrue((bool) $s->get('feature_push'));

        $this->assertStringNotContainsString('manifest.webmanifest', $this->get(route('home'))->getContent());
        $this->actingAs($this->makeStudent())->get(route('student.announcements.index'))->assertNotFound();
        $this->actingAs($this->makeAdmin())->get(route('admin.features.edit'))->assertForbidden();
    }
}
