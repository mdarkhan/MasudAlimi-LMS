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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * A new student entered by staff (owner 2026-12-25), often from a printed admission form: the account and, if chosen, the course
 * and the fee together, all or nothing. It adds no rules of its own: an empty roll comes from StudentRegistrationService, the
 * course and the fee go through CourseEnrollmentService, so seats, the payment ledger and the receipt numbers are the same as
 * for an online registration.
 */
class StudentAdmissionService
{
    public function __construct(
        private readonly StudentRegistrationService $registration,
        private readonly CourseEnrollmentService $enrollment,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated by StudentStoreRequest
     * @return array{student: User, password: string, course: ?Course, status: ?string}
     *
     * @throws ValidationException
     */
    public function admit(array $data, User $admin): array
    {
        return DB::transaction(function () use ($data, $admin) {
            $this->refuseDuplicate($data);
            $chosen = ($data['password_mode'] ?? null) === 'manual' ? $data['password'] : null;
            $password = $chosen ?? TemporaryPassword::generate();
            $student = $this->create($data, $password, $chosen === null, $admin);
            $course = filled($data['course_id'] ?? null) ? Course::query()->findOrFail($data['course_id']) : null;

            return [
                'student' => $student,
                'password' => $password,
                'course' => $course,
                'status' => $course ? $this->admitToCourse($student, $course, $data, $admin) : null,
            ];
        });
    }

    /** The courses a new student can be entered for: paid first, like everywhere. */
    public static function courses(): Collection
    {
        return Course::query()->where('is_published', true)->orderBy('is_free')->orderBy('sort_order')->orderBy('id')->get();
    }

    /** What the course part of a staff entry needs to know about each course, to show only the fields that matter. */
    public static function formRules(Collection $courses): Collection
    {
        return $courses->mapWithKeys(fn (Course $c) => [$c->id => [
            'gated' => $c->requiresEnrollment(),
            'fee' => $c->requiresEnrollment() && $c->hasFee() ? (int) $c->fee : 0,
            'attendance' => $c->requiresEnrollment() && $c->attendance_choice,
            'reason' => (bool) $c->online_needs_reason,
            'gender' => $c->needsGender(),
            'accounts' => $c->requiresEnrollment() && $c->hasFee()
                ? $c->paymentAccounts()->map(fn ($a) => ['id' => $a->id, 'label' => $a->label])->values() : [],
        ]]);
    }

    /** Payment ways for staff entry: cash in the office first. */
    public static function methods(): array
    {
        return array_merge([CourseEnrollmentRequest::CASH], array_diff(CourseEnrollmentRequest::PAYMENT_METHODS, [CourseEnrollmentRequest::CASH]));
    }

    /** The same name with the same mobile is almost surely the same form typed twice (a family shares one number, not one name). */
    private function refuseDuplicate(array $data): void
    {
        if (! empty($data['confirm_new']) || blank($data['phone'] ?? null)) {
            return;
        }
        $tail = fn (?string $phone) => substr(StudentRegistrationService::cleanPhone($phone), -10);
        $twin = User::query()->students()->where('name', StudentRegistrationService::cleanName($data['name']))->get(['id', 'roll', 'phone'])
            ->first(fn (User $u) => filled($u->phone) && $tail($u->phone) === $tail($data['phone']));
        if ($twin) {
            throw ValidationException::withMessages(['confirm_new' => __('admission.duplicate', ['roll' => bn($twin->roll)])]);
        }
    }

    private function create(array $data, string $password, bool $temporary, User $admin): User
    {
        $roll = $data['roll'] ?? null;
        $student = null;
        for ($try = 0; $student === null; $try++) {
            try {
                // A savepoint: when someone signs up online in the same instant the unique roll refuses one of the two.
                $student = DB::transaction(fn () => User::query()->create([
                    'roll' => $roll ?? $this->registration->nextRoll(),
                    'name' => StudentRegistrationService::cleanName($data['name']),
                    'name_en' => StudentRegistrationService::cleanName($data['name_en'] ?? null) ?: null,
                    'guardian_name' => StudentRegistrationService::cleanName($data['guardian_name']),
                    'guardian_name_en' => StudentRegistrationService::cleanName($data['guardian_name_en'] ?? null) ?: null,
                    'gender' => $data['gender'] ?? null,
                    'phone' => StudentRegistrationService::cleanPhone($data['phone'] ?? null) ?: null,
                    'email' => $data['email'] ?? null,
                    'password' => Hash::make($password),
                    'status' => User::STATUS_ACTIVE,
                    'force_password_change' => $temporary,
                ]));
            } catch (UniqueConstraintViolationException $e) {
                if ($roll !== null) {   // taken in the moment between the check and the save
                    throw ValidationException::withMessages(['roll' => __('admission.roll_taken', ['roll' => bn($roll)])]);
                }
                if ($try >= 5) {
                    throw $e;
                }
            }
        }
        $student->assignRole(Role::STUDENT);
        $this->audit->log('student.created', $student, after: [
            'roll' => $student->roll, 'name' => $student->name, 'status' => $student->status,
        ], actor: $admin);

        return $student;
    }

    /**
     * An EXISTING student put on a course by staff (owner 2026-12-26), with the fee paid or a scholarship: the same steps as a
     * new student's course part, so the registration, receipt and payment ledger are the same as for an online one.
     *
     * @param  array<string, mixed>  $data  validated by StudentCourseAdmissionRequest
     * @return array{course: Course, status: string}
     *
     * @throws ValidationException
     */
    public function enrolExisting(User $student, array $data, User $admin): array
    {
        $course = Course::query()->where('is_published', true)->findOrFail($data['course_id']);

        return DB::transaction(function () use ($student, $course, $data, $admin) {
            // A number typed here fills an empty one on the account; an existing one is never changed from this page.
            $phone = StudentRegistrationService::cleanPhone($data['phone'] ?? null);
            if ($phone !== '' && blank($student->phone)) {
                $student->forceFill(['phone' => $phone])->save();
            }

            return ['course' => $course, 'status' => $this->admitToCourse($student, $course, $data, $admin)];
        });
    }

    /**
     * "approved" (on the course now), "payment_due" (a part scholarship whose rest is still to be paid) or "waitlisted"
     * (every seat is taken; staff decide on the applications page).
     */
    private function admitToCourse(User $student, Course $course, array $data, User $admin): string
    {
        if (! $course->requiresEnrollment()) {
            if ($this->enrollment->enroll($course, [(int) $student->getKey()], $admin) === 0) {
                throw ValidationException::withMessages(['course_id' => __('registration.already_enrolled')]);
            }

            return CourseEnrollmentRequest::APPROVED;
        }

        $fee = $course->hasFee() ? ($data['fee_status'] ?? 'paid') : null;
        // Welfare fund (owner 2026-12-27): a normal payment with a receipt, of which the whole or a part came from the fund.
        $data['fund_amount'] = match ($fee) {
            'fund_full' => (int) ($data['amount'] ?? 0),
            'fund_part' => (int) ($data['fund_amount'] ?? 0),
            default => null,
        };
        $waived = $fee === 'waived';
        $part = $fee === 'scholarship';
        $percent = $waived ? 100 : ($part ? max(1, min(99, (int) ($data['scholarship_percent'] ?? 0))) : null);
        $phone = StudentRegistrationService::cleanPhone($data['phone'] ?? null);
        $row = $this->enrollment->register($student, $course, [
            'phone' => $phone !== '' ? $phone : (string) $student->phone,
            'gender' => $data['gender'] ?? null,
            'scholarship' => $waived || $part,
            'scholarship_percent' => $percent,
            // A part scholarship whose rest was paid in the office carries that payment at once.
            'rest_paid' => $part && ($data['rest'] ?? null) === 'now',
            'message' => trim((string) ($data['note'] ?? '')) ?: __('admission.request_note', [], 'bn'),
        ] + $data, $admin);

        if ($row->status === CourseEnrollmentRequest::WAITLISTED) {
            return CourseEnrollmentRequest::WAITLISTED;
        }
        $this->enrollment->approve($row, $admin, null, $percent);

        return $row->refresh()->status;
    }
}
