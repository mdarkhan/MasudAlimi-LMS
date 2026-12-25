<?php

namespace App\Services\Students;

use App\Models\Course;
use App\Models\CourseEnrollmentRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\StudentRegistrationService;
use App\Services\Courses\CourseEnrollmentService;
use App\Support\TemporaryPassword;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Entry of a paper admission form (owner 2026-12-25): students without an email or a smartphone fill in a printed form
 * and staff type it in once — account, course and fee together, all or nothing. It adds no rules of its own: the roll
 * comes from StudentRegistrationService, the course and the fee go through CourseEnrollmentService, so seats, the
 * payment ledger and the receipt numbers are the same as for an online registration.
 */
class PaperAdmissionService
{
    public function __construct(
        private readonly StudentRegistrationService $registration,
        private readonly CourseEnrollmentService $enrollment,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated by PaperAdmissionRequest
     * @return array{student: User, password: ?string, course: ?Course, status: ?string}
     *
     * @throws ValidationException
     */
    public function admit(array $data, User $admin): array
    {
        return DB::transaction(function () use ($data, $admin) {
            $password = null;
            if (filled($data['roll'] ?? null)) {
                $student = $this->existing($data['roll']);
            } else {
                $this->refuseDuplicate($data);
                $password = TemporaryPassword::generate();
                $student = $this->create($data, $password, $admin);
            }

            $course = filled($data['course_id'] ?? null) ? Course::query()->findOrFail($data['course_id']) : null;

            return [
                'student' => $student,
                'password' => $password,
                'course' => $course,
                'status' => $course ? $this->admitToCourse($student, $course, $data, $admin) : null,
            ];
        });
    }

    private function existing(string $roll): User
    {
        $student = User::query()->students()->where('roll', $roll)->first();
        if ($student === null) {
            throw ValidationException::withMessages(['roll' => __('admission.roll_unknown')]);
        }

        return $student;
    }

    /** The same name with the same mobile is almost surely the same form typed twice (a family shares one number, not one name). */
    private function refuseDuplicate(array $data): void
    {
        if (! empty($data['confirm_new'])) {
            return;
        }
        $tail = fn (?string $phone) => substr(StudentRegistrationService::cleanPhone($phone), -10);
        $twin = User::query()->students()->where('name', StudentRegistrationService::cleanName($data['name']))->get(['id', 'roll', 'phone'])
            ->first(fn (User $u) => filled($u->phone) && $tail($u->phone) === $tail($data['phone']));
        if ($twin) {
            throw ValidationException::withMessages(['confirm_new' => __('admission.duplicate', ['roll' => bn($twin->roll)])]);
        }
    }

    private function create(array $data, string $password, User $admin): User
    {
        $student = null;
        for ($try = 0; $student === null; $try++) {
            try {
                // A savepoint: when someone signs up online in the same instant the unique roll refuses one of the two.
                $student = DB::transaction(fn () => User::query()->create([
                    'roll' => $this->registration->nextRoll(),
                    'name' => StudentRegistrationService::cleanName($data['name']),
                    'name_en' => StudentRegistrationService::cleanName($data['name_en'] ?? null) ?: null,
                    'guardian_name' => StudentRegistrationService::cleanName($data['guardian_name']),
                    'guardian_name_en' => StudentRegistrationService::cleanName($data['guardian_name_en'] ?? null) ?: null,
                    'gender' => $data['gender'],
                    'phone' => StudentRegistrationService::cleanPhone($data['phone']),
                    'password' => Hash::make($password),
                    'status' => User::STATUS_ACTIVE,
                    'force_password_change' => true,
                ]));
            } catch (UniqueConstraintViolationException $e) {
                if ($try >= 5) {
                    throw $e;
                }
            }
        }
        $student->assignRole(Role::STUDENT);
        $this->audit->log('student.created', $student, after: [
            'roll' => $student->roll, 'name' => $student->name, 'status' => $student->status, 'source' => 'paper_form',
        ], actor: $admin);

        return $student;
    }

    /** "approved" (on the course now) or "waitlisted" (every seat is taken; staff decide on the applications page). */
    private function admitToCourse(User $student, Course $course, array $data, User $admin): string
    {
        if (! $course->requiresEnrollment()) {
            if ($this->enrollment->enroll($course, [(int) $student->getKey()], $admin) === 0) {
                throw ValidationException::withMessages(['course_id' => __('registration.already_enrolled')]);
            }

            return CourseEnrollmentRequest::APPROVED;
        }

        $waived = $course->hasFee() && ($data['fee_status'] ?? null) === 'waived';
        $row = $this->enrollment->register($student, $course, [
            'phone' => filled($data['phone'] ?? null) ? StudentRegistrationService::cleanPhone($data['phone']) : (string) $student->phone,
            'gender' => $data['gender'] ?? null,
            'scholarship' => $waived,
            'scholarship_percent' => $waived ? 100 : null,
            'message' => __('admission.request_note', [], 'bn'),
        ] + $data, $admin);

        if ($row->status === CourseEnrollmentRequest::WAITLISTED) {
            return CourseEnrollmentRequest::WAITLISTED;
        }
        $this->enrollment->approve($row, $admin, null, $waived ? 100 : null);

        return CourseEnrollmentRequest::APPROVED;
    }
}
