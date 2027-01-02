<?php

namespace App\Services\Attendance;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonPresence;
use App\Models\LiveClass;
use App\Models\MediaProgress;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Students\StudentActing;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * হাজিরা (owner 2027-01-01): the only writer of lesson_presences and of a course's presence settings, and the one place
 * that works out whether a student was present at a class.
 *
 * A class counts from the course's presence_from day until today. For each student and class, in this order:
 *  1. a staff mark in the roll call (present, absent or excused; offline or online) decides. One exception: whoever was not in the
 *     room and then hears enough online in time is present online, unless staff said absent knowing that (firm);
 *  2. the student's own "হাজিরা দিন" on a class with nothing to measure (Drive, Meet, a link) makes them present online;
 *  3. having played at least presence_percent of the class (recording, YouTube or live) before the deadline does too;
 *     when the course asks for a live "হাজিরা ডাক" and the ustaz made one, the live share counts only with an answer;
 *  4. otherwise they are "pending" until the deadline, then absent.
 * The window opens when the class starts (a live class's start time, else the class day's start; a class published later than
 * that: when it was published) and stays open for the course's presence_hours. A class with its own switch off, or whose live
 * class was cancelled and left nothing to hear, does not count. A staff change to a mark that was already there, or a mark with a reason, is audited.
 * A class held before the student joined the course does not count for them; an excused class is left out of the sums.
 */
