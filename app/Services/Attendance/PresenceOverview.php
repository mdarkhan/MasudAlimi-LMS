<?php

namespace App\Services\Attendance;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonView;
use App\Models\MediaProgress;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * হাজিরা across all courses for the ustaz's dashboard, the হাজিরা page and a student's page (owner 2027-01-02). Reads only;
 * every figure comes from PresenceService::sheet().
 */
final class PresenceOverview
{
    /** Present less often than this, over at least BEHIND_CLASSES decided classes = falling behind. */
    public const BEHIND_PERCENT = 60;

    public const BEHIND_CLASSES = 2;

    public function __construct(private readonly PresenceService $presence) {}

    /**
     * Courses where হাজিরা is on and there is someone to attend, those with classes first.
     *
     * @return Collection<int, array{course: Course, students: Collection, rows: array, lessons: Collection, percent: ?int, latest: ?Lesson, here: int, of: int, unmarked: int, needs_roll: bool}>
     */
    public function courses(): Collection
    {
        return Course::query()->where('is_published', true)->where('presence_on', true)->whereHas('students')->orderBy('is_free')->orderBy('sort_order')->get()
            ->map(function (Course $course) {
                $students = $this->students($course);
                ['lessons' => $lessons, 'rows' => $rows] = $this->presence->sheet($course, $students);
                $present = collect($rows)->sum('present');
                $decided = $present + collect($rows)->sum('absent');
                $latest = $lessons->last();
                $cells = $latest ? collect($rows)->map(fn ($r) => $r['cells'][$latest->id])->filter() : collect();

                return [
                    'course' => $course, 'students' => $students, 'rows' => $rows, 'lessons' => $lessons,
                    'percent' => $decided > 0 ? (int) round($present * 100 / $decided) : null,
                    'latest' => $latest,
                    'here' => $cells->where('status', 'present')->count(),
                    'of' => $cells->count(),
                    // Those who come to the room have to be marked by someone.
                    'unmarked' => $students->filter(fn (User $s) => $course->attendsOffline($s->pivot->attendance) && $cells->has($s->id)
                        && $cells[$s->id]['source'] === null)->count(),
                    // Today's class, people who may be in the room, and nobody marked yet.
                    'needs_roll' => $latest !== null && $latest->presenceDate()->isToday() && $cells->where('source', 'staff')->isEmpty()
                        && $students->contains(fn (User $s) => $s->pivot->attendance !== 'online' && $cells->has($s->id)),
                ];
            })->sortBy(fn ($c) => $c['latest'] ? 0 : 1)->values();
    }

    /**
     * Who misses most classes, the lowest first.
     *
     * @param  Collection<int, array<string, mixed>>  $courses  from courses()
     * @return Collection<int, array{student: User, course: Course, percent: int, present: int, of: int}>
     */
    public function behind(Collection $courses): Collection
    {
        return $courses->flatMap(fn ($c) => $c['students']->where('status', User::STATUS_ACTIVE)->map(fn (User $s) => [
            'student' => $s, 'course' => $c['course'], 'percent' => $c['rows'][$s->id]['percent'],
            'present' => $c['rows'][$s->id]['present'], 'of' => $c['rows'][$s->id]['present'] + $c['rows'][$s->id]['absent'],
        ])->values())
            ->filter(fn ($r) => $r['of'] >= self::BEHIND_CLASSES && $r['percent'] < self::BEHIND_PERCENT)
            ->sortBy([['percent', 'asc'], ['of', 'desc']])->values();
    }

    /** Who played which class last, and how much of it. @return Collection<int, MediaProgress> */
    public function recent(int $limit = 10): Collection
    {
        return MediaProgress::query()->whereNotNull('last_at')->where('heard_seconds', '>', 0)
            ->with(['user:id,name,name_en,roll,gender', 'lesson:id,title,course_id', 'lesson.course:id,title', 'lesson.liveClass'])
            ->latest('last_at')->latest('id')->limit($limit)->get()->filter(fn (MediaProgress $m) => $m->user && $m->lesson?->course)->values();
    }

    /**
     * One student's courses, for their page.
     *
     * @return Collection<int, array{course: Course, row: array<string, mixed>, completion: int}>
     */
    public function forStudent(User $student): Collection
    {
        return $student->enrolledCourses()->where('presence_on', true)->where('is_published', true)->orderBy('sort_order')->get()
            ->map(function (Course $course) use ($student) {
                $me = $this->students($course, $student->getKey());

                return ['course' => $course, 'row' => $this->presence->sheet($course, $me)['rows'][$student->getKey()],
                    'completion' => $this->completion($course, $me)[$student->getKey()] ?? 0];
            });
    }

    /**
     * Course completion per student: the share of the course's published classes they finished (played 90 %, were
     * present, or ticked done), whenever that was. Kept apart from হাজিরা, which is about being there in time.
     *
     * @param  Collection<int, User>  $students
     * @return array<int, int> percent by student id
     */
    public function completion(Course $course, Collection $students): array
    {
        $lessonIds = $course->lessons()->where('is_published', true)->pluck('id');
        if ($lessonIds->isEmpty() || $students->isEmpty()) {
            return [];
        }
        $done = LessonView::query()->whereIn('lesson_id', $lessonIds)->whereIn('user_id', $students->pluck('id')->all())
            ->whereNotNull('completed_at')->selectRaw('user_id, count(*) as n')->groupBy('user_id')->pluck('n', 'user_id');

        return $students->mapWithKeys(fn (User $s) => [$s->id => (int) round(((int) ($done[$s->id] ?? 0)) * 100 / $lessonIds->count())])->all();
    }

    /** The course's students in roll order, with how they attend. @return Collection<int, User> */
    public function students(Course $course, ?int $only = null): Collection
    {
        return $course->students()->when($only !== null, fn ($q) => $q->whereKey($only))->orderByRoll()
            ->get(['users.id', 'name', 'name_en', 'roll', 'gender', 'status']);
    }
}
