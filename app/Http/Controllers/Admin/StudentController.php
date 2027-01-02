<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StudentStoreRequest;
use App\Http\Requests\Admin\StudentUpdateRequest;
use App\Mail\TemporaryPasswordMail;
use App\Models\Conversation;
use App\Models\CourseEnrollmentRequest;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\StudentRegistrationService;
use App\Services\Import\BengaliText;
use App\Services\Students\StudentAdmissionService;
use App\Services\Students\StudentPurgeService;
use App\Support\PerPage;
use App\Support\StudentSort;
use App\Support\TemporaryPassword;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse as BaseStreamedResponse;

class StudentController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = $request->query('status');
        [$sort, $dir] = StudentSort::resolve($request);

        $gender = $request->query('gender');
        $query = $this->filteredQuery($search, $status, $gender);
        StudentSort::apply($query, $sort, $dir);

        $students = $query->paginate(PerPage::resolve($request))->withQueryString();
        $noGender = User::query()->students()->whereNull('gender')->count();

        return view('admin.students.index', compact('students', 'search', 'status', 'gender', 'sort', 'dir', 'noGender'));
    }

    /**
     * Filtered CSV export (owner 2026-12-21: every detail of the student, not only the list columns): identity, names in
     * both languages, gender, guardian, contact, status, access, sign-up, dates, points and enrolled courses.
     */
    public function export(Request $request): BaseStreamedResponse
    {
        $query = $this->filteredQuery(trim((string) $request->query('q', '')), $request->query('status'), $request->query('gender'))
            ->with('enrolledCourses:id,title')->orderByRaw('CAST(roll AS UNSIGNED)')->orderBy('roll');

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");   // BOM so Excel reads Bengali (utf8mb4) correctly
            fputcsv($out, ['Roll', 'Name', 'Name (English)', 'Gender', 'Guardian', 'Guardian (English)', 'Email', 'Email verified',
                'Phone', 'Status', 'Points', 'Course access', 'Signed up via', 'Enrolled courses', 'Joined', 'Last login']);
            $query->chunk(500, function ($chunk) use ($out) {
                foreach ($chunk as $s) {
                    fputcsv($out, array_map('csv_safe', [
                        $s->roll, $s->name, $s->name_en, $s->gender ? __('registration.gender_'.$s->gender) : '',
                        $s->guardian_name, $s->guardian_name_en, $s->email, $s->email_verified_at ? 'yes' : '',
                        $s->phone, $s->status, $s->points_balance, $s->course_access, $s->signup_method ?? 'admin',
                        $s->enrolledCourses->pluck('title')->implode(' | '),
                        $s->created_at?->format('Y-m-d'), $s->last_login_at?->format('Y-m-d H:i'),
                    ]));
                }
            });
            fclose($out);
        }, 'students-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Search: name (Bengali or English), roll (Bengali or Latin digits), email, phone, guardian.
     *
     * @return Builder<User>
     */
    private function filteredQuery(string $search, ?string $status, ?string $gender = null)
    {
        $latin = BengaliText::toLatinDigits($search);

        return User::query()->students()
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$search}%")
                ->orWhere('name_en', 'like', "%{$search}%")
                ->orWhere('roll', 'like', '%'.$latin.'%')
                ->orWhere('email', 'like', '%'.$search.'%')
                ->orWhere('phone', 'like', '%'.$latin.'%')
                ->orWhere('guardian_name', 'like', "%{$search}%")
                ->orWhere('guardian_name_en', 'like', "%{$search}%")))
            ->when(in_array($status, ['active', 'suspended', 'archived'], true), fn ($q) => $q->where('status', $status))
            ->when(in_array($gender, User::GENDERS, true), fn ($q) => $q->where('gender', $gender))
            ->when($gender === 'none', fn ($q) => $q->whereNull('gender'));
    }

    /** One click on the list (owner 2026-12-21): set a student's gender (accounts from before gender was asked). */
    public function setGender(Request $request, User $student): RedirectResponse
    {
        $this->ensureStudent($student);
        $data = $request->validate(['gender' => ['required', Rule::in(User::GENDERS)]]);
        $before = $student->gender;
        $student->forceFill(['gender' => $data['gender']])->save();
        $this->audit->log('student.gender_set', $student, ['gender' => $before], ['gender' => $data['gender']]);

        return back()->with('success', __('students.gender_saved', ['name' => $student->display_name]));
    }

    /** Set the gender of the ticked students at once. */
    public function bulkGender(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['integer'],
            'gender' => ['required', Rule::in(User::GENDERS)],
        ]);
        $count = User::query()->students()->whereIn('id', $data['student_ids'])->update(['gender' => $data['gender']]);
        $this->audit->log('student.bulk_gender_set', after: ['students' => $count, 'gender' => $data['gender']]);

        return back()->with('success', __('students.bulk_gender_saved', ['n' => bn($count)]));
    }

    /** The one page for a new student: the account and, when staff may manage courses, the course and its fee. */
    public function create(Request $request, StudentRegistrationService $registration): View
    {
        $withCourse = StudentStoreRequest::withCourse($request->user());
        $courses = $withCourse ? StudentAdmissionService::courses() : collect();

        return view('admin.students.create', [
            'withCourse' => $withCourse,
            'courses' => $courses,
            'nextRoll' => $registration->nextRoll(),
            'rules' => StudentAdmissionService::formRules($courses),
            'methods' => StudentAdmissionService::methods(),
        ]);
    }

    /** Is this roll still free? Asked while staff type it, so a used roll shows before the rest is filled in. */
    public function rollCheck(Request $request): JsonResponse
    {
        $roll = trim((string) User::normaliseRoll(mb_substr((string) $request->query('roll'), 0, 50)));
        $holder = $roll === '' ? null : User::query()->where('roll', $roll)->first(['id', 'name', 'name_en']);

        return response()->json(['taken' => $holder !== null, 'message' => match (true) {
            $roll === '' => '',
            $holder === null => __('admission.roll_free', ['roll' => bn($roll)]),
            $request->user()->hasPermission('students.view') => __('admission.roll_taken_by', ['roll' => bn($roll), 'name' => $holder->display_name]),
            default => __('admission.roll_taken', ['roll' => bn($roll)]),
        }]);
    }

    public function store(StudentStoreRequest $request, StudentAdmissionService $admissions): RedirectResponse
    {
        $done = $admissions->admit($request->validated(), $request->user());
        $student = $done['student'];

        // Shown once, like every temporary password: flashed for the slip, never stored or logged in plain text.
        return redirect()->route('admin.students.create')->with('admitted', [
            'id' => $student->getKey(), 'name' => $student->name, 'roll' => $student->roll, 'phone' => $student->phone,
            'password' => $done['password'], 'temporary' => $student->force_password_change, 'course' => $done['course']?->title, 'status' => $done['status'],
        ]);
    }

    public function show(User $student): View
    {
        $this->ensureStudent($student);

        $student->load(['pointTransactions' => fn ($q) => $q->with('performedBy')->latest('id')->limit(10)]);

        $attempts = $student->quizAttempts()
            ->with('quiz')
            ->where('kind', 'official')
            ->latest('id')
            ->limit(10)
            ->get();

        // Existing thread only — visiting a profile must never silently create one
        // (MessageService::threadFor is reserved for an admin who actually writes in).
        $conversation = Conversation::query()->where('user_id', $student->id)->first();

        // Courses (owner 2026-12-27): the ones the student is on, with how they attend and the approved registration's receipt, and
        // registrations still waiting (pending / waiting list / rest of the fee due).
        $courses = $student->enrolledCourses()->withPivot('attendance')->orderBy('is_free')->orderBy('sort_order')->get(['courses.id', 'title', 'slug', 'is_free']);
        $registrations = CourseEnrollmentRequest::query()->where('user_id', $student->getKey())
            ->with('course:id,title')->latest('id')->get()->keyBy('course_id');

        $presence = \App\Support\Features::on('presence') && auth()->user()->hasPermission('presence.manage')
            ? app(\App\Services\Attendance\PresenceOverview::class)->forStudent($student) : collect();

        return view('admin.students.show', compact('student', 'attempts', 'conversation', 'courses', 'registrations', 'presence'));
    }

    public function edit(User $student): View
    {
        $this->ensureStudent($student);

        return view('admin.students.edit', compact('student'));
    }

    public function update(StudentUpdateRequest $request, User $student): RedirectResponse
    {
        $this->ensureStudent($student);

        $fields = ['roll', 'name', 'name_en', 'guardian_name', 'guardian_name_en', 'gender', 'email', 'phone', 'course_access'];
        $before = $student->only($fields);
        $data = $request->validated();
        // course_access is not mass-assignable: only this staff form may change it.
        $student->fill(collect($data)->except('course_access')->all());
        $student->forceFill(['course_access' => $data['course_access'] ?? $student->course_access])->save();

        $this->audit->log('student.updated', $student,
            before: $before,
            after: $student->only($fields),
        );

        return redirect()->route('admin.students.show', $student)
            ->with('success', 'শিক্ষার্থীর তথ্য আপডেট করা হয়েছে।');
    }

    /**
     * Suspend / reactivate / archive. Suspending or archiving also drops the
     * student's active sessions so a blocked account cannot keep browsing.
     */
    public function updateStatus(Request $request, User $student): RedirectResponse
    {
        $this->ensureStudent($student);

        $data = $request->validate([
            'status' => ['required', Rule::in([User::STATUS_ACTIVE, User::STATUS_SUSPENDED, User::STATUS_ARCHIVED])],
        ]);

        if ($student->id === $request->user()->id) {
            throw ValidationException::withMessages(['status' => 'আপনি নিজের অ্যাকাউন্টের স্ট্যাটাস পরিবর্তন করতে পারবেন না।']);
        }

        $before = $student->status;
        $student->forceFill(['status' => $data['status']])->save();

        if ($data['status'] !== User::STATUS_ACTIVE) {
            DB::table('sessions')->where('user_id', $student->id)->delete();
            $student->rotateRememberToken();
        }

        $this->audit->log('student.status_changed', $student,
            before: ['status' => $before],
            after: ['status' => $student->status],
        );

        return back()->with('success', 'শিক্ষার্থীর স্ট্যাটাস পরিবর্তন করা হয়েছে।');
    }

    /**
     * Bulk suspend / reactivate / archive. The same session-kill rule as the single-
     * student path applies; the acting admin is silently excluded from the selection
     * (never suspend yourself via a bulk sweep) rather than rejecting the whole batch.
     */
    public function bulkStatus(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['integer'],
            'status' => ['required', Rule::in([User::STATUS_ACTIVE, User::STATUS_SUSPENDED, User::STATUS_ARCHIVED])],
        ]);

        $students = User::query()->students()
            ->whereIn('id', $data['student_ids'])
            ->where('id', '!=', $request->user()->id)
            ->get();

        DB::transaction(function () use ($students, $data) {
            foreach ($students as $student) {
                $student->forceFill(['status' => $data['status']])->save();

                if ($data['status'] !== User::STATUS_ACTIVE) {
                    DB::table('sessions')->where('user_id', $student->id)->delete();
                    $student->rotateRememberToken();
                }
            }
        });

        $this->audit->log('student.bulk_status_changed', after: [
            'students' => $students->count(), 'status' => $data['status'],
        ]);

        return back()->with('success', $students->count().' জন শিক্ষার্থীর স্ট্যাটাস পরিবর্তন করা হয়েছে।');
    }

    /**
     * Issue a temporary password, force a change at next login, and end existing
     * sessions. The plaintext is shown once for delivery and never persisted.
     */
    public function resetPassword(Request $request, User $student): RedirectResponse
    {
        $this->ensureStudent($student);

        $temp = TemporaryPassword::generate();

        $student->forceFill([
            'password' => Hash::make($temp),
            'force_password_change' => true,
        ])->save();

        DB::table('sessions')->where('user_id', $student->id)->delete();
        $student->rotateRememberToken();

        // Also mail it to the student's own address (owner decision 2026-12-04). Synchronous, never
        // queued or logged; a failed send only changes the notice — the reset itself stands.
        $mailed = 'none';
        if (filled($student->email)) {
            try {
                Mail::to($student->email)->send(new TemporaryPasswordMail($student->name, (string) $student->roll, $temp, PasswordResetController::tempLinkFor($student)));
                $mailed = 'sent';
            } catch (\Throwable $e) {
                Log::warning('Temporary password mail could not be sent', ['user_id' => $student->id, 'error' => $e::class]);
                $mailed = 'failed';
            }
        }

        $this->audit->log('student.password_reset', $student, after: ['emailed' => $mailed === 'sent']);

        return back()
            ->with('success', 'নতুন অস্থায়ী পাসওয়ার্ড তৈরি করা হয়েছে। এটি শিক্ষার্থীকে জানিয়ে দিন।')
            ->with('temp_password', $temp)
            ->with('temp_password_mail', ['status' => $mailed, 'email' => $student->email]);
    }

    /**
     * Super admin only (route-gated): delete a student account for good — see StudentPurgeService.
     * The roll must be typed back (Bengali or Latin digits), so a real student cannot vanish by a stray click.
     */
    public function purge(Request $request, User $student, StudentPurgeService $purger): RedirectResponse
    {
        $this->ensureStudent($student);
        $request->validate(['confirm_roll' => ['required', 'string', 'max:50']]);

        if (User::normaliseRoll((string) $request->input('confirm_roll')) !== User::normaliseRoll((string) $student->roll)) {
            return back()->withErrors(['confirm_roll' => __('students.purge_mismatch')]);
        }

        $roll = $student->roll;
        $stats = $purger->purge($student, $request->user());

        return redirect()->route('admin.students.index')->with('success', __('students.purge_done', [
            'roll' => bn($roll),
            'attempts' => bn($stats['attempts']),
        ]));
    }

    private function ensureStudent(User $student): void
    {
        abort_unless($student->isStudent(), 404);
    }
}
