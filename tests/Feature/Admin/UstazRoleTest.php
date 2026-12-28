<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\CourseEnrollmentRequest;
use App\Models\LiveClass;
use App\Models\Role;
use App\Models\User;
use App\Services\Courses\CourseEnrollmentService;
use App\Services\Live\LiveCommentService;
use App\Services\Settings\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The ustaz's own account (owner 2026-12-28): nearly everything the super admin has, and no power over the super admin. */
class UstazRoleTest extends TestCase
{
    use RefreshDatabase;

    private const SHARED = ['payment-accounts.index', 'appearance.edit', 'features.edit', 'mail-templates.index', 'audio-storage.index', 'staff.index', 'staff.create'];

    private const SUPER_ONLY = ['mail-settings.edit', 'developer.edit', 'backups.index', 'roles.index', 'roles.create'];

    private function roleId(string $name): int
    {
        return Role::query()->where('name', $name)->value('id');
    }

    public function test_the_ustaz_opens_the_shared_pages_but_not_the_super_admins_own(): void
    {
        $this->actingAs($this->makeUstaz());
        $menu = $this->get(route('admin.dashboard'))->assertOk()->assertSee(__('nav.context_ustaz'));
        foreach (self::SHARED as $page) {
            $this->get(route('admin.'.$page))->assertOk();
        }
        foreach (self::SUPER_ONLY as $page) {
            $this->get(route('admin.'.$page))->assertForbidden();
            $menu->assertDontSee('href="'.route('admin.'.$page).'"', false);
        }
        foreach (['students.index', 'courses.index', 'quizzes.index', 'live-classes.index', 'enrollment-requests.index', 'settings.edit', 'audit.index', 'messages.index'] as $page) {
            $this->get(route('admin.'.$page))->assertOk();
        }
    }

    public function test_an_ordinary_admin_gains_nothing_and_a_super_admin_loses_nothing(): void
    {
        $admin = $this->makeAdmin();
        $super = $this->makeSuperAdmin();
        foreach ([...self::SHARED, ...self::SUPER_ONLY] as $page) {
            $this->actingAs($admin)->get(route('admin.'.$page))->assertForbidden();
            $this->actingAs($super)->get(route('admin.'.$page))->assertOk();
        }
    }

    public function test_the_ustaz_sees_every_staff_member_but_cannot_touch_a_super_admin(): void
    {
        $super = $this->makeSuperAdmin(['name' => 'প্রধান', 'email' => 'boss']);
        $before = $super->only(['name', 'email', 'password', 'status', 'force_password_change']);
        $this->actingAs($this->makeUstaz());

        $this->get(route('admin.staff.index'))->assertOk()->assertSee('প্রধান')->assertDontSee(route('admin.staff.edit', $super));
        $this->get(route('admin.staff.edit', $super))->assertForbidden();
        $this->put(route('admin.staff.update', $super), ['name' => 'x', 'email' => 'taken', 'role_id' => $this->roleId(Role::ADMIN)]);
        $this->put(route('admin.staff.update', $super), ['name' => 'x', 'email' => 'taken', 'role_id' => $this->roleId(Role::SUPER_ADMIN)])->assertForbidden();
        $this->put(route('admin.staff.status', $super), ['status' => 'suspended'])->assertForbidden();
        $this->post(route('admin.staff.reset-password', $super))->assertForbidden();
        // Nor through the pages made for students.
        $this->post(route('admin.students.reset-password', $super))->assertNotFound();
        $this->put(route('admin.students.status', $super), ['status' => 'suspended'])->assertNotFound();
        $this->put(route('admin.students.gender', $super), ['gender' => 'male'])->assertNotFound();
        $this->put(route('admin.students.update', $super), ['name' => 'x', 'email' => 'x@example.test', 'roll' => '5']);
        $this->delete(route('admin.students.purge', $super))->assertForbidden();

        $super = $super->fresh();
        $this->assertSame($before, $super->only(array_keys($before)));
        $this->assertTrue($super->hasRole(Role::SUPER_ADMIN));
    }

    public function test_the_ustaz_manages_admins_but_gives_no_role_above_them(): void
    {
        $ustaz = $this->makeUstaz();
        $this->actingAs($ustaz);
        foreach ([Role::SUPER_ADMIN, Role::USTAZ, Role::STUDENT] as $role) {
            $this->post(route('admin.staff.store'), ['name' => 'ক', 'email' => 'helper', 'role_id' => $this->roleId($role)])->assertSessionHasErrors('role_id');
        }
        $this->post(route('admin.staff.store'), ['name' => 'ক', 'email' => 'helper', 'role_id' => $this->roleId(Role::ADMIN)])->assertSessionHasNoErrors();
        $helper = User::query()->where('email', 'helper')->firstOrFail();
        $this->put(route('admin.staff.update', $helper), ['name' => 'ক', 'email' => 'helper', 'role_id' => $this->roleId(Role::SUPER_ADMIN)])->assertSessionHasErrors('role_id');
        $this->put(route('admin.staff.status', $helper), ['status' => 'suspended'])->assertSessionHasNoErrors();
        $this->assertSame('suspended', $helper->fresh()->status);

        // Himself: his name, never his role.
        $self = ['name' => 'উস্তায', 'email' => $ustaz->email];
        $this->put(route('admin.staff.update', $ustaz), $self + ['role_id' => $this->roleId(Role::SUPER_ADMIN)])->assertSessionHasErrors('role_id');
        $this->put(route('admin.staff.update', $ustaz), $self + ['role_id' => $this->roleId(Role::USTAZ)])->assertSessionHasNoErrors();
        $this->assertSame([Role::USTAZ], $ustaz->fresh()->roles->pluck('name')->all());
    }

