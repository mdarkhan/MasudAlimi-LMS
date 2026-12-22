<?php

namespace Tests\Feature\Student;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\Lesson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** "Done listening" progress, and certificates staff issue and anyone can verify. */
class ProgressAndCertificateTest extends TestCase
{
    use RefreshDatabase;

    public function test_opening_a_lesson_is_not_progress_marking_it_done_is(): void
    {
        $course = Course::factory()->create(['is_published' => true]);
        [$a, $b] = Lesson::factory()->for($course)->count(2)->create(['is_published' => true])->all();
        $s = $this->makeStudent();

        $this->actingAs($s)->get(route('student.courses.show', $a->slug))->assertOk()->assertSee(__('lessons.mark_done'));
        $this->assertSame(0, DB::table('lesson_views')->whereNotNull('completed_at')->count());

        $this->actingAs($s)->postJson(route('student.lessons.done', $a->slug), ['done' => true])
            ->assertJson(['done' => true, 'completed' => 1, 'total' => 2]);
        $this->actingAs($s)->get(route('student.courses.index', ['course' => $course->slug]))->assertSee(__('lessons.done'))->assertSee('৫০%');

        $this->actingAs($s)->postJson(route('student.lessons.done', $b->slug), ['done' => true])->assertJson(['completed' => 2]);
        $this->assertTrue(DB::table('course_completions')->where('user_id', $s->id)->where('course_id', $course->id)->exists());

        $this->actingAs($s)->postJson(route('student.lessons.done', $a->slug), ['done' => false])->assertJson(['done' => false, 'completed' => 1]);
    }

    public function test_staff_issue_a_certificate_the_student_sees_it_and_anyone_can_verify_it(): void
    {
        $course = Course::factory()->create(['is_published' => true, 'title' => 'সীরাত']);
        $s = $this->makeStudent(['name' => 'আব্দুল্লাহ']);
        $course->students()->attach($s->id);
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get(route('admin.courses.certificates.index', $course))->assertOk()->assertSee('আব্দুল্লাহ');
        $this->actingAs($admin)->post(route('admin.courses.certificates.issue', $course), ['user_ids' => [$s->id]])->assertSessionHas('success');

        $cert = Certificate::query()->sole();
        $this->assertSame('MA-'.now()->format('Y').'-'.str_pad((string) $cert->id, 5, '0', STR_PAD_LEFT), $cert->serial);
        $this->assertSame(1, DB::table('app_notifications')->where('user_id', $s->id)->where('type', 'certificate')->count());

        $this->actingAs($s)->get(route('student.certificates.index'))->assertOk()->assertSee('সীরাত');
        $this->actingAs($s)->get(route('student.certificates.show', $cert->code))->assertOk()->assertSee('সনদপত্র')->assertSee('আব্দুল্লাহ')->assertSee('<svg', false);
        $this->actingAs($this->makeStudent())->get(route('student.certificates.show', $cert->code))->assertNotFound();

        $this->get(route('certificates.verify', $cert->code))->assertOk()->assertSee(__('certificates.valid'))->assertSee('আব্দুল্লাহ');
        $this->get(route('certificates.verify', 'NOPE123456'))->assertOk()->assertSee(__('certificates.invalid'));

        // Issuing again does not duplicate; revoking shows as cancelled.
        $this->actingAs($admin)->post(route('admin.courses.certificates.issue', $course), ['user_ids' => [$s->id]]);
        $this->assertSame(1, Certificate::query()->count());
        $this->actingAs($admin)->post(route('admin.certificates.revoke', $cert));
        $this->get(route('certificates.verify', $cert->code))->assertSee(__('certificates.cancelled'));
        $this->actingAs($this->makeStudent())->post(route('admin.courses.certificates.issue', $course), ['user_ids' => [$s->id]])->assertForbidden();
    }
}
