<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\LiveClass;
use App\Models\LiveListener;
use App\Services\Live\LiveListenerService;
use App\Services\Settings\SettingService;
use App\Services\Students\StudentActing;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Who is in a live audio class, removing someone, and the ustaz's countdown (owner 2026-12-29). */
class LiveListenerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-01-02 12:00'));
        Http::preventStrayRequests();
        app(SettingService::class)->set(['rtc_app_id' => str_repeat('a', 32), 'rtc_app_secret' => 'secret']);
        Http::fake(['rtc.live.cloudflare.com/*' => fn (Request $r) => match (true) {
            str_ends_with($r->url(), '/sessions/new') => Http::response(['sessionId' => 'listener-session'], 201),
            str_ends_with($r->url(), '/tracks/new') => Http::response(['tracks' => [['mid' => '0']], 'sessionDescription' => ['sdp' => 'offer']]),
            default => Http::response(['tracks' => [['mid' => '0']]]),
        }]);
    }

    private function live(array $attributes = []): LiveClass
    {
        $class = LiveClass::query()->create($attributes + [
            'audience' => 'students', 'title' => 'অডিও ক্লাস', 'mode' => 'audio', 'starts_at' => '2027-01-02 12:00', 'ends_at' => '2027-01-02 13:00', 'send_email' => false,
        ]);
        $class->forceFill(['broadcast_session' => 'ustaz-session', 'broadcast_seen_at' => now()->addMinutes(30)])->save();

        return $class->fresh();
    }

    private function ask(LiveClass $class, ?int $on = null): array
    {
        return $this->getJson(route('live.status', ['liveClass' => $class] + ($on === null ? [] : ['on' => $on])))->assertOk()->json();
    }

    private function people(LiveClass $class): array
    {
        return $this->actingAs($this->makeAdmin())->getJson(route('admin.live-classes.listeners', $class))->assertOk()->json();
    }

    public function test_the_ustaz_sees_who_is_in_the_class_and_who_has_left(): void
    {
        $class = $this->live();
        $amina = $this->makeStudent(['name' => 'আমিনা', 'roll' => '7701', 'gender' => 'female', 'phone' => '01711112222']);
        $zayd = $this->makeStudent(['name' => 'যায়েদ', 'roll' => '7702']);
        $this->actingAs($zayd)->getJson(route('live.status', $class))->assertOk();   // an old page that says nothing is not listed
        $this->assertSame([], $this->people($class)['here']);

        $this->actingAs($zayd);
        $this->ask($class, 0);
        $this->actingAs($amina);
        $this->ask($class, 1);
        $this->ask($class, 1);
        $response = $this->people($class);
        $this->assertSame([['আমিনা', '৭৭০১', true], ['যায়েদ', '৭৭০২', false]], array_map(fn ($p) => [$p['name'], $p['roll'], $p['listening']], $response['here']));
        $this->assertStringNotContainsString('01711112222', json_encode($response));

        $this->actingAs($amina)->deleteJson(route('live.leave', $class))->assertNoContent();
        $this->assertSame(['যায়েদ'], array_column($this->people($class)['here'], 'name'));
        $this->travel(LiveListenerService::HERE_SECONDS + 1)->seconds();
        $this->assertSame([], $this->people($class)['here']);
    }

    public function test_a_removed_student_is_cut_off_and_stays_out_until_let_back_in(): void
    {
        $class = $this->live();
        $student = $this->makeStudent();
        $offer = $this->actingAs($student)->postJson(route('live.listen', $class))->assertOk()->json();
        $this->assertSame(['sdp', 'ticket', 'rev'], array_keys($offer));
        $row = LiveListener::query()->sole();

        $admin = $this->makeAdmin();
        $this->actingAs($admin)->putJson(route('admin.live-classes.listeners.update', [$class, $row]), ['removed' => true])
            ->assertOk()->assertJsonCount(0, 'here')->assertJsonCount(1, 'removed')->assertJsonMissing(['listener-session']);
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/sessions/listener-session/tracks/close') && $r['tracks'] === [['mid' => '0']] && $r['force'] === true);
        $this->assertSame(1, AuditLog::query()->where('action', 'live_class.listener_removed')->count());

        $this->actingAs($student);
        $this->assertSame(['state' => 'removed', 'on_air' => false, 'rev' => null], $this->ask($class, 1));
        $this->assertSame('removed', $this->ask($class)['state']);
        $this->postJson(route('live.listen', $class))->assertForbidden()->assertJson(['reason' => 'removed']);
        $this->putJson(route('live.answer', $class), ['ticket' => $offer['ticket'], 'sdp' => 'x'])->assertForbidden();
        $this->postJson(route('live.comments.store', $class), ['body' => 'কথা'])->assertStatus(409)->assertJson(['reason' => 'removed']);

        $this->actingAs($admin)->putJson(route('admin.live-classes.listeners.update', [$class, $row]), ['removed' => false])->assertOk()->assertJsonCount(0, 'removed');
        $this->actingAs($student);
        $this->assertSame('open', $this->ask($class, 0)['state']);
        $this->postJson(route('live.listen', $class))->assertOk();
    }

    public function test_a_guest_has_no_name_but_can_be_removed_and_staff_cannot(): void
    {
        $class = $this->live(['audience' => 'public']);
        $cookie = config('session.cookie');
        $guest = str_repeat('g', 40);
        $this->withCredentials()->withCookie($cookie, $guest);
        $this->ask($class, 1);
        $row = LiveListener::query()->sole();
        $this->assertNull($row->user_id);
        $this->assertStringNotContainsString($guest, $row->who);
        $admin = $this->makeAdmin();
        $this->actingAs($admin);
        $this->ask($class, 1);
        $here = $this->people($class)['here'];
        $this->assertEqualsCanonicalizing(['অতিথি ১', $admin->display_name], array_column($here, 'name'));
        $staff = LiveListener::query()->where('user_id', $admin->id)->sole();
        $this->putJson(route('admin.live-classes.listeners.update', [$class, $staff]), ['removed' => true])->assertStatus(422);
        $this->putJson(route('admin.live-classes.listeners.update', [$class, $row]), ['removed' => true])->assertOk();
        auth()->logout();
        $this->withCredentials()->withCookie($cookie, $guest);
        $this->assertSame('removed', $this->ask($class, 1)['state']);
    }

    public function test_only_staff_see_the_list_and_only_of_their_own_class(): void
    {
        $class = $this->live();
        $other = $this->live();
        $student = $this->makeStudent();
        $this->getJson(route('admin.live-classes.listeners', $class))->assertUnauthorized();
        $this->actingAs($student);
        $this->ask($class, 1);
        $row = LiveListener::query()->sole();
        $this->getJson(route('admin.live-classes.listeners', $class))->assertForbidden();
        $this->putJson(route('admin.live-classes.listeners.update', [$class, $row]), ['removed' => true])->assertForbidden();
        $this->actingAs($this->makeAdmin())->putJson(route('admin.live-classes.listeners.update', [$other, $row]), ['removed' => true])->assertNotFound();
    }

    public function test_staff_in_a_students_panel_do_not_mark_the_student_present(): void
    {
        $class = $this->live();
        $student = $this->makeStudent();
        $staff = $this->makeSuperAdmin();
        foreach ([StudentActing::VIEW, StudentActing::EDIT] as $mode) {
            $this->actingAs($staff)->post(route('admin.students.as', [$student, $mode]));
            $this->assertSame('open', $this->ask($class, 1)['state']);
            $this->postJson(route('live.listen', $class))->assertOk();
            $this->post(route('acting.stop'));
        }
        $this->assertSame(0, LiveListener::query()->count());
    }

    public function test_the_list_goes_a_day_after_the_class(): void
    {
        $class = $this->live();
        $this->actingAs($this->makeStudent());
        $this->ask($class, 1);
        $service = app(LiveListenerService::class);
        $this->assertSame(0, $service->prune());
        $class->forceFill(['ended_at' => now()])->save();
        $this->travel(25)->hours();
        $this->assertSame(1, $service->prune());
    }

    public function test_the_ustaz_has_the_countdown_too_and_the_student_hears_without_a_button(): void
    {
        $class = $this->live(['starts_at' => '2027-01-02 12:05']);
        $class->forceFill(['broadcast_seen_at' => null])->save();
        $this->actingAs($this->makeAdmin());
        $this->get(route('admin.live-classes.studio', $class))->assertOk()->assertSee('liveCountdown(', false)->assertSee('livePeople(', false)
            ->assertSee('ক্লাস শুরুর সময় হয়েছে, এখনই লাইভে যান')->assertSee('live-wave', false);
        $this->get(route('admin.live-classes.index'))->assertOk()->assertSee('liveCountdown(', false);
        $this->actingAs($this->makeStudent())->get(route('student.live.show', $class))->assertOk()->assertSee('live-wave', false)->assertSee('liveAudio(', false);
    }
}