final class PresenceService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** How long the ustaz's "হাজিরা ডাক" stays open in a live class. */
    public const CALL_MINUTES = 3;

    /** The longest window a course may give (60 days). */
    public const MAX_HOURS = 1440;

    /** @param  array{presence_on: bool, presence_public: bool, presence_percent: int, presence_hours: int, presence_live_call?: bool, presence_from?: ?string}  $data */
    public function saveSettings(Course $course, array $data, User $actor): void
    {
        $fields = ['presence_on', 'presence_public', 'presence_percent', 'presence_hours', 'presence_from', 'presence_live_call'];
        $before = $this->settingsOf($course);
        $from = $data['presence_from'] ?? null;
        $course->forceFill([
            'presence_on' => (bool) $data['presence_on'],
            'presence_public' => (bool) $data['presence_public'],
            'presence_percent' => max(10, min(100, (int) $data['presence_percent'])),
            'presence_hours' => max(1, min(self::MAX_HOURS, (int) $data['presence_hours'])),
            'presence_live_call' => (bool) ($data['presence_live_call'] ?? false),
            // Switched on for the first time: classes from today count, the old ones do not.
            'presence_from' => $from ?: ($course->presence_from ?? ($data['presence_on'] ? today() : null)),
        ]);
        if (! $course->isDirty($fields)) {
            return;
        }
        $course->save();
        $this->audit->log('course.presence_settings', $course, $before, $this->settingsOf($course), $actor);
    }

    /** "৭ দিন" / "৩ ঘণ্টা" for a window kept in hours. */
    public static function windowLabel(int $hours): string
    {
        return $hours % 24 === 0 ? __('presence.n_days', ['n' => bn($hours / 24)]) : __('presence.n_hours', ['n' => bn($hours)]);
    }

    /** When a class's হাজিরা window opens: a live class's start, else the start of the class day; never before it was published. */
    public function opensAt(Lesson $lesson): CarbonImmutable
    {
        $start = $lesson->liveClass !== null && $lesson->liveClass->cancelled_at === null ? $lesson->liveClass->starts_at : null;
        $opens = $start !== null ? CarbonImmutable::instance($start)->setTimezone(config('app.timezone')) : $lesson->presenceDate()->startOfDay();
        $published = $lesson->published_at ? CarbonImmutable::instance($lesson->published_at)->setTimezone(config('app.timezone')) : null;

        // Put up on its own day: the whole day counts, as before. Put up later: nobody loses time they never had.
        return $published !== null && $published->gt($opens->endOfDay()) ? $published : $opens;
    }

    /** A deadline at midnight is written as the evening before it. */
    public static function deadlineLabel(CarbonImmutable $deadline): string
    {
        return (string) dt_label($deadline->format('H:i') === '00:00' ? $deadline->subMinute() : $deadline);
    }

    /** Its day has come, it counts, and there is (or will be) something to attend. */
    private function counts(Course $course, Lesson $lesson): bool
    {
        $date = $lesson->presenceDate();

        return $course->presence_on && $course->presence_from !== null && $lesson->is_published && $lesson->presence_on
            && $date->betweenIncluded(CarbonImmutable::parse($course->presence_from->format('Y-m-d')), CarbonImmutable::today())
            && ! ($lesson->liveClass?->cancelled_at !== null && $lesson->measurableKind() === null && blank($lesson->media_url));
    }

    /** The last moment a class can still be attended online for it to count. */
    public function deadline(Course $course, Lesson $lesson): CarbonImmutable
    {
        return $this->opensAt($lesson)->addHours(max(1, (int) $course->presence_hours));
    }

    /**
     * Roll call: one student's mark for one class, or null to take the mark away. Changing or removing a mark that was
     * there, or giving a reason, goes in the audit log (who, when, from what to what, why); a first mark is kept on the
     * row itself (marked_by, time). $knownPresent = the student had already been counted present by listening.
     */
    public function mark(Lesson $lesson, User $student, ?string $status, ?string $mode, User $actor, ?string $note = null, bool $knownPresent = false): ?LessonPresence
    {
        $key = ['lesson_id' => $lesson->getKey(), 'user_id' => $student->getKey()];
        $note = $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 255) : null;
        $old = LessonPresence::query()->where($key)->first();
        $before = $old ? $this->markOf($old) : null;

        if ($status === null) {
            $old?->delete();
            if ($old !== null) {
                $this->untick($old, $student, $lesson);
                $this->audit->log('lesson.presence_corrected', $lesson, $before + ['student_id' => $student->getKey()], ['status' => null, 'note' => $note], $actor);
            }

            return null;
        }

        $row = LessonPresence::query()->updateOrCreate($key, [
            'firm' => $status === 'absent' && ($knownPresent || (bool) $old?->firm),
            'status' => $status,
            'mode' => $status === 'present' ? ($mode ?? 'offline') : null,
            'source' => 'staff',
            'marked_by' => $actor->getKey(),
            'note' => $note ?? ($old?->status === $status ? $old?->note : null),   // a new status drops an old reason
        ]);
        $after = $this->markOf($row);
        if (($old !== null && $before !== $after) || $note !== null) {
            $this->audit->log('lesson.presence_corrected', $lesson, ($before ?? ['status' => null]) + ['student_id' => $student->getKey()], $after + ['note' => $note], $actor);
        }
        if ($status === 'present') {
            if ($this->completeFor($student, $lesson)) {
                $row->update(['ticked' => true]);
            }
        } else {
            $this->untick($row, $student, $lesson);
        }

        return $row;
    }

    /** The class was ticked done only because of this mark: take that back with it. */
    private function untick(LessonPresence $row, User $student, Lesson $lesson): void
    {
        if (! $row->ticked) {
            return;
        }
        if ($row->exists) {
            $row->update(['ticked' => false]);
        }
        $heard = MediaProgress::query()->where(['lesson_id' => $lesson->getKey(), 'user_id' => $student->getKey()])->get()
            ->contains(fn (MediaProgress $m) => $m->kind !== 'live' && $m->percent() >= MediaProgressService::DONE_SHARE * 100);
        if (! $heard) {
            app(\App\Services\Progress\LessonProgressService::class)->setCompleted($student, $lesson, false);
        }
    }

    /** Present at a class: the class counts as done for the course's completion (and its certificate), like listening to 90 %. */
    private function completeFor(User $student, Lesson $lesson): bool
    {
        if (! \App\Support\Features::on('lesson_progress')) {
            return false;
        }
        $progress = app(\App\Services\Progress\LessonProgressService::class);
        if ($progress->isCompleted($student, $lesson)) {
            return false;
        }
        $progress->setCompleted($student, $lesson, true);

        return true;
    }

    /** @return array{status: string, mode: ?string} */
    private function markOf(LessonPresence $m): array
    {
        return ['status' => $m->status, 'mode' => $m->mode];
    }

    /**
     * The roll call of a class, saved in one go: only the marks that were changed on the page.
     *
     * @param  array<int, array{status: ?string, mode?: ?string}>  $marks  by student id
     * @return int how many were saved
     */
    public function saveRoll(Lesson $lesson, array $marks, User $actor): int
    {
        $students = $lesson->course->students()->whereIn('users.id', array_keys($marks))->get();
        $cells = $this->sheet($lesson->course, $students, collect([$lesson]))['rows'];

        return DB::transaction(function () use ($lesson, $marks, $actor, $students, $cells) {
            $saved = 0;
            foreach ($students as $s) {
                $cell = $cells[$s->id]['cells'][$lesson->id];
                if ($cell === null) {
                    continue;   // joined after this class
                }
                $mark = $marks[$s->id];
                $this->mark($lesson, $s, $mark['status'] ?: null, $mark['mode'] ?? null, $actor, knownPresent: self::byListening($cell));
                $saved++;
            }
            if ($saved > 0) {
                $this->audit->log('lesson.presence_roll', $lesson, null, ['students' => $saved], $actor);
            }

            return $saved;
        });
    }

    /** @param  array<string, mixed>|null  $cell */
    public static function byListening(?array $cell): bool
    {
        return ($cell['status'] ?? null) === 'present' && ($cell['source'] ?? null) === 'auto';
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
        $this->completeFor($student, $lesson);

        return true;
    }

    /** The ustaz's "হাজিরা ডাক" in a live class: listeners get a button for CALL_MINUTES. */
    public function openLiveCall(LiveClass $class, User $actor): bool
    {
        $course = $class->lesson?->course ?? $class->course;
        if ($course === null || ! $course->presence_on || ! $course->presence_live_call || ! $class->onAir()) {
            return false;
        }
        $class->forceFill([
            'presence_calls' => min(255, (int) $class->presence_calls + 1),
            'presence_call_until' => now()->addMinutes(self::CALL_MINUTES),
        ])->save();
        $this->audit->log('live_class.presence_call', $class, null, ['call' => $class->presence_calls], $actor);

        return true;
    }

    /** A listener pressed "হাজিরা দিন" while the call was open. */
    public function answerLiveCall(LiveClass $class, User $student): bool
    {
        if (StudentActing::active() || $this->liveCallFor($class, $student) === null) {
            return false;
        }
        DB::table('live_presence_answers')->insertOrIgnore([
            'live_class_id' => $class->getKey(), 'user_id' => $student->getKey(), 'answered_at' => now(),
        ]);

        return true;
    }

    /**
     * The open call a student can answer, for the listener page's status check; null when there is none.
     *
     * @return array{until: string, answered: bool}|null
     */
    public function liveCallFor(LiveClass $class, ?User $student): ?array
    {
        if ($student === null || $class->presence_call_until === null || $class->presence_call_until->isPast()
            || ! \App\Support\Features::on('presence')) {
            return null;
        }
        $course = $class->lesson?->course ?? $class->course;
        if ($course === null || ! $course->presence_on || ! $course->presence_live_call
            || ! $course->students()->whereKey($student->getKey())->exists()) {
            return null;
        }

        return [
            'until' => $class->presence_call_until->toIso8601String(),
            'answered' => DB::table('live_presence_answers')->where(['live_class_id' => $class->getKey(), 'user_id' => $student->getKey()])->exists(),
        ];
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

        return $course->lessons()->where('is_published', true)->where('presence_on', true)->with(['audioFile', 'liveClass'])->get()
            ->filter(fn (Lesson $l) => $this->counts($course, $l))
            ->sortBy([fn (Lesson $a, Lesson $b) => $a->presenceDate() <=> $b->presenceDate(), fn (Lesson $a, Lesson $b) => $a->sort_order <=> $b->sort_order])
            ->values();
    }

    /**
     * Everyone's হাজিরা in a course: a cell for each student and class, and each student's sums.
     *
     * @param  Collection<int, User>  $students  the course's students, with their pivot (enrolled_at, attendance)
     * @param  bool  $withMarks  false = what the site would say without any mark (the roll call page)
     * @return array{lessons: Collection<int, Lesson>, rows: array<int, array<string, mixed>>}
     */
    public function sheet(Course $course, Collection $students, ?Collection $lessons = null, bool $withMarks = true): array
    {
        $lessons ??= $this->countedLessons($course);
        $ids = $students->pluck('id')->all();
        $lessonIds = $lessons->pluck('id')->all();
        $marks = $withMarks && $lessonIds && $ids ? LessonPresence::query()->whereIn('lesson_id', $lessonIds)->whereIn('user_id', $ids)->get()
            ->groupBy(fn ($m) => $m->user_id.':'.$m->lesson_id)->map->first() : collect();
        $media = $lessonIds && $ids ? MediaProgress::query()->whereIn('lesson_id', $lessonIds)->whereIn('user_id', $ids)
            ->get(['user_id', 'lesson_id', 'kind', 'duration_seconds', 'heard_seconds', 'in_time_seconds'])
            ->groupBy(fn ($m) => $m->user_id.':'.$m->lesson_id) : collect();
        $now = CarbonImmutable::now();
        // Live classes whose share needs an answer to the ustaz's call, and who answered.
        $called = $course->presence_live_call ? $lessons->filter(fn (Lesson $l) => ($l->liveClass?->presence_calls ?? 0) > 0)->keyBy('id') : collect();
        $answers = $called->isNotEmpty() && $ids ? DB::table('live_presence_answers')
            ->whereIn('live_class_id', $called->map(fn (Lesson $l) => $l->liveClass->id)->all())->whereIn('user_id', $ids)
            ->get(['live_class_id', 'user_id'])->map(fn ($a) => $a->user_id.':'.$a->live_class_id)->flip() : collect();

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
                $needsAnswer = $called->has($lesson->id);
                $answered = ! $needsAnswer || $answers->has($student->id.':'.$lesson->liveClass->id);
                $cell = $this->cell($course, $lesson, $marks->get($k), $media->get($k, collect()), $now, $answered);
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
        if (! \App\Support\Features::on('presence') || ! $this->counts($course, $lesson)) {
            return null;
        }
        $enrolment = $course->students()->whereKey($student->getKey())->first();
        if ($enrolment === null || ($enrolment->pivot->enrolled_at
            && $lesson->presenceDate()->lt(CarbonImmutable::parse($enrolment->pivot->enrolled_at)->startOfDay()))) {
            return null;
        }
        $mark = LessonPresence::query()->where(['lesson_id' => $lesson->getKey(), 'user_id' => $student->getKey()])->first();
        $media = MediaProgress::query()->where(['lesson_id' => $lesson->getKey(), 'user_id' => $student->getKey()])->get();
        $now = CarbonImmutable::now();
        $live = $lesson->liveClass;
        $needsAnswer = $course->presence_live_call && ($live?->presence_calls ?? 0) > 0;
        $answered = ! $needsAnswer || DB::table('live_presence_answers')->where(['live_class_id' => $live->id, 'user_id' => $student->getKey()])->exists();
        $cell = $this->cell($course, $lesson, $mark, $media, $now, $answered);
        $opens = $this->opensAt($lesson);
        $deadline = $this->deadline($course, $lesson);
        $open = $now->betweenIncluded($opens, $deadline);
        $measurable = $lesson->measurableKind() !== null || ($live?->isAudio() ?? false);

        return $cell + [
            'need' => (int) $course->presence_percent,
            'opens' => $opens,
            'deadline' => $deadline,
            'open' => $open,
            'measurable' => $measurable,
            'can_self_mark' => $mark === null && ! $measurable && $open,
            'attendance' => $enrolment->pivot->attendance,
            'note' => $mark?->note,
            // Absent from the room, but hearing it online in time still makes them present.
            'can_make_up' => $cell['status'] === 'absent' && $mark !== null && ! $mark->firm && $measurable && $open,
        ];
    }

    /**
     * @param  Collection<int, MediaProgress>  $media
     * @return array{status: string, mode: ?string, source: ?string, percent: ?int, heard: ?int, kind: ?string}
     */
    public function cell(Course $course, Lesson $lesson, ?LessonPresence $mark, Collection $media, CarbonImmutable $now, bool $liveAnswered = true): array
    {
        $best = null;
        foreach ($media as $m) {
            // A live share is out of everything the ustaz aired, which may have grown since this row was saved.
            $length = $m->kind === 'live' ? (int) ($lesson->liveClass?->aired_seconds ?? 0) : null;
            $p = $m->kind === 'live' && ! $liveAnswered ? 0 : $m->percent(inTime: true, length: $length);
            if ($best === null || $p > $best['percent']) {
                $best = ['percent' => $p, 'heard' => $m->percent(length: $length), 'kind' => $m->kind];
            }
        }
        $base = ['percent' => $best['percent'] ?? null, 'heard' => $best['heard'] ?? null, 'kind' => $best['kind'] ?? null];

        $heardEnough = $best !== null && $best['percent'] >= (int) $course->presence_percent;
        if ($mark !== null && ! ($heardEnough && $mark->status === 'absent' && ! $mark->firm)) {
            return ['status' => $mark->status, 'mode' => $mark->status === 'present' ? ($mark->mode ?? 'online') : null, 'source' => $mark->source] + $base;
        }
        if ($heardEnough) {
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
            if ($course->attendsOffline($course->pivot->attendance)) {
                continue;   // offline students are marked in the classroom
            }
            $students = $course->students()->whereKey($student->getKey())->get();
            $since = CarbonImmutable::now()->subHours(max(1, (int) $course->presence_hours))->subDay()->startOfDay();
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
            'presence_hours' => (int) $course->presence_hours,
            'presence_from' => $course->presence_from?->format('Y-m-d'),
            'presence_live_call' => (bool) $course->presence_live_call,
        ];
    }
}
