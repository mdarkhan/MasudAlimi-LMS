<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\LiveClass;
use App\Models\LiveComment;
use App\Services\Settings\SettingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Comments beside a live class (owner 2026-12-27). */
class LiveCommentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-01-02 12:00'));
        Mail::fake();
    }

    private function live(array $attributes = []): LiveClass
    {
        return LiveClass::query()->create($attributes + [
            'audience' => 'students', 'title' => 'অডিও ক্লাস', 'mode' => 'audio', 'starts_at' => '2027-01-02 12:00', 'ends_at' => '2027-01-02 13:00', 'send_email' => false,
        ])->fresh();
    }

    private function say(LiveClass $class, string $body, ?int $to = null)
    {
        return $this->postJson(route('live.comments.store', $class), ['body' => $body, 'to' => $to]);
    }

    private function feed(LiveClass $class, int $after = 0): array
    {
        return $this->getJson(route('live.comments.index', ['liveClass' => $class, 'after' => $after]))->assertOk()->json();
    }

    public function test_a_student_asks_the_ustaz_answers_and_others_like(): void
    {
        $class = $this->live();
        $amina = $this->makeStudent(['name' => 'আমিনা খাতুন', 'name_en' => 'Amina Khatun', 'roll' => '7701', 'gender' => 'female', 'email' => 'amina@example.test', 'phone' => '01711112222']);
        $this->actingAs($amina);
        $id = $this->say($class, "ওযুর নিয়ত কখন করব?\n\n\n\n<b>জানাবেন</b>")->assertCreated()->json('comment.id');

        $text = $this->getJson(route('live.comments.index', $class))->assertOk()->getContent();
        foreach (['7701', 'amina@example.test', '01711112222'] as $private) {
            $this->assertStringNotContainsString($private, $text);
        }
        $this->assertSame(["ওযুর নিয়ত কখন করব?\n\n<b>জানাবেন</b>", 'আমিনা খাতুন', 'female', false, true, 0],
            array_values(array_intersect_key($this->feed($class)['comments'][0], array_flip(['body', 'name', 'gender', 'mine', 'staff', 'likes']))));

        $other = $this->makeStudent();
        $this->actingAs($other);
        $seen = $this->feed($class)['rev'];
        $this->assertSame([], $this->feed($class, $seen)['comments']);
        foreach ([true, true] as $liked) {   // twice is still one like
            $this->putJson(route('live.comments.like', $id), ['liked' => $liked])->assertOk();
        }
        $changed = $this->feed($class, $seen);
        $this->assertSame([[1, true]], array_map(fn ($c) => [$c['likes'], $c['liked']], $changed['comments']));

        // The ustaz's reply answers it; a student's reply to that reply stays in the same thread.
        $this->actingAs($this->makeAdmin(['name' => 'উস্তায']));
        $reply = $this->say($class, 'ওযুর শুরুতে।', $id)->assertCreated()->json('comment');
        $this->assertSame([true, $id], [$reply['staff'], $reply['parent']]);
        $this->actingAs($other);
        $this->say($class, 'জাযাকাল্লাহ', $reply['id'])->assertCreated()->assertJsonPath('comment.parent', $id)->assertJsonPath('comment.staff', false);
        $this->assertTrue($this->feed($class, $changed['rev'])['comments'][0]['answered']);
        $this->putJson(route('live.comments.like', $id), ['liked' => false])->assertOk();
        $this->assertSame(0, $this->feed($class)['comments'][0]['likes']);
    }

    public function test_only_those_the_class_is_for_may_read_and_only_accounts_may_write(): void
    {
        $course = Course::factory()->create(['registration' => Course::REGISTRATION_OPEN, 'fee' => 500]);
        $class = $this->live(['audience' => 'course', 'course_id' => $course->id]);
        $this->getJson(route('live.comments.index', $class))->assertNotFound();
        $this->say($class, 'ক')->assertUnauthorized();
        $this->actingAs($this->makeStudent());
        $this->getJson(route('live.comments.index', $class))->assertNotFound();
        $this->say($class, 'ক')->assertNotFound();

        $public = $this->live(['audience' => 'public']);
        $id = $this->say($public, 'আসসালামু আলাইকুম')->assertCreated()->json('comment.id');
        auth()->logout();
        $this->assertSame([false, false], [$this->feed($public)['comments'][0]['mine'], $this->feed($public)['comments'][0]['liked']]);
        $this->say($public, 'ক')->assertUnauthorized();
        $this->putJson(route('live.comments.like', $id), ['liked' => true])->assertUnauthorized();
        $this->get(route('live.show', $public))->assertOk()->assertSee(__('live.c_login'));
    }

    public function test_when_comments_can_be_written(): void
    {
        $this->actingAs($this->makeStudent());
        $this->say($this->live(['starts_at' => '2027-01-02 15:00', 'ends_at' => '2027-01-02 16:00']), 'ক')->assertStatus(409)->assertJsonPath('reason', 'closed');
        $this->say($this->live(['mode' => 'link', 'url' => 'https://meet.google.com/abc-defg-hij']), 'ক')->assertNotFound();   // Meet has its own chat
        $video = $this->live(['mode' => 'link', 'url' => 'https://www.youtube.com/live/dQw4w9WgXcQ']);
        $this->say($video, 'ভিডিও')->assertCreated();
        foreach (['', '   ', str_repeat('ক', LiveComment::MAX_LENGTH + 1)] as $bad) {
            $this->say($video, $bad)->assertUnprocessable();
        }
        $class = $this->live();
        $id = $this->say($class, 'ক')->assertCreated()->json('comment.id');
        $this->say($video, 'অন্য ক্লাসের কমেন্টে', $id)->assertStatus(409)->assertJsonPath('reason', 'gone');

        // Over: still readable, nothing new.
        $this->travelTo(CarbonImmutable::parse('2027-01-02 18:00'));
        $this->say($class, 'খ')->assertStatus(409);
        $this->putJson(route('live.comments.like', $id), ['liked' => true])->assertStatus(409);
        $this->assertSame([false, 1], [$this->feed($class)['open'], count($this->feed($class)['comments'])]);

        app(SettingService::class)->set(['feature_live_comments' => false]);
        $this->getJson(route('live.comments.index', $class))->assertNotFound();
        $this->assertFalse($class->fresh()->showsComments());
    }

    public function test_removing_and_switching_off(): void
    {
        $class = $this->live();
        $one = $this->makeStudent();
        $two = $this->makeStudent();
        $id = $this->actingAs($one)->say($class, 'গোপন কথা')->json('comment.id');
        $reply = $this->actingAs($two)->say($class, 'উত্তর', $id)->json('comment.id');
        $this->deleteJson(route('live.comments.destroy', $id))->assertForbidden();
        $this->putJson(route('live.comments.answered', $id), ['answered' => true])->assertForbidden();
        $this->putJson(route('live.comments.switch', $class), ['on' => false])->assertForbidden();
        $rev = $this->feed($class)['rev'];

        $this->actingAs($this->makeAdmin());
        $this->putJson(route('live.comments.answered', $id), ['answered' => true])->assertOk();
        $this->deleteJson(route('live.comments.destroy', $id))->assertOk();
        // An open page is told to drop it and its reply; the words are gone everywhere, the audit log included.
        $this->assertSame([['id' => $id, 'parent' => null, 'removed' => true], ['id' => $reply, 'parent' => $id, 'removed' => true]], $this->feed($class, $rev)['comments']);
        $this->assertSame([], $this->feed($class)['comments']);
        $this->assertSame(['', ''], LiveComment::query()->pluck('body')->all());
        $log = AuditLog::query()->where('action', 'live_class.comment_removed')->sole();
        $this->assertStringNotContainsString('গোপন', json_encode($log->toArray(), JSON_UNESCAPED_UNICODE));

        $this->putJson(route('live.comments.switch', $class), ['on' => false])->assertOk();
        $this->say($class, 'ঘোষণা')->assertCreated();
        $this->actingAs($one);
        $this->assertFalse($this->feed($class)['on']);
        $this->say($class, 'ক')->assertStatus(409)->assertJsonPath('reason', 'off');
        $this->assertDatabaseHas('audit_logs', ['action' => 'live_class.comments_switched']);

        // One's own can be taken back, without an audit row.
        $this->actingAs($this->makeAdmin())->putJson(route('live.comments.switch', $class), ['on' => true])->assertOk();
        $own = $this->actingAs($one)->say($class, 'ভুল')->json('comment.id');
        $this->deleteJson(route('live.comments.destroy', $own))->assertOk();
        $this->assertSame(1, AuditLog::query()->where('action', 'live_class.comment_removed')->count());
    }

    public function test_a_student_may_hide_their_name_while_staff_allow_it(): void
    {
        $class = $this->live();
        $amina = $this->makeStudent(['name' => 'আমিনা খাতুন', 'name_en' => 'Amina Khatun', 'gender' => 'female']);
        $hide = fn () => $this->postJson(route('live.comments.store', $class), ['body' => 'ব্যক্তিগত প্রশ্ন', 'anonymous' => true]);
        $this->actingAs($amina)->get(route('student.live.show', $class))->assertOk()->assertSee(__('live.c_hidden'));
        $id = $hide()->assertCreated()->assertJsonPath('comment.mine', true)->json('comment.id');

        // Nobody learns who it was: not another student, not staff, not the audit log.
        foreach ([$this->makeStudent(), $this->makeSuperAdmin()] as $viewer) {
            $this->actingAs($viewer);
            $seen = $this->feed($class)['comments'][0];
            $this->assertSame([__('live.c_anonymous'), null, true, false], [$seen['name'], $seen['gender'], $seen['anonymous'], $seen['mine']]);
        }
        // Not even staff who enter her panel (StudentActing).
        $this->post(route('admin.students.as', [$amina, 'view']))->assertRedirect(route('student.dashboard'));
        $this->assertFalse($this->feed($class)['comments'][0]['mine']);
        $this->post(route('acting.stop'));
        $this->postJson(route('live.comments.store', $class), ['body' => 'উত্তর', 'anonymous' => true])->assertCreated()->assertJsonPath('comment.anonymous', false);
        $this->deleteJson(route('live.comments.destroy', $id))->assertOk();
        $log = AuditLog::query()->where('action', 'live_class.comment_removed')->sole();
        $this->assertStringNotContainsString('student_id', json_encode($log->toArray()));

        // The switch, on the staff list. An anonymous comment is then refused, never posted under the name.
        $kept = $this->actingAs($amina)->postJson(route('live.comments.store', $class), ['body' => 'আগের', 'anonymous' => true])->json('comment.id');
        $this->put(route('admin.live-classes.anonymous'), ['on' => 0])->assertForbidden();
        $this->actingAs($this->makeAdmin())->get(route('admin.live-classes.index'))->assertOk()->assertSee(__('live.c_anonymous_setting'));
        $this->put(route('admin.live-classes.anonymous'), ['on' => 0])->assertSessionHas('success');
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.live_anonymous_updated']);
        $count = LiveComment::query()->count();
        $this->actingAs($amina);
        $hide()->assertStatus(409)->assertJsonPath('reason', 'named');
        $this->assertSame($count, LiveComment::query()->count());
        $this->assertFalse($this->feed($class)['anonymous']);
        $this->assertTrue(collect($this->feed($class)['comments'])->firstWhere('id', $kept)['anonymous']);
        $this->say($class, 'নিজের নামে')->assertCreated()->assertJsonPath('comment.name', 'আমিনা খাতুন');
    }

    public function test_a_reply_remembers_which_reply_it_answers(): void
    {
        $class = $this->live();
        $this->actingAs($this->makeStudent());
        $top = $this->say($class, 'প্রশ্ন')->json('comment.id');
        $first = $this->say($class, 'রিপ্লাই', $top)->assertJsonPath('comment.to', null)->json('comment.id');
        $deep = $this->say($class, 'রিপ্লাইয়ের রিপ্লাই', $first)->assertJsonPath('comment.parent', $top)->assertJsonPath('comment.to', $first)->json('comment.id');
        // Removing the reply in between keeps what others answered; removing the first comment takes the whole thread.
        $this->deleteJson(route('live.comments.destroy', $first))->assertOk();
        $this->assertSame([$top, $deep], array_column($this->feed($class)['comments'], 'id'));
        $this->deleteJson(route('live.comments.destroy', $top))->assertOk();
        $this->assertSame([], $this->feed($class)['comments']);
    }

    public function test_comments_are_cleared_by_hand_or_after_the_days_staff_chose(): void
    {
        $class = $this->live();
        $always = $this->live(['starts_at' => '2027-01-02 11:55']);
        $student = $this->makeStudent();
        $this->actingAs($student);
        $id = $this->say($class, 'প্রশ্ন')->json('comment.id');
        $this->say($class, 'রিপ্লাই', $id);
        $this->putJson(route('live.comments.like', $id), ['liked' => true])->assertOk();
        $this->say($always, 'অন্য ক্লাস');
        $clear = route('admin.live-classes.comments.clear', $class);
        $this->delete($clear)->assertForbidden();
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->delete($clear)->assertSessionHasErrors('live_class');   // still running
        $this->assertSame(3, LiveComment::query()->count());

        $class->forceFill(['ended_at' => now()])->save();
        $this->get(route('admin.live-classes.comments', $class))->assertOk()->assertSee(__('live.c_clear'))->assertSee(date_label(now()->addDays(30)));
        $this->delete($clear)->assertSessionHas('success');
        $this->assertSame(1, LiveComment::query()->count());
        $this->assertDatabaseCount('live_comment_likes', 0);
        $log = AuditLog::query()->where('action', 'live_class.comments_cleared')->sole();
        $this->assertStringNotContainsString('প্রশ্ন', json_encode($log->toArray(), JSON_UNESCAPED_UNICODE));
        $this->get(route('admin.live-classes.comments', $class))->assertOk()->assertDontSee(__('live.c_clear'));

        // By itself: not a day early, never while staff chose "always", and the class stays.
        $comments = app(\App\Services\Live\LiveCommentService::class);
        $always->forceFill(['ended_at' => now()])->save();
        $this->put(route('admin.live-classes.keep-comments'), ['days' => 5])->assertSessionHasErrors('days');
        $this->put(route('admin.live-classes.keep-comments'), ['days' => 0])->assertSessionHas('success');
        $this->travel(100)->days();
        $this->assertSame(0, $comments->prune());
        $this->put(route('admin.live-classes.keep-comments'), ['days' => 90]);
        $this->travelTo($always->ended_at->addDays(89));
        $this->assertSame(0, $comments->prune());
        $this->travelTo($always->ended_at->addDays(91));
        $this->assertSame(1, $comments->prune());
        $this->assertNotNull($always->fresh());
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.live_comments_days_updated']);
    }

    public function test_the_panel_stands_on_every_page_of_an_open_class(): void
    {
        $audio = $this->live();
        $video = $this->live(['mode' => 'link', 'url' => 'https://www.youtube.com/live/dQw4w9WgXcQ']);
        $later = $this->live(['starts_at' => '2027-01-02 15:00', 'ends_at' => '2027-01-02 16:00']);
        $this->actingAs($this->makeStudent());
        foreach ([[$audio, true], [$video, true], [$later, false]] as [$class, $shown]) {
            $page = $this->get(route('student.live.show', $class))->assertOk();
            $shown ? $page->assertSee('x-data="liveComments(', false) : $page->assertDontSee('x-data="liveComments(', false);
            $page->assertDontSee(__('live.c_waiting'));
        }
        $this->get(route('admin.live-classes.comments', $video))->assertForbidden();
        $this->actingAs($this->makeAdmin());
        $this->get(route('admin.live-classes.studio', $audio))->assertOk()->assertSee(__('live.c_waiting'));
        $this->get(route('admin.live-classes.comments', $video))->assertOk()->assertSee(__('live.c_waiting'));
        $this->get(route('admin.live-classes.index'))->assertOk()->assertSee(route('admin.live-classes.comments', $video), false);
    }

    public function test_only_staff_have_the_most_liked_view(): void
    {
        $class = $this->live();
        $this->actingAs($this->makeStudent())->get(route('student.live.show', $class))->assertOk()->assertDontSee("look('top')", false);
        $this->actingAs($this->makeAdmin())->get(route('admin.live-classes.studio', $class))->assertOk()->assertSee("look('top')", false);
    }
}
