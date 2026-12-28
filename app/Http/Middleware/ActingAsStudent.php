<?php

namespace App\Http\Middleware;

use App\Services\Students\StudentActing;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * What a staff member inside a student's panel may do (StudentActing). In `view` mode nothing is ever kept: a request that
 * would change something is refused, and whatever opening a page writes (a message marked read, a class marked seen) is undone.
 */
class ActingAsStudent
{
    /** Leaving, and hearing a live class (the student is not counted as present, LiveListenerService). */
    private const ALWAYS = ['acting.stop', 'logout', 'live.listen', 'live.answer', 'live.leave'];

    /** The browser sends these by itself: reading time and this device's notifications are the staff member's, not the student's. */
    private const SILENT = ['quran.usage', 'push.*'];

    /** Never, in either mode: the student's own keys, and an official exam — a result must be the student's own work. */
    private const NEVER = [
        'password.*', 'student.profile.password', 'student.email.*',
        'student.exams.start', 'student.attempts.show', 'student.attempts.status', 'student.attempts.answer', 'student.attempts.submit',
    ];

    public function __construct(private readonly StudentActing $acting) {}

    public function handle(Request $request, Closure $next): Response
    {
        $state = StudentActing::current();
        if ($state === null || $request->routeIs(...self::ALWAYS)) {
            return $next($request);
        }
        if (! $this->acting->stillAllowed($state, $request->user())) {
            return $this->acting->stop($request)
                ? redirect()->route('admin.dashboard')->with('warning', __('students.acting_over'))
                : redirect()->route('login');
        }
        if ($request->routeIs(...self::SILENT)) {
            return response()->noContent();
        }
        if ($request->routeIs(...self::NEVER)) {
            return $this->refuse($request, __('students.acting_never'), $request->isMethodSafe() ? route('student.dashboard') : null);
        }

        if ($state['mode'] === StudentActing::VIEW) {
            return $request->isMethodSafe() ? $this->withoutTrace($request, $next) : $this->refuse($request, __('students.acting_view_only'));
        }

        $response = $next($request);
        if (! $request->isMethodSafe() && $response->getStatusCode() < 400 && ! $request->session()->has('errors')) {
            $this->acting->record($request);
        }

        return $response;
    }

    private function withoutTrace(Request $request, Closure $next): Response
    {
        $level = DB::transactionLevel();
        DB::beginTransaction();
        try {
            return $next($request);
        } finally {
            DB::rollBack($level);
        }
    }

    private function refuse(Request $request, string $message, ?string $to = null): Response
    {
        if ($request->expectsJson() || $request->isJson()) {
            return response()->json(['message' => $message], 403);
        }

        return ($to ? redirect($to) : back(fallback: route('student.dashboard')))->with('warning', $message);
    }
}