    public function test_a_staff_login_is_an_email_or_a_name_that_no_roll_can_match(): void
    {
        $this->actingAs($this->makeSuperAdmin());
        $make = fn (string $login) => $this->post(route('admin.staff.store'), ['name' => 'ক', 'email' => $login, 'role_id' => $this->roleId(Role::USTAZ)]);
        foreach (['101', '১০১', 'two words', 'a@', 'উস্তায'] as $bad) {
            $make($bad)->assertSessionHasErrors('email');
        }
        $make('main.ustaz')->assertSessionHasNoErrors();
        $make('someone@example.test')->assertSessionHasNoErrors();
    }

    public function test_the_backups_switch_is_left_as_it_was_when_the_ustaz_saves_the_features(): void
    {
        $this->actingAs($this->makeUstaz())->get(route('admin.features.edit'))->assertOk()->assertDontSee('name="features[backups]"', false);
        $this->put(route('admin.features.update'), ['features' => ['games' => '1']])->assertSessionHas('success');

        $settings = app(SettingService::class);
        $this->assertTrue((bool) $settings->get('feature_backups', true));
        $this->assertFalse((bool) $settings->get('feature_hadith', true));
    }

    public function test_only_the_ustazs_own_comments_carry_his_badge(): void
    {
        $class = LiveClass::query()->create(['audience' => 'students', 'title' => 'ক্লাস', 'mode' => 'audio', 'starts_at' => now(), 'send_email' => false])->fresh();
        $service = app(LiveCommentService::class);
        $of = fn (User $u) => $service->present(collect([$service->post($class, $u, 'কথা')]), null)[0];
        $pick = fn (array $c) => [$c['staff'], $c['ustaz']];

        $this->assertSame([true, true], $pick($of($this->makeUstaz())));
        $this->assertSame([true, false], $pick($of($this->makeSuperAdmin())));
        $this->assertSame([true, false], $pick($of($this->makeAdmin())));
        $this->assertSame([false, false], $pick($of($this->makeStudent())));
    }

    public function test_an_application_shows_who_entered_it(): void
    {
        $course = Course::factory()->create(['registration' => Course::REGISTRATION_OPEN, 'fee' => 500]);
        $service = app(CourseEnrollmentService::class);
        $register = fn (User $student, string $trx, ?User $staff = null) => $service->register($student, $course, [
            'phone' => '01711111111', 'payment_method' => 'cash', 'trx_id' => $trx, 'amount' => 500, 'paid_on' => now()->toDateString()], $staff);
        $ustaz = $this->makeUstaz(['name' => 'প্রধান উস্তায']);
        $super = $this->makeSuperAdmin(['name' => 'গোপন নাম']);
        $student = $this->makeStudent(['gender' => 'female']);

        $byUstaz = $register($student, '1', $ustaz);
        $bySuper = $register($this->makeStudent(['gender' => 'male']), '2', $super);
        $online = $register($this->makeStudent(['gender' => 'male']), '3');
        $this->assertSame([$ustaz->id, $super->id, null], [$byUstaz->entered_by, $bySuper->entered_by, $online->entered_by]);

        $this->actingAs($ustaz)->get(route('admin.enrollment-requests.index'))->assertOk()
            ->assertSee('প্রধান উস্তায')->assertSee(__('nav.context_super_admin'))->assertSee(__('enrollment.entered_self'))
            ->assertDontSee('গোপন নাম')->assertSee('#av-female', false)
            ->assertSee(route('admin.enrollment-requests.correct', $online))
            ->assertDontSee(route('admin.payments.index').'?', false);

        // Registered again by the student: it is theirs now.
        $service->reject($byUstaz, $super);
        $this->assertNull($register($student, '4')->entered_by);
        $this->assertStringContainsString('entered_by', $this->get(route('admin.enrollment-requests.export'))->streamedContent());
    }

    public function test_older_entries_are_filled_in_from_the_audit_log(): void
    {
        $course = Course::factory()->create(['registration' => Course::REGISTRATION_OPEN]);
        $admin = $this->makeAdmin();
        $service = app(CourseEnrollmentService::class);
        $office = $service->register($this->makeStudent(['gender' => 'male']), $course, ['phone' => '01711111111'], $admin);
        $online = $service->register($this->makeStudent(['gender' => 'male']), $course, ['phone' => '01722222222']);
        CourseEnrollmentRequest::query()->update(['entered_by' => null]);

        (include database_path('migrations/2026_12_28_000400_add_entered_by_to_course_enrollment_requests.php'))->backfill();

        $this->assertSame([$admin->id, null], [$office->fresh()->entered_by, $online->fresh()->entered_by]);
    }
}
