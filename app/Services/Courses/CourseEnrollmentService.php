<?php

namespace App\Services\Courses;

use App\Mail\AccountMail;
use App\Models\Course;
use App\Models\CourseEnrollmentRequest;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\StudentRegistrationService;
use App\Services\Notifications\NotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * The only writer of course_user and course_enrollment_requests. Enrolment says who takes a course
 * (so things can be sent to its students). It gates lessons and official exams ONLY for students
 * whose course_access is 'enrollment' (self sign-ups): User::canAccessCourse(). Everyone else keeps
 * every course open, as before.
 */
class CourseEnrollmentService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
        private readonly StudentRegistrationService $registration,
    ) {}

    /** The student's request for each course, keyed by course id. */
    public function requestsFor(User $student)
    {
        return CourseEnrollmentRequest::query()->where('user_id', $student->getKey())->get()->keyBy('course_id');
    }

    /**
     * A student asks to join a course. One row per student+course: a rejected request can be sent
     * again (it becomes pending once more). Staff are told by bell and by email.
     *
     * @throws ValidationException
     */
    public function apply(User $student, Course $course, ?string $message): CourseEnrollmentRequest
    {
        if (! $course->is_published || $student->canAccessCourse($course->getKey())) {
            throw ValidationException::withMessages(['course' => __('enrollment.not_needed')]);
        }
        if ($course->requiresEnrollment()) {
            throw ValidationException::withMessages(['course' => __('registration.use_form')]);
        }

        $request = DB::transaction(function () use ($student, $course, $message) {
            $row = CourseEnrollmentRequest::query()->lockForUpdate()
                ->firstOrNew(['user_id' => $student->getKey(), 'course_id' => $course->getKey()]);

            if ($row->exists && $row->isOpen()) {
                throw ValidationException::withMessages(['course' => __('enrollment.already_pending')]);
            }

            $row->fill([
                'status' => CourseEnrollmentRequest::PENDING,
                'message' => trim((string) $message) ?: null,
                'phone' => null, 'payment_method' => null, 'payer_number' => null, 'trx_id' => null, 'scholarship' => false,
                'decided_by' => null, 'decided_at' => null, 'decision_note' => null,
            ])->save();

            return $row;
        });

        $this->audit->log('enrollment.requested', $request, null, ['course_id' => $course->getKey()], $student);

        $this->tellStaff($student, $course, $request);

        return $request;
    }

    /**
     * Registration for a course that takes registrations (owner 2026-12-20): the student's contact phone, and
     * either how the fee was paid (method, sender number, transaction id — checked by staff) or a scholarship
     * request. Refused when registration is not open (switch + deadline, server clock) or the student is already
     * enrolled or waiting. Once every seat is taken a registration goes to the waiting list. A transaction id
     * already given for this course is refused. Staff are told by bell and by email.
     *
     * @param  array{phone: string, payment_method?: ?string, payer_number?: ?string, trx_id?: ?string, scholarship?: bool, message?: ?string}  $data
     *
     * @throws ValidationException
     */
    public function register(User $student, Course $course, array $data): CourseEnrollmentRequest
    {
        $request = DB::transaction(function () use ($student, $course, $data) {
            // Lock the course row so two last-seat registrations are counted one after the other.
            $course = Course::query()->lockForUpdate()->findOrFail($course->getKey());

            if (! $course->registrationOpenAt()) {
                throw ValidationException::withMessages(['course' => __('registration.closed')]);
            }
            if ($course->students()->whereKey($student->getKey())->exists()) {
                throw ValidationException::withMessages(['course' => __('registration.already_enrolled')]);
            }

            $row = CourseEnrollmentRequest::query()->lockForUpdate()
                ->firstOrNew(['user_id' => $student->getKey(), 'course_id' => $course->getKey()]);
            if ($row->exists && $row->isOpen()) {
                throw ValidationException::withMessages(['course' => __('enrollment.already_pending')]);
            }

            $scholarship = $course->hasFee() && ! empty($data['scholarship']);
            $paid = $course->hasFee() && ! $scholarship;
            $trx = $paid ? strtoupper(preg_replace('/\s+/', '', (string) ($data['trx_id'] ?? ''))) : null;

            if ($paid && ($trx === '' || blank($data['payment_method'] ?? null) || blank($data['payer_number'] ?? null))) {
                throw ValidationException::withMessages(['trx_id' => __('registration.payment_required')]);
            }
            if ($paid && CourseEnrollmentRequest::query()->where('course_id', $course->getKey())->where('trx_id', $trx)
                ->where('status', '!=', CourseEnrollmentRequest::REJECTED)
                ->when($row->exists, fn ($q) => $q->whereKeyNot($row->getKey()))->exists()) {
                throw ValidationException::withMessages(['trx_id' => __('registration.trx_used')]);
            }

            $left = $course->seatsLeft();

            $row->fill([
                'status' => $left !== null && $left <= 0 ? CourseEnrollmentRequest::WAITLISTED : CourseEnrollmentRequest::PENDING,
                'message' => trim((string) ($data['message'] ?? '')) ?: null,
                'phone' => trim((string) $data['phone']),
                'payment_method' => $paid ? $data['payment_method'] : null,
                'payer_number' => $paid ? trim((string) $data['payer_number']) : null,
                'trx_id' => $trx,
                'scholarship' => $scholarship,
                'decided_by' => null, 'decided_at' => null, 'decision_note' => null,
            ])->save();

            return $row;
        });

        $this->audit->log('enrollment.registered', $request, null, [
            'course_id' => $course->getKey(), 'status' => $request->status, 'scholarship' => $request->scholarship,
        ], $student);

        $this->tellStaff($student, $course, $request);

        return $request;
    }

    /** Bell + email to the staff who manage courses about a new request / registration. */
    private function tellStaff(User $student, Course $course, CourseEnrollmentRequest $request): void
    {
        $kind = match (true) {
            $request->status === CourseEnrollmentRequest::WAITLISTED => 'অপেক্ষমাণ তালিকায় রেজিস্ট্রেশন করেছেন',
            $course->requiresEnrollment() => 'কোর্সে রেজিস্ট্রেশন করেছেন',
            default => 'কোর্সে ভর্তির আবেদন করেছেন',
        };

        foreach ($this->registration->staffWith('courses.manage') as $admin) {
            $this->notifications->notify(
                $admin,
                'enrollment_request',
                $student->name.' (রোল '.$student->roll.') "'.$course->title.'" '.$kind,
                $request->message,
                route('admin.enrollment-requests.index', ['course' => $course->getKey()]),
                'enrollment_request',
                (int) $request->getKey(),
            );
        }

        $payment = match (true) {
            $request->scholarship => 'বৃত্তির আবেদন',
            filled($request->trx_id) => __('registration.method_'.$request->payment_method).' · '.$request->payer_number.' · TrxID '.$request->trx_id,
            default => null,
        };

        $this->registration->mailStaff(
            ($course->requiresEnrollment() ? 'কোর্সে রেজিস্ট্রেশন — ' : 'কোর্সে ভর্তির আবেদন — ').$course->title,
            $course->requiresEnrollment() ? 'নতুন রেজিস্ট্রেশন' : 'নতুন ভর্তির আবেদন',
            [$course->requiresEnrollment()
                ? 'একজন শিক্ষার্থী কোর্সে রেজিস্ট্রেশন করেছেন। ফি যাচাই করে অনুমোদন দিলে কোর্সটি তার জন্য খুলে যাবে।'
                : 'একজন শিক্ষার্থী কোর্সে ভর্তির আবেদন করেছেন। অনুমোদন দিলে কোর্সের পাঠ ও পরীক্ষা তার জন্য খুলে যাবে।'],
            array_filter([
                'কোর্স' => $course->title,
                'শিক্ষার্থী' => $student->name.' / '.$student->name_en,
                'রোল' => $student->roll,
                'ফোন' => $request->phone ?: $student->phone,
                'ইমেইল' => $student->email,
                'ফি' => $payment,
                'অবস্থা' => $request->status === CourseEnrollmentRequest::WAITLISTED ? 'অপেক্ষমাণ তালিকা' : null,
                'বার্তা' => $request->message,
            ]),
            route('admin.enrollment-requests.index', ['course' => $course->getKey()]),
            'আবেদন দেখুন',
        );
    }

    /** Approve: enrol the student and tell them. Returns false if it was already decided. */
    public function approve(CourseEnrollmentRequest $request, User $admin, ?string $note = null): bool
    {
        return $this->decide($request, $admin, CourseEnrollmentRequest::APPROVED, $note);
    }

    public function reject(CourseEnrollmentRequest $request, User $admin, ?string $note = null): bool
    {
        return $this->decide($request, $admin, CourseEnrollmentRequest::REJECTED, $note);
    }

    private function decide(CourseEnrollmentRequest $request, User $admin, string $status, ?string $note): bool
    {
        $note = trim((string) $note) ?: null;

        $done = DB::transaction(function () use ($request, $admin, $status, $note) {
            $fresh = CourseEnrollmentRequest::query()->lockForUpdate()->find($request->getKey());
            if ($fresh === null || ! $fresh->isOpen()) {
                return false;
            }
            $freedSeat = $status === CourseEnrollmentRequest::REJECTED && $fresh->isPending();

            $fresh->forceFill([
                'status' => $status, 'decided_by' => $admin->getKey(), 'decided_at' => now(), 'decision_note' => $note,
            ])->save();

            if ($status === CourseEnrollmentRequest::APPROVED) {
                $this->enroll($fresh->course, [(int) $fresh->user_id], $admin);
            }

            $this->audit->log('enrollment.'.$status, $fresh, null, ['course_id' => $fresh->course_id, 'user_id' => $fresh->user_id], $admin);

            return $freedSeat ? 'freed' : true;
        });

        if (! $done) {
            return false;
        }
        if ($done === 'freed') {
            $this->promoteWaitlist($request->course()->first());
        }

        $request->refresh()->load('student', 'course');
        $student = $request->student;
        $approved = $status === CourseEnrollmentRequest::APPROVED;

        $this->notifications->forgetSubject('enrollment_request', (int) $request->getKey());
        $this->notifications->notify(
            $student,
            'enrollment_decision',
            $approved ? '"'.$request->course->title.'" কোর্সে আপনার ভর্তি অনুমোদিত হয়েছে' : '"'.$request->course->title.'" কোর্সে ভর্তির আবেদন গ্রহণ করা হয়নি',
            $note,
            $request->course->requiresEnrollment() ? route('courses.show', $request->course) : route('student.courses.index'),
            'enrollment_decision',
            (int) $request->getKey(),
        );

        if (filled($student->email)) {
            try {
                Mail::to($student->email)->send(new AccountMail(
                    mailSubject: ($approved ? 'ভর্তি অনুমোদিত — ' : 'ভর্তির আবেদন — ').$request->course->title,
                    headline: $approved ? 'আপনার ভর্তি অনুমোদিত হয়েছে' : 'ভর্তির আবেদন গ্রহণ করা হয়নি',
                    recipientName: $student->name,
                    lines: array_values(array_filter([
                        $approved
                            ? '"'.$request->course->title.'" কোর্সে আপনাকে ভর্তি করা হয়েছে। এখন থেকে এই কোর্সের পাঠ দেখতে ও পরীক্ষায় অংশ নিতে পারবেন।'
                            : '"'.$request->course->title.'" কোর্সে আপনার ভর্তির আবেদন এবার গ্রহণ করা হয়নি। প্রয়োজনে উস্তাযের সাথে বার্তায় যোগাযোগ করুন।',
                        $note ? 'মন্তব্য: '.$note : null,
                        $approved && filled($request->course->group_link) ? 'কোর্সের গ্রুপে যোগ দিন: '.$request->course->group_link : null,
                    ])),
                    buttonUrl: $request->course->requiresEnrollment() ? route('courses.show', $request->course) : route('student.courses.index'),
                    buttonLabel: $approved ? 'কোর্স শুরু করুন' : 'কোর্স পেজ দেখুন',
                ));
            } catch (\Throwable $e) {
                Log::warning('Enrolment decision mail could not be sent', ['user_id' => $student->id, 'error' => $e::class]);
            }
        }

        return true;
    }

    /**
     * Enrol the given students (non-students and unknown ids are ignored). Returns how many were added.
     *
     * @param  list<int>  $userIds
     */
    public function enroll(Course $course, array $userIds, User $actor): int
    {
        $ids = User::query()->students()->whereIn('id', $userIds)->pluck('id');
        $already = $course->students()->pluck('users.id');
        $new = $ids->diff($already)->values();

        if ($new->isNotEmpty()) {
            $course->students()->attach($new->mapWithKeys(fn ($id) => [$id => ['enrolled_at' => now()]])->all());
            $this->audit->log('course.enrolled', $course, null, ['students' => $new->count()], $actor);
        }

        return $new->count();
    }

    public function unenroll(Course $course, User $student, User $actor): void
    {
        if ($course->students()->detach($student->getKey()) > 0) {
            $this->audit->log('course.unenrolled', $course, ['student_id' => $student->getKey()], null, $actor);
        }
    }

    /**
     * Enrol everyone who has sat an official exam of this course — the quickest way to fill a
     * course that was running before enrolment existed. Returns how many were added.
     */
    public function enrollExamParticipants(Course $course, User $actor): int
    {
        $ids = DB::table('quiz_attempts')
            ->join('quizzes', 'quizzes.id', '=', 'quiz_attempts.quiz_id')
            ->where('quizzes.course_id', $course->getKey())
            ->where('quiz_attempts.kind', QuizAttempt::KIND_OFFICIAL)
            ->distinct()
            ->pluck('quiz_attempts.user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return $this->enroll($course, $ids, $actor);
    }

    /**
     * A seat came free (a pending registration was rejected): move the oldest waiting-list registrations up to
     * "pending" while seats remain, and tell each student their registration is now being checked.
     */
    private function promoteWaitlist(?Course $course): void
    {
        if ($course === null || ! $course->seats) {
            return;
        }

        $promoted = DB::transaction(function () use ($course) {
            $course = Course::query()->lockForUpdate()->find($course->getKey());
            $left = (int) $course->seatsLeft();
            if ($left < 1) {
                return collect();
            }

            $rows = CourseEnrollmentRequest::query()->lockForUpdate()
                ->where('course_id', $course->getKey())->where('status', CourseEnrollmentRequest::WAITLISTED)
                ->oldest()->oldest('id')->limit($left)->get();
            foreach ($rows as $row) {
                $row->forceFill(['status' => CourseEnrollmentRequest::PENDING])->save();
                $this->audit->log('enrollment.promoted', $row, null, ['course_id' => $course->getKey()], null);
            }

            return $rows;
        });

        foreach ($promoted as $row) {
            $this->notifications->notify(
                $row->student,
                'enrollment_decision',
                '"'.$course->title.'" কোর্সে আসন খালি হয়েছে — আপনার রেজিস্ট্রেশন এখন যাচাই হচ্ছে',
                null,
                route('courses.register', $course),
                'enrollment_decision',
                (int) $row->getKey(),
            );
        }
    }
}
