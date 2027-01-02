<?php

namespace App\Services\Courses;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\LiveClass;
use App\Models\User;
use App\Services\Notifications\NotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * `lessons:announce` (owner 2027-01-02): a newly published class rings the bell (+ push) of the course's enrolled students,
 * once, never by email. It waits until the ustaz has stopped adding classes for a few minutes, so many classes put up
 * together make one notification. A class that is still to be held live is not announced: its own reminder does that.
 */
final class LessonNoticeService
{
    public const SUBJECT = 'lesson';

    public const MANY = 'course_lessons';

    private const QUIET_MINUTES = 5;

    private const MAX_WAIT_MINUTES = 60;

    public function __construct(private readonly NotificationService $notifications) {}

    public function run(): int
    {
        $now = CarbonImmutable::now();
        $sent = 0;
        $waiting = Lesson::query()->where('is_published', true)->whereNull('announced_at')->whereNotNull('published_at')
            ->with(['course', 'liveClass'])->orderBy('sort_order')->orderBy('id')->get()->groupBy('course_id');

        foreach ($waiting as $lessons) {
            $busy = $lessons->max('published_at')->gt($now->subMinutes(self::QUIET_MINUTES)) && $lessons->min('published_at')->gt($now->subMinutes(self::MAX_WAIT_MINUTES));
            if ($busy) {
                continue;
            }
            // Claimed first: two runs at once can never announce a class twice.
            $claimed = $lessons->filter(fn (Lesson $l) => Lesson::query()->whereKey($l->getKey())->whereNull('announced_at')->update(['announced_at' => $now]) === 1);
            $news = $claimed->reject(fn (Lesson $l) => $l->liveClass !== null && in_array($l->liveClass->stateAt(), [LiveClass::UPCOMING, LiveClass::OPEN], true))->values();
            $course = $lessons->first()->course;
            if ($course?->is_published && $news->isNotEmpty()) {
                $sent += $this->tell($course, $news);
            }
        }

        return $sent;
    }

    /** @param  Collection<int, Lesson>  $news */
    private function tell(Course $course, Collection $news): int
    {
        $one = $news->count() === 1 ? $news->first() : null;
        $title = $one ? 'নতুন ক্লাস' : bn($news->count()).'টি নতুন ক্লাস';
        $body = $one ? "\"{$one->title}\" · {$course->title}" : $course->title;
        $url = $one ? route('student.courses.show', $one->slug) : route('student.lessons.index', ['course' => $course->slug]);
        $students = $course->students()->where('users.status', User::STATUS_ACTIVE)->get();
        foreach ($students as $student) {
            $this->notifications->notify($student, self::SUBJECT, $title, $body, $url, $one ? self::SUBJECT : self::MANY, (int) ($one ?? $course)->getKey());
        }

        return $students->count();
    }
}
