<?php

namespace Tests\Feature\Admin;

use App\Models\Amol;
use App\Models\AuditLog;
use App\Models\FeedbackForm;
use App\Models\Permission;
use App\Models\Quiz;
use App\Models\Role;
use App\Models\User;
use App\Services\Messaging\MessageService;
use App\Services\Settings\SettingService;
use Database\Seeders\AmolSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Staff inside a student's panel (owner 2026-12-28): view only, or as the student; and the way out of the password screen. */
class StudentActingTest extends TestCase
{
    use RefreshDatabase;

    private function enter(User $staff, User $student, string $mode)
    {
        return $this->actingAs($staff)->post(route('admin.students.as', [$student, $mode]));
    }

    public function test_the_password_screen_has_a_way_out(): void
    {
        $ustaz = $this->makeUstaz(['force_password_change' => true, 'email' => 'someone@example.test']);
        $this->actingAs($ustaz)->get(route('admin.dashboard'))->assertRedirect(route('password.change'));
        $this->get(route('password.change'))->assertOk()->assertSee('someone@example.test')
            ->assertSee(__('nav.logout'))->assertSee('action="'.route('logout').'"', false);

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get(route('login'))->assertOk();
    }

    public function test_who_may_enter_and_whose_panel(): void
    {
        $student = $this->makeStudent();
        foreach (['view', 'edit'] as $mode) {
            $this->enter($this->makeAdmin(), $student, $mode)->assertForbidden();
            foreach ([$this->makeUstaz(), $this->makeSuperAdmin()] as $staff) {
                $this->enter($staff, $student, $mode)->assertRedirect(route('student.dashboard'));
                $this->assertAuthenticatedAs($student);
                $this->post(route('acting.stop'));
            }
            $this->enter($this->makeUstaz(), $this->makeSuperAdmin(), $mode)->assertNotFound();
            $this->enter($this->makeUstaz(), $this->makeStudent(['status' => 'suspended']), $mode)->assertForbidden();
            $this->enter($student, $this->makeStudent(), $mode)->assertForbidden();
        }

        // Each mode has its own permission, which the super admin may give to an ordinary admin.
        $admin = $this->makeAdmin();
        Role::query()->where('name', Role::ADMIN)->first()->permissions()->attach(Permission::query()->where('name', 'students.view_as')->value('id'));
        $this->actingAs($admin->fresh())->get(route('admin.students.show', $student))->assertOk()->assertSee(__('students.as_view'))->assertDontSee(__('students.as_edit'));
        $this->get(route('admin.students.index'))->assertOk()->assertSee(route('admin.students.as', [$student, 'view']))->assertDontSee(route('admin.students.as', [$student, 'edit']));
        $this->enter($admin->fresh(), $student, 'edit')->assertForbidden();
        $this->enter($admin->fresh(), $student, 'view')->assertRedirect(route('student.dashboard'));
        $this->post(route('acting.stop'));

        app(SettingService::class)->set(['feature_student_view' => false]);
        $this->enter($this->makeSuperAdmin(), $student, 'view')->assertNotFound();
    }

    public function test_view_mode_shows_the_panel_and_keeps_nothing(): void
    {
        $this->seed(AmolSeeder::class);
        $student = $this->makeStudent(['name' => 'আহমাদ', 'force_password_change' => true]);
        $ustaz = $this->makeUstaz();
        app(MessageService::class)->send(app(MessageService::class)->threadFor($student), $ustaz, 'কেমন আছেন?');
        $remember = $student->fresh()->remember_token;

        $this->enter($ustaz, $student, 'view');
        $before = fn () => [
            DB::table('messages')->whereNotNull('read_at')->count(), DB::table('app_notifications')->whereNotNull('read_at')->count(),
            DB::table('amol_entries')->count(), DB::table('messages')->count(), $student->fresh()->getAttributes(),
        ];
        $was = $before();

        // A student who still has a temporary password can be looked at too.
        $this->get(route('student.dashboard'))->assertOk()->assertSee('acting-bar', false)->assertSee(__('students.acting_view'))->assertSee('data-acting', false);
        $this->get(route('student.messages.index'))->assertOk()->assertSee('কেমন আছেন?');
        foreach (['courses.index', 'exams.index', 'results.index', 'amol.index', 'profile.edit', 'points', 'practice.index', 'feedback.index'] as $page) {
            $this->get(route('student.'.$page))->assertOk();
        }
        $this->get('/')->assertOk()->assertSee('acting-bar', false);

        $this->put(route('student.amol.toggle', Amol::query()->first()))->assertRedirect()->assertSessionHas('warning');
        $this->postJson(route('student.messages.store'), ['body' => 'x'])->assertForbidden();
        $this->post(route('locale.update'), ['locale' => 'en'])->assertSessionHas('warning');
        $this->post(route('quran.usage'), [])->assertNoContent();
        $this->assertSame($was, $before());
        $this->get(route('admin.students.index'))->assertForbidden();

        // Back: the staff member's own account, and the student stays signed in on their own phone.
        $this->post(route('acting.stop'))->assertRedirect(route('admin.students.show', $student));
        $this->assertAuthenticatedAs($ustaz);
        $this->get(route('admin.students.index'))->assertOk()->assertDontSee('acting-bar', false);
        $this->assertSame($remember, $student->fresh()->remember_token);
        $this->assertSame(['student.viewed_as', 'student.acting_ended'],
            AuditLog::query()->where('user_id', $ustaz->getKey())->where('auditable_id', $student->getKey())->where('action', 'like', 'student.%')->orderBy('id')->pluck('action')->all());
    }

