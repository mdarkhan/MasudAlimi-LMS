<?php

namespace App\Services\Courses;

use App\Mail\AccountMail;
use App\Mail\RegistrationMail;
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
     * Registration for a course that takes registrations (owner 2026-12-20, round 2 2026-12-21): the student's
     * Telegram/WhatsApp number, their gender when the course needs it (saved on the account once), and either how
     * the fee was paid (the account paid to, the app, sender number, transaction id, amount and date — checked by
     * staff) or a scholarship request with the percentage hoped for and a reason (no payment yet: once the ustaz
     * grants a percentage below 100 the row becomes payment_due and the student pays the rest — payDue()).
     * Refused when registration is not open (switch + deadline, server clock), the course is for the other gender,
     * the student is already enrolled or waiting, or the transaction id was already given in another registration.
     * When every seat (for their gender, if seats are counted per gender) is taken the row is waitlisted. Staff are
     * told by bell and email; the student gets a "we received it" mail.
     *
     * @param  array<string, mixed>  $data  phone, gender?, payment_account_id?, payment_method?, payer_number?, trx_id?,
     *                                      amount?, paid_on?, scholarship?, scholarship_percent?, message?
     *
     * @throws ValidationException
     */
    public function register(User $student, Course $course, array $data): CourseEnrollmentRequest
    {
        // The gender is a fact about the person: saved on the account first (once), even if this course then refuses it.
        if ($student->gender === null && $course->needsGender()) {
            $gender = in_array($data['gender'] ?? null, User::GENDERS, true) ? $data['gender'] : null;
            if ($gender === null) {
                throw ValidationException::withMessages(['gender' => __('registration.gender_required')]);
            }
            $student->forceFill(['gender' => $gender])->save();
            $this->audit->log('student.gender_set', $student, null, ['gender' => $gender], $student);
        }

        $request = DB::transaction(function () use ($student, $course, $data) {
            // Lock the course row so two last-seat registrations are counted one after the other.
            $course = Course::query()->lockForUpdate()->findOrFail($course->getKey());

            if (! $course->registrationOpenAt()) {
                throw ValidationException::withMessages(['course' => __('registration.closed')]);
            }
            if ($course->students()->whereKey($student->getKey())->exists()) {
                throw ValidationException::withMessages(['course' => __('registration.already_enrolled')]);
            }

            $gender = $student->gender;
            if (! $course->allowsGender($gender)) {
                throw ValidationException::withMessages(['course' => __('registration.only_'.$course->onlyGender())]);
            }

            $row = CourseEnrollmentRequest::query()->lockForUpdate()
                ->firstOrNew(['user_id' => $student->getKey(), 'course_id' => $course->getKey()]);
            if ($row->exists && $row->isOpen()) {
                throw ValidationException::withMessages(['course' => __('enrollment.already_pending')]);
            }

            $fee = $course->hasFee() ? (int) $course->fee : null;
            $scholarship = $fee !== null && ! empty($data['scholarship']);
            $percent = $scholarship ? max(1, min(100, (int) ($data['scholarship_percent'] ?? 100))) : null;
            // A scholarship request carries no payment: the ustaz decides the percentage first (then the rest is paid).
            $paid = $fee !== null && ! $scholarship;

            $payment = $paid ? $this->paymentFields($course, $data, $row->exists ? (int) $row->getKey() : null) : [
                'payment_account_id' => null, 'payment_method' => null, 'payment_via' => null, 'payer_number' => null, 'trx_id' => null,
                'amount' => null, 'paid_on' => null,
            ];

            $left = $course->seatsLeft($gender);

            $row->fill([
                'status' => $left !== null && $left <= 0 ? CourseEnrollmentRequest::WAITLISTED : CourseEnrollmentRequest::PENDING,
                'message' => trim((string) ($data['message'] ?? '')) ?: null,
                'phone' => trim((string) $data['phone']),
                'course_fee' => $fee,
                'scholarship' => $scholarship,
                'scholarship_percent' => $percent,
                'scholarship_granted' => null,
                'decided_by' => null, 'decided_at' => null, 'decision_note' => null,
            ] + $payment)->save();

            return $row;
        });

        $this->audit->log('enrollment.registered', $request, null, [
            'course_id' => $course->getKey(), 'status' => $request->status, 'scholarship' => $request->scholarship,
            'amount' => $request->amount,
        ], $student);

        $this->tellStaff($student, $course, $request);
        $this->mailStudent($request, 'received');

        return $request;
    }

    /**
     * The checked payment columns of a paid registration: the account must be one this course shows (when it shows
     * any), every field present, the amount positive, the date not in the future, and the transaction id not used
     * in any other live registration (any course — a TrxID belongs to one payment).
     *
     * @throws ValidationException
     */
    private function paymentFields(Course $course, array $data, ?int $ignoreId): array
    {
        $cash = ($data['payment_method'] ?? null) === CourseEnrollmentRequest::CASH;
        $accounts = $course->paymentAccounts();
        $accountId = (int) ($data['payment_account_id'] ?? 0) ?: null;
        if (! $cash && $accounts->isNotEmpty() && ! $accounts->contains('id', $accountId)) {
            throw ValidationException::withMessages(['payment_account_id' => __('registration.account_required')]);
        }
        if ($cash || $accounts->isEmpty()) {
            $accountId = null;   // cash goes to the ustaz in person, not to an account
        }

        // Cash: the receipt number (Bengali digits accepted); otherwise the transaction id.
        $trx = strtoupper(preg_replace('/\s+/', '', \App\Services\Import\BengaliText::toLatinDigits((string) ($data['trx_id'] ?? ''))));
        $amount = (int) ($data['amount'] ?? 0);
        if ($trx === '' || blank($data['payment_method'] ?? null) || (! $cash && blank($data['payer_number'] ?? null))
            || $amount < 1 || blank($data['paid_on'] ?? null)) {
            throw ValidationException::withMessages(['trx_id' => __($cash ? 'registration.cash_required' : 'registration.payment_required')]);
        }
        $this->assertTrxFree($trx, $ignoreId, $cash);
        // "অন্যান্য" names the channel; "ব্যাংক অ্যাপ" names the bank.
        $other = in_array($data['payment_method'], CourseEnrollmentRequest::NAMED_METHODS, true);
        if ($other && blank($data['payment_via'] ?? null)) {
            throw ValidationException::withMessages(['payment_via' => __($data['payment_method'] === 'bank' ? 'registration.bank_required' : 'registration.via_required')]);
        }

        return [
            'payment_account_id' => $accountId,
            'payment_method' => $data['payment_method'],
            'payment_via' => $other ? mb_substr(trim((string) $data['payment_via']), 0, 60) : null,
            'payer_number' => $cash ? null : trim((string) $data['payer_number']),
            'trx_id' => $trx,
            'amount' => $amount,
            'paid_on' => $data['paid_on'],
        ];
    }

    /**
     * A transaction id may be given once across every live registration; a cash receipt number once among cash
     * payments (the two number series are apart).
     *
     * @throws ValidationException
     */
    private function assertTrxFree(string $trx, ?int $ignoreId, bool $cash = false): void
    {
        $used = CourseEnrollmentRequest::query()->where('trx_id', $trx)
            ->where('status', '!=', CourseEnrollmentRequest::REJECTED)
            ->when($cash, fn ($q) => $q->where('payment_method', CourseEnrollmentRequest::CASH),
                fn ($q) => $q->where(fn ($w) => $w->whereNull('payment_method')->orWhere('payment_method', '!=', CourseEnrollmentRequest::CASH)))
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();
        if ($used) {
            throw ValidationException::withMessages(['trx_id' => __($cash ? 'registration.receipt_used' : 'registration.trx_used')]);
        }
    }

    /**
     * The student pays the rest of the fee after a scholarship below 100 % was granted (status payment_due). Same
     * payment checks as the registration form; the row goes back to "pending" for staff to check the payment.
     *
     * @throws ValidationException
     */
    public function payDue(User $student, Course $course, array $data): CourseEnrollmentRequest
    {
        $request = DB::transaction(function () use ($student, $course, $data) {
            $row = CourseEnrollmentRequest::query()->lockForUpdate()
                ->where('user_id', $student->getKey())->where('course_id', $course->getKey())->first();
            if ($row === null || $row->status !== CourseEnrollmentRequest::PAYMENT_DUE) {
                throw ValidationException::withMessages(['course' => __('registration.nothing_to_pay')]);
            }

            $row->fill(['status' => CourseEnrollmentRequest::PENDING]
                + $this->paymentFields($course, $data, (int) $row->getKey()))->save();

            return $row;
        });

        $this->audit->log('enrollment.paid', $request, null, ['course_id' => $course->getKey(), 'amount' => $request->amount], $student);
        $this->tellStaff($student, $course, $request);
        $this->mailStudent($request, 'received');

        return $request;
    }

    /**
     * Super admin only (owner 2026-12-21): correct a registration's contact / payment details when the student typed
     * something wrong (a sender number, a transaction id, the amount…). The same checks as on the form; the change
     * is audited with the old and new values.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function correct(CourseEnrollmentRequest $request, User $admin, array $data): void
    {
        DB::transaction(function () use ($request, $admin, $data) {
            $row = CourseEnrollmentRequest::query()->lockForUpdate()->findOrFail($request->getKey());
            $fields = ['phone', 'payment_account_id', 'payment_method', 'payment_via', 'payer_number', 'trx_id', 'amount', 'paid_on', 'scholarship_percent', 'scholarship_granted'];
            $before = $row->only($fields);

            $cash = ($data['payment_method'] ?? null) === CourseEnrollmentRequest::CASH;
            $trx = strtoupper(preg_replace('/\s+/', '', \App\Services\Import\BengaliText::toLatinDigits((string) ($data['trx_id'] ?? ''))));
            if ($trx !== '') {
                $this->assertTrxFree($trx, (int) $row->getKey(), $cash);
            }

            $row->forceFill([
                'phone' => trim((string) ($data['phone'] ?? $row->phone)) ?: $row->phone,
                'payment_account_id' => (int) ($data['payment_account_id'] ?? 0) ?: null,
                'payment_method' => $data['payment_method'] ?? null,
                'payment_via' => in_array($data['payment_method'] ?? null, CourseEnrollmentRequest::NAMED_METHODS, true) ? (trim((string) ($data['payment_via'] ?? '')) ?: null) : null,
                'payer_number' => trim((string) ($data['payer_number'] ?? '')) ?: null,
                'trx_id' => $trx ?: null,
                'amount' => isset($data['amount']) && $data['amount'] !== '' ? (int) $data['amount'] : null,
                'paid_on' => $data['paid_on'] ?? null,
                'scholarship_percent' => $row->scholarship ? max(1, min(100, (int) ($data['scholarship_percent'] ?? $row->scholarship_percent ?? 100))) : null,
                'scholarship_granted' => $row->scholarship && filled($data['scholarship_granted'] ?? null)
                    ? max(0, min(100, (int) $data['scholarship_granted'])) : $row->scholarship_granted,
            ])->save();

            $this->audit->log('enrollment.corrected', $row, $before, $row->only($fields), $admin);
        });
    }

    /** Bell + email to the staff who manage courses about a new request / registration. */
    private function tellStaff(User $student, Course $course, CourseEnrollmentRequest $request): void
    {
        $kind = match (true) {
            $request->status === CourseEnrollmentRequest::WAITLISTED => 'অপেক্ষমাণ তালিকায় রেজিস্ট্রেশন করেছেন',
            $request->scholarship_granted !== null => 'বৃত্তির পর বাকি ফি পরিশোধ করেছেন',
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

        $payment = implode(' · ', array_filter([
            $request->scholarship ? 'বৃত্তির আবেদন '.($request->scholarship_percent ?? 100).'%' : null,
            filled($request->trx_id) ? implode(' · ', array_filter([
                $request->amount ? '৳'.number_format($request->amount) : null,
                $request->account?->label,
                $request->methodLabel(),
                $request->payer_number,
                ($request->isCash() ? 'রসিদ নং ' : 'TrxID ').$request->trx_id,
            ])) : null,
        ])) ?: null;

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
    /**
     * Approve. For a scholarship request that carries no payment yet, $granted is the percentage the ustaz gives (default:
     * what was asked): 100 % enrols at once; less makes the row payment_due — the student pays the rest, then staff
     * approve that payment like any other.
     */
    public function approve(CourseEnrollmentRequest $request, User $admin, ?string $note = null, ?int $granted = null): bool
    {
        return $this->decide($request, $admin, CourseEnrollmentRequest::APPROVED, $note, $granted);
    }

    public function reject(CourseEnrollmentRequest $request, User $admin, ?string $note = null): bool
    {
        return $this->decide($request, $admin, CourseEnrollmentRequest::REJECTED, $note);
    }

    private function decide(CourseEnrollmentRequest $request, User $admin, string $status, ?string $note, ?int $granted = null): bool
    {
        $note = trim((string) $note) ?: null;

        $done = DB::transaction(function () use ($request, $admin, $status, $note, $granted) {
            $fresh = CourseEnrollmentRequest::query()->lockForUpdate()->find($request->getKey());
            if ($fresh === null || ! $fresh->isOpen()) {
                return false;
            }
            $freedSeat = $status === CourseEnrollmentRequest::REJECTED
                && in_array($fresh->status, [CourseEnrollmentRequest::PENDING, CourseEnrollmentRequest::PAYMENT_DUE], true);

            // A scholarship request without a payment: the ustaz grants a percentage first.
            if ($status === CourseEnrollmentRequest::APPROVED && $fresh->scholarship && blank($fresh->trx_id)) {
                if ($fresh->status === CourseEnrollmentRequest::PAYMENT_DUE) {
                    return false;   // waiting for the student's payment — nothing to approve yet
                }
                $percent = max(1, min(100, $granted ?? (int) ($fresh->scholarship_percent ?? 100)));
                if ($percent < 100 && $fresh->course_fee) {
                    $fresh->forceFill([
                        'status' => CourseEnrollmentRequest::PAYMENT_DUE, 'scholarship_granted' => $percent,
                        'decided_by' => $admin->getKey(), 'decided_at' => now(), 'decision_note' => $note,
                    ])->save();
                    $this->audit->log('enrollment.scholarship_granted', $fresh, null, ['course_id' => $fresh->course_id, 'percent' => $percent], $admin);

                    return 'scholarship';
                }
                $fresh->scholarship_granted = 100;
            }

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

        $kind = match (true) {
            $done === 'scholarship' => 'scholarship',
            $status === CourseEnrollmentRequest::APPROVED => 'approved',
            default => 'rejected',
        };
        $this->tellStudent($request->refresh(), $kind, $note);

        return true;
    }

    /**
     * Super admin only (owner 2026-12-21): change a decision that was made by mistake — a rejected registration is
     * approved (the student is enrolled, gets the receipt) or an approved one is cancelled (the student is taken off
     * the course and told; a freed seat moves the waiting list up). Audited with the old and new status.
     */
    public function changeDecision(CourseEnrollmentRequest $request, User $admin, string $status, ?string $note): bool
    {
        $note = trim((string) $note) ?: null;

        $done = DB::transaction(function () use ($request, $admin, $status, $note) {
            $fresh = CourseEnrollmentRequest::query()->lockForUpdate()->find($request->getKey());
            $allowed = [CourseEnrollmentRequest::APPROVED, CourseEnrollmentRequest::REJECTED];
            if ($fresh === null || ! in_array($fresh->status, $allowed, true) || ! in_array($status, $allowed, true) || $fresh->status === $status) {
                return false;
            }
            $before = $fresh->status;

            $fresh->forceFill([
                'status' => $status, 'decided_by' => $admin->getKey(), 'decided_at' => now(), 'decision_note' => $note,
            ])->save();

            $student = $fresh->student;
            if ($status === CourseEnrollmentRequest::APPROVED) {
                $this->enroll($fresh->course, [(int) $fresh->user_id], $admin);
            } elseif ($student !== null) {
                $this->unenroll($fresh->course, $student, $admin);
            }

            $this->audit->log('enrollment.decision_changed', $fresh, ['status' => $before], ['status' => $status, 'note' => $note], $admin);

            return $status === CourseEnrollmentRequest::REJECTED ? 'freed' : true;
        });

        if (! $done) {
            return false;
        }
        if ($done === 'freed') {
            $this->promoteWaitlist($request->course()->first());
        }

        $this->tellStudent($request->refresh(), $status === CourseEnrollmentRequest::APPROVED ? 'approved' : 'revoked', $note);

        return true;
    }

    /** Bell + mail to the student about a decision. Registration courses get the receipt-style mail. */
    private function tellStudent(CourseEnrollmentRequest $request, string $kind, ?string $note): void
    {
        $request->load('student', 'course', 'account');
        $student = $request->student;
        $course = $request->course;
        if ($student === null || $course === null) {
            return;
        }
        $approved = $kind === 'approved';

        $this->notifications->forgetSubject('enrollment_request', (int) $request->getKey());
        $this->notifications->notify(
            $student,
            'enrollment_decision',
            match ($kind) {
                'approved' => '"'.$course->title.'" কোর্সে আপনার ভর্তি অনুমোদিত হয়েছে',
                'scholarship' => '"'.$course->title.'" — আপনার '.bn($request->scholarship_granted).'% বৃত্তি মঞ্জুর হয়েছে, বাকি ফি পরিশোধ করুন',
                'revoked' => '"'.$course->title.'" কোর্সে আপনার রেজিস্ট্রেশন বাতিল করা হয়েছে',
                default => '"'.$course->title.'" কোর্সে ভর্তির আবেদন গ্রহণ করা হয়নি',
            },
            $note,
            $kind === 'scholarship' ? route('courses.register', $course)
                : ($course->requiresEnrollment() ? route('courses.show', $course) : route('student.courses.index')),
            'enrollment_decision',
            (int) $request->getKey(),
        );

        if ($course->requiresEnrollment()) {
            $this->mailStudent($request, $kind);

            return;
        }

        if (filled($student->email)) {
            try {
                Mail::to($student->email)->send(new AccountMail(
                    mailSubject: ($approved ? 'ভর্তি অনুমোদিত — ' : 'ভর্তির আবেদন — ').$course->title,
                    headline: $approved ? 'আপনার ভর্তি অনুমোদিত হয়েছে' : 'ভর্তির আবেদন গ্রহণ করা হয়নি',
                    recipientName: $student->name,
                    lines: array_values(array_filter([
                        $approved
                            ? '"'.$course->title.'" কোর্সে আপনাকে ভর্তি করা হয়েছে। এখন থেকে এই কোর্সের পাঠ দেখতে ও পরীক্ষায় অংশ নিতে পারবেন।'
                            : '"'.$course->title.'" কোর্সে আপনার ভর্তির আবেদন এবার গ্রহণ করা হয়নি। প্রয়োজনে উস্তাযের সাথে বার্তায় যোগাযোগ করুন।',
                        $note ? 'মন্তব্য: '.$note : null,
                        $approved && filled($course->group_link) ? 'কোর্সের গ্রুপে যোগ দিন: '.$course->group_link : null,
                    ])),
                    buttonUrl: route('student.courses.index'),
                    buttonLabel: $approved ? 'কোর্স শুরু করুন' : 'কোর্স পেজ দেখুন',
                ));
            } catch (\Throwable $e) {
                Log::warning('Enrolment decision mail could not be sent', ['user_id' => $student->id, 'error' => $e::class]);
            }
        }
    }

    /** The registration mail (received / approved receipt / rejected / revoked) to the student's own address. */
    private function mailStudent(CourseEnrollmentRequest $request, string $kind): void
    {
        $request->loadMissing('student', 'course', 'account');
        $email = $request->student?->email;
        if (blank($email)) {
            return;
        }
        try {
            Mail::to($email)->send(new RegistrationMail($request, $kind));
        } catch (\Throwable $e) {
            Log::warning('Registration mail could not be sent', ['request_id' => $request->getKey(), 'kind' => $kind, 'error' => $e::class]);
        }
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
     * A seat came free (a pending registration was rejected or an approval cancelled): move the oldest waiting-list
     * registrations up to "pending" while seats remain — for seats per gender, a seat of the person's own gender —
     * and tell each student their registration is now being checked.
     */
    private function promoteWaitlist(?Course $course): void
    {
        if ($course === null || (! $course->seats && ! $course->hasGenderSeats())) {
            return;
        }

        $promoted = DB::transaction(function () use ($course) {
            $course = Course::query()->lockForUpdate()->find($course->getKey());
            $rows = CourseEnrollmentRequest::query()->lockForUpdate()->with('student:id,gender')
                ->where('course_id', $course->getKey())->where('status', CourseEnrollmentRequest::WAITLISTED)
                ->oldest()->oldest('id')->get();

            $moved = collect();
            foreach ($rows as $row) {
                $left = $course->seatsLeft($course->hasGenderSeats() ? $row->student?->gender : null);
                if ($left !== null && $left < 1) {
                    continue;
                }
                $row->forceFill(['status' => CourseEnrollmentRequest::PENDING])->save();
                $this->audit->log('enrollment.promoted', $row, null, ['course_id' => $course->getKey()], null);
                $moved->push($row);
            }

            return $moved;
        });

        foreach ($promoted as $row) {
            $this->notifications->notify(
                $row->student()->first(),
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
