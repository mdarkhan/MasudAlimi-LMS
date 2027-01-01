<?php

namespace App\Services\Attendance;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonPresence;
use App\Models\MediaProgress;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Students\StudentActing;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * হাজিরা (owner 2027-01-01): the only writer of lesson_presences and of a course's presence settings, and the one place
 * that works out whether a student was present at a class.
 *
 * A class counts from the course's presence_from day until today. For each student and class, in this order:
 *  1. a staff mark in the roll call (present, absent or excused; offline or online) decides;
 *  2. the student's own "হাজিরা দিন" on a class with nothing to measure (Drive, Meet, a link) makes them present online;
 *  3. having played at least presence_percent of the class (recording, YouTube or live) before the deadline does too;
 *  4. otherwise they are "pending" until the deadline (class day + presence_days, end of day), then absent.
 * A class held before the student joined the course does not count for them; an excused class is left out of the sums.
 */
final class PresenceService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param  array{presence_on: bool, presence_public: bool, presence_percent: int, presence_days: int, presence_from?: ?string}  $data */
    public function saveSettings(Course $course, array $data, User $actor): void
    {
        $fields = ['presence_on', 'presence_public', 'presence_percent', 'presence_days', 'presence_from'];
        $before = $this->settingsOf($course);
        $from = $data['presence_from'] ?? null;
        $course->forceFill([
            'presence_on' => (bool) $data['presence_on'],
            'presence_public' => (bool) $data['presence_public'],
            'presence_percent' => max(10, min(100, (int) $data['presence_percent'])),
            'presence_days' => max(0, min(60, (int) $data['presence_days'])),
            // Switched on for the first time: classes from today count, the old ones do not.
            'presence_from' => $from ?: ($course->presence_from ?? ($data['presence_on'] ? today() : null)),
        ]);
        if (! $course->isDirty($fields)) {
            return;
        }
        $course->save();
        $this->audit->log('course.presence_settings', $course, $before, $this->settingsOf($course), $actor);
    }

    /** The last moment a class can still be attended online for it to count. */
    public function deadline(Course $course, Lesson $lesson): CarbonImmutable
    {
        return $lesson->presenceDate()->addDays(max(0, (int) $course->presence_days))->endOfDay();
    }

    /** Roll call: one student's mark for one class, or null to take the mark away. */
    public function mark(Lesson $lesson, User $student, ?string $status, ?string $mode, User $actor): ?LessonPresence
    {
        $key = ['lesson_id' => $lesson->getKey(), 'user_id' => $student->getKey()];
        if ($status === null) {
            LessonPresence::query()->where($key)->delete();

            return null;
        }

        return LessonPresence::query()->updateOrCreate($key, [
            'status' => $status,
            'mode' => $status === 'present' ? ($mode ?? 'offline') : null,
            'source' => 'staff',
            'marked_by' => $actor->getKey(),
        ]);
    }

    /**
     * Roll call for everyone not marked yet (e.g. "বাকি সবাই অনুপস্থিত"), optionally only those who attend one way.
     *
     * @return int how many were marked
     */
    public function markRest(Lesson $lesson, string $status, ?string $attendance, User $actor): int
    {
        $marked = LessonPresence::query()->where('lesson_id', $lesson->getKey())->pluck('user_id')->all();
        $students = $lesson->course->students()
            ->when($attendance !== null, fn ($q) => $q->wherePivot('attendance', $attendance))
            ->whereNotIn('users.id', $marked)
            ->get(['users.id']);
        foreach ($students as $s) {
            $this->mark($lesson, $s, $status, $attendance ?? 'offline', $actor);
        }
        if ($students->isNotEmpty()) {
            $this->audit->log('lesson.presence_rest', $lesson, null, ['status' => $status, 'attendance' => $attendance, 'students' => $students->count()], $actor);
        }

        return $students->count();
    }

    /** "হাজিরা দিন" on a class the site cannot measure, before its deadline. */
    public function selfMark(Lesson $lesson, User $student): bool
    {
        $state = $this->forLesson($lesson, $student);
        if ($state === null || ! $state['can_self_mark'] || StudentActing::active()) {
            return false;
        }
        LessonPresence::query()->firstOrCreate(
            ['lesson_id' => $lesson->getKey(), 'user_id' => $student->getKey()],
            ['status' => 'present', 'mode' => 'online', 'source' => 'self'],
        );

        return true;
    }

    /**
     * The classes that count, oldest first.
     *
     * @return Collection<int, Lesson>
     */
    public function countedLessons(Course $course): Collection
    {
        if (! $course->presence_on || $course->presence_from === null) {
            return collect();
        }
        $from = CarbonImmutable::parse($course->presence_from->format('Y-m-d'));
        $today = CarbonImmutable::today();

        return $course->lessons()->where('is_published', true)->with(['audioFile', 'liveClass'])->get()
            ->filter(fn (Lesson $l) => $l->presenceDate()->betweenIncluded($from, $today))
            ->sortBy([fn (Lesson $a, Lesson $b) => $a->presenceDate() <=> $b->presenceDate(), fn (Lesson $a, Lesson $b) => $a->sort_order <=> $b->sort_order])
            ->values();
    }

    /**
     * Everyone's হাজিরা in a course: a cell for each student and class, and each student's sums.
     *
     * @param  Collection<int, User>  $students  the course's students, with their pivot (enrolled_at, attendance)
     * @return array{lessons: Collection<int, Lesson>, rows: array<int, array<string, mixed>>}
     */
    public function sheet(Course $course, Collection $students, ?Collection $lessons = null): array
    {
        $lessons ??= $this->countedLessons($course);
        $ids = $students->modelKeys();
        $lessonIds = $lessons->modelKeys();
        $marks = $lessonIds && $ids ? LessonPresence::query()->whereIn('lesson_id', $lessonIds)->whereIn('user_id', $ids)->get()
            ->groupBy(fn ($m) => $m->user_id.':'.$m->lesson_id)->map->first() : collect();
        $media = $lessonIds && $ids ? MediaProgress::query()->whereIn('lesson_id', $lessonIds)->whereIn('user_id', $ids)
            ->get(['user_id', 'lesson_id', 'kind', 'duration_seconds', 'heard_seconds', 'in_time_seconds'])
            ->groupBy(fn ($m) => $m->user_id.':'.$m->lesson_id) : collect();
        $now = CarbonImmutable::now();

        $rows = [];
        foreach ($students as $student) {
            $joined = $student->pivot?->enrolled_at ? CarbonImmutable::parse($student->pivot->enrolled_at)->startOfDay() : null;
            $sum = ['present' => 0, 'absent' => 0, 'pending' => 0, 'excused' => 0, 'online' => 0, 'offline' => 0];
            $cells = [];
            foreach ($lessons as $lesson) {
                if ($joined !== null && $lesson->presenceDate()->lt($joined)) {
                    $cells[$lesson->id] = null;   // before they joined: not counted

                    continue;
                }
                $k = $student->id.':'.$lesson->id;
                $cell = $this->cell($course, $lesson, $marks->get($k), $media->get($k, collect()), $now);
                $cells[$lesson->id] = $cell;
                $sum[$cell['status']]++;
                if ($cell['status'] === 'present') {
                    $sum[$cell['mode'] ?? 'online']++;
                }
            }
            $decided = $sum['present'] + $sum['absent'];
            $rows[$student->id] = $sum + [
                'cells' => $cells,
                'counted' => $decided + $sum['pending'],
                'percent' => $decided > 0 ? (int) round($sum['present'] * 100 / $decided) : null,
            ];
        }

        return ['lessons' => $lessons, 'rows' => $rows];
    }

    /**
     * One student's state on one class's page, or null when হাজিরা is off for the course or the class does not count.
     *
     * @return array<string, mixed>|null
     */
    public function forLesson(Lesson $lesson, User $student): ?array
    {
        $course = $lesson->course;
        if (! $course->presence_on || $course->presence_from === null || ! \App\Support\Features::on('presence')) {
            return null;
        }
        $enrolment = $course->students()->whereKey($student->getKey())->first();
        $date = $lesson->presenceDate();
        if ($enrolment === null || ! $lesson->is_published || $date->lt(CarbonImmutable::parse($course->presence_from->format('Y-m-d')))
            || $date->gt(CarbonImmutable::today())
            || ($enrolment->pivot->enrolled_at && $date->lt(CarbonImmutable::parse($enrolment->pivot->enrolled_at)->startOfDay()))) {
            return null;
        }
        $mark = LessonPresence::query()->where(['lesson_id' => $lesson->getKey(), 'user_id' => $student->getKey()])->first();
        $media = MediaProgress::query()->where(['lesson_id' => $lesson->getKey(), 'user_id' => $student->getKey()])->get();
        $now = CarbonImmutable::now();
        $cell = $this->cell($course, $lesson, $mark, $media, $now);
        $deadline = $this->deadline($course, $lesson);
        $measurable = $lesson->measurableKind() !== null || ($lesson->liveClass?->isAudio() ?? false);

        return $cell + [
            'need' => (int) $course->presence_percent,
            'deadline' => $deadline,
            'open' => $now->lte($deadline),
            'measurable' => $measurable,
            'can_self_mark' => $mark === null && ! $measurable && $now->lte($deadline),
            'attendance' => $enrolment->pivot->attendance,
        ];
    }

    /**
     * @param  Collection<int, MediaProgress>  $media
     * @return array{status: string, mode: ?string, source: ?string, percent: ?int, heard: ?int, kind: ?string}
     */
    public function cell(Course $course, Lesson $lesson, ?LessonPresence $mark, Collection $media, CarbonImmutable $now): array
    {
        $best = null;
        foreach ($media as $m) {
            $p = $m->percent(inTime: true);
            if ($best === null || $p > $best['percent']) {
                $best = ['percent' => $p, 'heard' => $m->percent(), 'kind' => $m->kind];
            }
        }
        $base = ['percent' => $best['percent'] ?? null, 'heard' => $best['heard'] ?? null, 'kind' => $best['kind'] ?? null];

        if ($mark !== null) {
            return ['status' => $mark->status, 'mode' => $mark->status === 'present' ? ($mark->mode ?? 'online') : null, 'source' => $mark->source] + $base;
        }
        if ($best !== null && $best['percent'] >= (int) $course->presence_percent) {
            return ['status' => 'present', 'mode' => 'online', 'source' => 'auto'] + $base;
        }

        return ['status' => $now->lte($this->deadline($course, $lesson)) ? 'pending' : 'absent', 'mode' => null, 'source' => null] + $base;
    }

    /**
     * Classes of the student's courses still waiting for their online হাজিরা (for the dashboard).
     *
     * @return Collection<int, array{lesson: Lesson, deadline: CarbonImmutable, percent: ?int}>
     */
    public function pendingFor(User $student): Collection
    {
        if (! \App\Support\Features::on('presence')) {
            return collect();
        }
        $out = collect();
        $courses = $student->enrolledCourses()->withPivot('attendance')->where('presence_on', true)->where('is_published', true)->get();
        foreach ($courses as $course) {
            if ($course->pivot->attendance === 'offline') {
                continue;   // offline students are marked in the classroom
            }
            $students = $course->students()->whereKey($student->getKey())->get();
            $since = CarbonImmutable::now()->subDays(max(0, (int) $course->presence_days) + 1)->startOfDay();
            $lessons = $this->countedLessons($course)->filter(fn (Lesson $l) => $l->presenceDate()->gte($since))->values();
            $sheet = $this->sheet($course, $students, $lessons);
            foreach ($lessons as $lesson) {
                $cell = $sheet['rows'][$student->id]['cells'][$lesson->id] ?? null;
                if ($cell !== null && $cell['status'] === 'pending') {
                    $out->push(['lesson' => $lesson, 'deadline' => $this->deadline($course, $lesson), 'percent' => $cell['percent']]);
                }
            }
        }

        return $out->sortBy(fn ($r) => $r['deadline'])->values();
    }

    /** @return array<string, mixed> */
    private function settingsOf(Course $course): array
    {
        return [
            'presence_on' => (bool) $course->presence_on,
            'presence_public' => (bool) $course->presence_public,
            'presence_percent' => (int) $course->presence_percent,
            'presence_days' => (int) $course->presence_days,
            'presence_from' => $course->presence_from?->format('Y-m-d'),
        ];
    }
}