    public function test_edit_mode_acts_as_the_student_and_is_written_down_under_the_staff_member(): void
    {
        $this->seed(AmolSeeder::class);
        $student = $this->makeStudent(['password' => Hash::make('secret123')]);
        $ustaz = $this->makeUstaz();
        $this->enter($ustaz, $student, 'edit');
        $this->get(route('student.dashboard'))->assertOk()->assertSee(__('students.acting_edit'));

        [$one, $two] = Amol::query()->take(2)->get()->all();
        $this->putJson(route('student.amol.toggle', $one))->assertOk();
        $this->putJson(route('student.amol.toggle', $two))->assertOk();
        $this->assertSame(2, DB::table('amol_entries')->where('user_id', $student->getKey())->count());
        $log = AuditLog::query()->where('action', 'student.changed_as')->get();
        $this->assertCount(1, $log);   // one line per kind of change
        $this->assertSame($ustaz->getKey(), (int) $log[0]->user_id);
        $this->assertSame($student->getKey(), $log[0]->after['as_student_id']);

        // The student's own keys and an official exam stay out of reach.
        $this->put(route('student.profile.password'), ['current_password' => 'secret123', 'password' => 'changed123', 'password_confirmation' => 'changed123'])->assertSessionHas('warning');
        $this->assertTrue(Hash::check('secret123', $student->fresh()->password));
        $this->post(route('student.email.send'), ['email' => 'x@example.test'])->assertSessionHas('warning');
        $this->get(route('password.change'))->assertRedirect(route('student.dashboard'));
        $quiz = Quiz::factory()->create();
        $this->postJson(route('student.exams.start', $quiz))->assertForbidden()->assertJsonPath('message', __('students.acting_never'));
        $this->assertSame(0, $quiz->attempts()->count());

        // The ordinary logout leads back as well.
        $this->post(route('logout'))->assertRedirect(route('admin.students.show', $student));
        $this->assertAuthenticatedAs($ustaz);
    }

    public function test_a_blocked_or_changed_staff_account_loses_the_visit_at_once(): void
    {
        $student = $this->makeStudent();
        foreach ([['status' => 'suspended'], ['password' => Hash::make('another-1234')]] as $change) {
            $ustaz = $this->makeUstaz();
            $this->enter($ustaz, $student, 'edit');
            $ustaz->forceFill($change)->save();
            $this->get(route('student.dashboard'))->assertRedirect(route('login'));
            $this->assertGuest();
        }

        // The student is suspended meanwhile: the staff member is back in their own account.
        $ustaz = $this->makeUstaz();
        $this->enter($ustaz, $student, 'view');
        $student->forceFill(['status' => 'suspended'])->save();
        app('auth')->forgetGuards();   // the next request reads the account afresh, as it does on the server
        $this->get(route('student.dashboard'))->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($ustaz);
    }

    public function test_an_anonymous_form_stays_anonymous(): void
    {
        $student = $this->makeStudent();
        $form = FeedbackForm::query()->create(['title' => 'গোপন মতামত', 'status' => 'open', 'is_anonymous' => true]);
        $form->forceFill(['published_at' => now()->subHour(), 'slug' => 'secret-form'])->save();
        $open = FeedbackForm::query()->create(['title' => 'সাধারণ মতামত', 'status' => 'open', 'is_anonymous' => false]);
        $open->forceFill(['published_at' => now()->subHour(), 'slug' => 'plain-form'])->save();

        $this->actingAs($student)->get(route('student.feedback.index'))->assertSee('গোপন মতামত');
        $this->enter($this->makeUstaz(), $student, 'edit');
        $this->get(route('student.feedback.index'))->assertOk()->assertDontSee('গোপন মতামত')->assertSee('সাধারণ মতামত');
        $this->get(route('student.dashboard'))->assertDontSee('গোপন মতামত');
        $this->get(route('student.feedback.show', $form))->assertForbidden();
        $this->get(route('feedback.share', 'secret-form'))->assertForbidden();
        $this->get(route('student.feedback.show', $open))->assertOk();
    }
}
