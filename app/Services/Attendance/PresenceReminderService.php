<?php

namespace App\Services\Attendance;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\User;
use App\Services\Notifications\NotificationService;
use Carbon\CarbonImmutable;

/**
 * `presence:remind` (owner 2027-01-02): one bell + push, before a class's online হাজিরা closes, to those who can still give it.
 * Never to offline students (they are marked in the room), never by email, never at night.
 */
final class PresenceReminderService
{
    public const SUBJECT = 'presence';

    private const FROM_HOUR = 8;

    private const TO_HOUR = 22;

    public function __construct(
        private readonly PresenceService $presence,
        private readonly PresenceOverview $overview,
        private readonly NotificationService $notifications,
    ) {}

    public function run(): int
    {
        $now = CarbonImmutable::now();
        if ($now->hour < self::FROM_HOUR || $now->hour >= self::TO_HOUR) {
            return 0;
        }
        $sent = 0;
        foreach (Course::query()->where('is_published', true)->where('presence_on', true)->whereHas('students')->get() as $course) {
            $due = $this->presence->countedLessons($course)->filter(fn (Lesson $l) => $l->presence_reminded_at === null && $this->isDue($course, $l, $now))->values();
            if ($due->isEmpty()) {
                continue;
            }
            $students = $this->overview->students($course)->where('status', User::STATUS_ACTIVE)->reject(fn (User $s) => $course->attendsOffline($s->pivot->attendance))->values();
            $rows = $this->presence->sheet($course, $students, $due)['rows'];
            foreach ($due as $lesson) {
                // Claimed first: two runs at once can never send it twice.
                if (! Lesson::query()->whereKey($lesson->getKey())->whereNull('presence_reminded_at')->update(['presence_reminded_at' => $now])) {
                    continue;
                }
                $body = "\"{$lesson->title}\" ক্লাসের হাজিরা দেওয়া যাবে ".PresenceService::deadlineLabel($this->presence->deadline($course, $lesson)).' পর্যন্ত।';
                foreach ($students as $student) {
                    if (($rows[$student->id]['cells'][$lesson->id]['status'] ?? null) !== 'pending') {
                        continue;
                    }
                    $this->notifications->notify($student, self::SUBJECT, 'অনলাইন হাজিরা বাকি আছে', $body, route('student.courses.show', $lesson->slug), self::SUBJECT, (int) $lesson->getKey());
                    $sent++;
                }
            }
        }

        return $sent;
    }

    /** The last day of a long window, the last third of a short one. */
    private function isDue(Course $course, Lesson $lesson, CarbonImmutable $now): bool
    {
        $deadline = $this->presence->deadline($course, $lesson);

        return $now->lt($deadline) && $now->gte($deadline->subMinutes(min(1440, (int) $course->presence_hours * 20)));
    }
}
