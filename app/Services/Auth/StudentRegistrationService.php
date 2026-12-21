<?php

namespace App\Services\Auth;

use App\Mail\AccountMail;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Import\BengaliText;
use App\Services\Notifications\NotificationService;
use App\Services\Settings\MailSettings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * The only path by which a student creates their OWN account (email + verified code, or Google).
 * The account is active at once with an automatically assigned roll, but its course access is
 * 'enrollment': lessons and official exams open per course once staff approve a request
 * (CourseEnrollmentService). Practice, results, leaderboards, amol and messages are open.
 *
 * Admin-created and imported students are NOT made here and keep course_access 'open'.
 */
class StudentRegistrationService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
        private readonly MailSettings $mail,
    ) {}

    /**
     * @param  array{name: string, name_en: string, guardian_name: string, guardian_name_en: string, gender?: ?string, email: string, phone: string, password_hash?: string|null}  $data
     */
    public function register(array $data, string $method, ?string $googleId = null): User
    {
        $student = $this->create($data, $method, $googleId);

        $this->audit->log('student.self_registered', $student, null, [
            'roll' => $student->roll, 'method' => $method,
        ], $student);

        $this->welcome($student);
        $this->tellStaff($student);

        return $student;
    }

    /** "Hasan  " / decomposed য় → one canonical spelling, so names compare and sort consistently. */
    public static function cleanName(?string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', BengaliText::normalise((string) $value)));
    }

    /** Bengali or Latin digits, spaces and dashes → "+8801712345678" / "01712345678". */
    public static function cleanPhone(?string $value): string
    {
        $digits = BengaliText::toLatinDigits(trim((string) $value));

        return (str_starts_with($digits, '+') ? '+' : '').preg_replace('/\D/', '', $digits);
    }

    /** The next free numeric roll: one more than the highest numeric roll ever issued. */
    public function nextRoll(): string
    {
        $max = (int) DB::table('users')->whereRaw("roll REGEXP '^[0-9]+$'")->max(DB::raw('CAST(roll AS UNSIGNED)'));

        return (string) ($max + 1);
    }

    private function create(array $data, string $method, ?string $googleId): User
    {
        // Two sign-ups in the same instant can compute the same roll; the unique index on
        // users.roll refuses the second, which simply takes the next number.
        for ($try = 0; ; $try++) {
            try {
                return DB::transaction(function () use ($data, $method, $googleId) {
                    $student = new User([
                        'roll' => $this->nextRoll(),
                        'name' => self::cleanName($data['name']),
                        'name_en' => self::cleanName($data['name_en']),
                        'guardian_name' => self::cleanName($data['guardian_name']),
                        'guardian_name_en' => self::cleanName($data['guardian_name_en']),
                        'gender' => in_array($data['gender'] ?? null, User::GENDERS, true) ? $data['gender'] : null,
                        'email' => mb_strtolower(trim($data['email'])),
                        'phone' => self::cleanPhone($data['phone']),
                        'status' => User::STATUS_ACTIVE,
                        'locale' => app()->getLocale(),
                    ]);
                    // A Google account has no password of its own; a random one keeps the column
                    // valid and can only be replaced through the email-code reset. An existing
                    // hash is kept as is by the 'hashed' cast (it never re-hashes a hash).
                    $student->forceFill([
                        'password' => $data['password_hash'] ?? bcrypt(Str::random(40)),
                        'email_verified_at' => now(),
                        'google_id' => $googleId,
                        'signup_method' => $method,
                        'course_access' => User::ACCESS_ENROLLMENT,
                        'force_password_change' => false,
                    ]);
                    $student->save();
                    $student->assignRole(Role::STUDENT);

                    return $student;
                });
            } catch (UniqueConstraintViolationException $e) {
                // Email or Google id taken in the meantime: never retry those.
                if ($try >= 5 || ! str_contains($e->getMessage(), 'roll')) {
                    throw $e;
                }
            }
        }
    }

    private function welcome(User $student): void
    {
        try {
            Mail::to($student->email)->send(new AccountMail(
                mailSubject: 'স্বাগতম — আপনার অ্যাকাউন্ট তৈরি হয়েছে · মাসউদ আলিমী',
                headline: 'আপনার অ্যাকাউন্ট তৈরি হয়েছে',
                recipientName: $student->name,
                lines: [
                    'মাসউদ আলিমী-তে আপনাকে স্বাগতম। আপনি রোল নম্বর অথবা এই ইমেইল দিয়ে লগইন করতে পারবেন।',
                    'কোর্সের পাঠ ও পরীক্ষায় অংশ নিতে "কোর্স" পেজ থেকে ভর্তির আবেদন করুন। অনুমোদনের পর সেই কোর্স আপনার জন্য খুলে যাবে। ততক্ষণ অনুশীলন করতে পারবেন।',
                ],
                buttonUrl: route('student.courses.index'),
                buttonLabel: 'কোর্স দেখুন ও ভর্তির আবেদন করুন',
                facts: ['রোল নম্বর' => $student->roll, 'ইমেইল' => $student->email],
                footnote: 'পাসওয়ার্ড ভুলে গেলে লগইন পেজের "পাসওয়ার্ড ভুলে গেছেন?" থেকে এই ইমেইলে কোড নিয়ে নতুন পাসওয়ার্ড দিতে পারবেন।',
            ));
        } catch (\Throwable $e) {
            Log::warning('Welcome mail could not be sent', ['user_id' => $student->id, 'error' => $e::class]);
        }
    }

    private function tellStaff(User $student): void
    {
        foreach ($this->staffWith('students.view') as $admin) {
            $this->notifications->notify(
                $admin,
                'student_signup',
                'নতুন শিক্ষার্থী নিবন্ধন: '.$student->name.' (রোল '.$student->roll.')',
                $student->guardian_name ? 'অভিভাবক: '.$student->guardian_name : null,
                route('admin.students.show', $student),
            );
        }

        $this->mailStaff(
            'নতুন শিক্ষার্থী নিবন্ধন — রোল '.$student->roll,
            'নতুন শিক্ষার্থী নিবন্ধন করেছেন',
            ['একজন শিক্ষার্থী নিজে অ্যাকাউন্ট খুলেছেন। কোনো কোর্সে ভর্তির আবেদন করলে আলাদা মেইল আসবে।'],
            [
                'রোল' => $student->roll,
                'নাম' => $student->name.' / '.$student->name_en,
                'অভিভাবক' => $student->guardian_name.' / '.$student->guardian_name_en,
                'ইমেইল' => $student->email,
                'ফোন' => $student->phone,
                'মাধ্যম' => $student->signup_method === User::SIGNUP_GOOGLE ? 'Google' : 'ইমেইল',
            ],
            route('admin.students.show', $student),
            'শিক্ষার্থীর প্রোফাইল দেখুন',
        );
    }

    /** Email the staff notice list (super admin → Email setup). Failures are logged, never thrown. */
    public function mailStaff(string $subject, string $headline, array $lines, array $facts, string $url, string $label): void
    {
        foreach ($this->mail->adminRecipients() as $address) {
            try {
                Mail::to($address)->send(new AccountMail($subject, $headline, null, $lines, $url, $label, $facts));
            } catch (\Throwable $e) {
                Log::warning('Staff notice mail could not be sent', ['error' => $e::class]);
            }
        }
    }

    /** Admins holding a permission (super_admin included through hasPermission). */
    public function staffWith(string $permission)
    {
        return User::query()
            ->whereHas('roles', fn ($q) => $q->whereIn('name', [Role::SUPER_ADMIN, Role::ADMIN]))
            ->where('status', User::STATUS_ACTIVE)
            ->get()
            ->filter(fn (User $u) => $u->hasPermission($permission));
    }
}
