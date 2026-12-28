<?php

namespace App\Services\Students;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * A staff member inside a student's panel (owner 2026-12-28), without the student's password: `view` changes nothing,
 * `edit` acts as the student. The session is the student's meanwhile and remembers who came, so one click goes back.
 * The rules of the two modes are in the ActingAsStudent middleware.
 */
class StudentActing
{
    public const VIEW = 'view';

    public const EDIT = 'edit';

    /** Mode => the permission it needs. */
    public const PERMISSIONS = [self::VIEW => 'students.view_as', self::EDIT => 'students.login_as'];

    private const KEY = 'acting_as_student';

    public function __construct(private readonly AuditLogger $audit) {}

    public static function mayUse(?User $staff, User $student, string $mode): bool
    {
        return $staff !== null && isset(self::PERMISSIONS[$mode]) && \App\Support\Features::on('student_view')
            && $staff->isAdmin() && $staff->hasPermission(self::PERMISSIONS[$mode])
            && $student->isStudent() && ! $student->isAdmin() && $student->isActive();
    }

    /** @return array{staff: int, student: int, mode: string, stamp: string, done?: list<string>}|null */
    public static function current(): ?array
    {
        $request = request();
        $state = $request->hasSession() ? $request->session()->get(self::KEY) : null;

        return is_array($state) && (int) Auth::id() === $state['student'] ? $state : null;
    }

    public static function active(): bool
    {
        return self::current() !== null;
    }

    public static function viewOnly(): bool
    {
        return (self::current()['mode'] ?? null) === self::VIEW;
    }

    public function start(Request $request, User $staff, User $student, string $mode): void
    {
        abort_unless(self::mayUse($staff, $student, $mode), 403);
        $this->audit->log($mode === self::VIEW ? 'student.viewed_as' : 'student.logged_in_as', $student, null, null, $staff);

        // A clean session both ways: nothing of the staff member's leaks into the student's visit, or back.
        $request->session()->flush();
        Auth::login($student);
        $request->session()->regenerate(true);
        $request->session()->put(self::KEY, [
            'staff' => (int) $staff->getKey(), 'student' => (int) $student->getKey(), 'mode' => $mode, 'stamp' => $this->stamp($staff),
        ]);
    }

    /** Still allowed? The staff member may have been blocked, lost the permission or got a new password meanwhile. */
    public function stillAllowed(array $state, User $student): bool
    {
        $staff = User::query()->find($state['staff']);

        return $staff !== null && $this->trusted($staff, $state) && self::mayUse($staff, $student, $state['mode']);
    }

    /** Back to the staff member's own session. Null when that account may no longer be used: everyone is signed out. */
    public function stop(Request $request): ?User
    {
        $state = self::current();
        $staff = $state ? User::query()->find($state['staff']) : null;
        $student = $request->user();

        // Not Auth::logout(): that would renew the student's remember token and sign them out of their own phone.
        $request->session()->flush();
        if ($staff === null || ! $this->trusted($staff, $state)) {
            Auth::forgetUser();
            $request->session()->regenerate(true);

            return null;
        }
        Auth::login($staff);
        $request->session()->regenerate(true);
        $this->audit->log('student.acting_ended', $student, null, null, $staff);

        return $staff;
    }

    /** One line per kind of change and visit: what was done, never what was written. */
    public function record(Request $request): void
    {
        $state = self::current();
        $name = (string) $request->route()?->getName();
        if ($state === null || in_array($name, $state['done'] ?? [], true)) {
            return;
        }
        $state['done'][] = $name;
        $request->session()->put(self::KEY, $state);
        $this->audit->log('student.changed_as', $request->user(), null, ['route' => $name]);
    }

    private function trusted(User $staff, array $state): bool
    {
        return $staff->isActive() && $staff->isAdmin() && hash_equals($state['stamp'], $this->stamp($staff));
    }

    private function stamp(User $staff): string
    {
        return hash_hmac('sha256', $staff->getKey().'|'.$staff->password, (string) config('app.key'));
    }
}
