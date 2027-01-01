<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CourseRequest;
use App\Models\Course;
use App\Services\Audit\AuditLogger;
use App\Services\Courses\CourseEnrollmentService;
use App\Services\Media\CoverImage;
use App\Services\Rewards\RewardService;
use App\Support\Slug;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class CourseController extends Controller
{
    public function __construct(private readonly AuditLogger $audit, private readonly CoverImage $covers) {}

    public function index(): View
    {
        $courses = Course::query()
            ->withCount(['lessons', 'completions', 'students'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('admin.courses.index', compact('courses'));
    }

    public function create(): View
    {
        return view('admin.courses.create');
    }

    public function store(CourseRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $course = Course::query()->create([
            'slug' => $this->uniqueSlug($data['slug'] ?? '' ?: $data['title']),
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'is_published' => $request->boolean('is_published'),
            'free_lessons' => (int) ($data['free_lessons'] ?? 2),
            'cover_path' => $request->hasFile('cover') ? $this->covers->store($request->file('cover'), 'courses') : null,
            'sort_order' => (int) Course::query()->max('sort_order') + 1,
        ] + $request->registrationData());

        $this->audit->log('course.created', $course, after: $course->only(['slug', 'title', 'is_published', 'is_free', 'free_lessons', 'cover_path']));

        return redirect()->route('admin.courses.index')->with('success', 'কোর্স তৈরি করা হয়েছে।');
    }

    public function edit(Course $course): View
    {
        return view('admin.courses.edit', compact('course'));
    }

    public function update(CourseRequest $request, Course $course, CourseEnrollmentService $enrollment): RedirectResponse
    {
        $before = $course->only(['slug', 'title', 'description', 'is_published', 'sort_order', 'free_lessons', 'cover_path', 'is_free', 'auto_certificate', 'attendance_choice', 'online_needs_reason', 'registration', 'fee', 'regular_fee', 'seats', 'seats_female', 'seats_male', 'audience_female', 'audience_male', 'payment_account_ids']);
        $oldCover = $course->cover_path;

        // Slug is editable; an empty value regenerates it from the title. Either way it is
        // normalised and made unique (ignoring this course, so an unchanged slug stays put).
        $slugSource = $request->filled('slug') ? $request->input('slug') : $request->validated()['title'];

        $course->fill([
            'slug' => $this->uniqueSlug($slugSource, $course->getKey()),
            'title' => $request->validated()['title'],
            'description' => $request->validated()['description'] ?? null,
            'is_published' => $request->boolean('is_published'),
            'free_lessons' => (int) ($request->validated()['free_lessons'] ?? $course->free_lessons),
            // sort_order is managed by the up/down arrows, never edited here.
            'topper_rewards' => $this->cleanTopperRewards($request->input('topper_rewards')),
        ] + $request->registrationData());

        // Background image: a new upload replaces it, "remove" clears it. The old file is deleted only
        // once the row points elsewhere.
        if ($request->hasFile('cover')) {
            $course->cover_path = $this->covers->store($request->file('cover'), 'courses');
        } elseif ($request->boolean('remove_cover')) {
            $course->cover_path = null;
        }

        $course->save();
        if ($course->is_free && ! $before['is_free']) {
            $enrollment->settleFreeCourse($course, $request->user());
        }

        if ($oldCover !== null && $oldCover !== $course->cover_path) {
            Storage::disk(config('filesystems.uploads_disk'))->delete($oldCover);
        }

        $this->audit->log('course.updated', $course,
            before: $before,
            after: $course->only(['slug', 'title', 'description', 'is_published', 'sort_order', 'free_lessons', 'cover_path', 'is_free', 'auto_certificate', 'attendance_choice', 'online_needs_reason', 'registration', 'fee', 'regular_fee', 'seats', 'seats_female', 'seats_male', 'audience_female', 'audience_male', 'payment_account_ids']),
        );

        return redirect()->route('admin.courses.index')->with('success', 'কোর্স আপডেট করা হয়েছে।');
    }

    public function destroy(Course $course): RedirectResponse
    {
        // RESTRICT on lessons AND quizzes: a course with content is never silently deleted
        // (deleting one with a linked quiz would otherwise fail on the foreign key).
        if ($course->lessons()->exists() || $course->quizzes()->exists()) {
            return back()->with('error', 'এই কোর্সে ক্লাস বা পরীক্ষা রয়েছে, তাই এটি মুছে ফেলা যাবে না। আগে সেগুলো সরান বা অন্য কোর্সে নিন।');
        }

        $this->audit->log('course.deleted', $course, before: $course->only(['slug', 'title']));
        if ($course->cover_path !== null) {
            Storage::disk(config('filesystems.uploads_disk'))->delete($course->cover_path);
        }
        $course->delete();
        $this->resequence();   // close the gap so the order stays 1..N

        return redirect()->route('admin.courses.index')->with('success', 'কোর্স মুছে ফেলা হয়েছে।');
    }

    /**
     * Move a course one step up or down by swapping its sort_order with its neighbour in the same section (the list
     * shows free and paid courses apart).
     * Ordering is 1-based and unique, so the neighbour is always well defined.
     */
    public function move(Course $course, string $direction): RedirectResponse
    {
        abort_unless(in_array($direction, ['up', 'down'], true), 404);

        // Two courses could share a number (then neither could move): renumber 1..N first.
        $this->resequence();
        $course->refresh();

        $neighbour = Course::query()
            ->where('is_free', $course->is_free)
            ->where('sort_order', $direction === 'up' ? '<' : '>', $course->sort_order)
            ->orderBy('sort_order', $direction === 'up' ? 'desc' : 'asc')
            ->first();

        if ($neighbour !== null) {
            DB::transaction(function () use ($course, $neighbour) {
                $original = $course->sort_order;
                $course->forceFill(['sort_order' => $neighbour->sort_order])->save();
                $neighbour->forceFill(['sort_order' => $original])->save();
            });
        }

        return back();
    }

    /** Renumber every course to a clean 1..N sequence in its current order. */
    private function resequence(): void
    {
        $position = 1;

        foreach (Course::query()->orderBy('sort_order')->orderBy('id')->get() as $course) {
            if ($course->sort_order !== $position) {
                $course->forceFill(['sort_order' => $position])->save();
            }
            $position++;
        }
    }

    /**
     * Grant the course's configured position → points rewards to the current toppers.
     * Idempotent — a student who already holds this course's reward is never re-awarded —
     * so the admin can safely press it again after more results come in.
     */
    public function awardToppers(Course $course, RewardService $rewards): RedirectResponse
    {
        if ($course->topperRewardRows() === []) {
            return back()->with('error', 'আগে টপারদের জন্য অবস্থান ও পয়েন্ট সেট করুন।');
        }

        $granted = $rewards->awardCourseToppers($course, request()->user());
        $this->audit->log('course.toppers_awarded', $course, after: ['granted' => $granted]);

        return back()->with('success', $granted > 0
            ? "{$granted} জন টপারকে বোনাস পয়েন্ট দেওয়া হয়েছে।"
            : 'নতুন করে কাউকে পুরস্কার দেওয়ার নেই (হয়তো ইতিমধ্যে দেওয়া হয়েছে অথবা ফলাফল এখনো প্রকাশ হয়নি)।');
    }

    /**
     * Keep only rows with a valid position and points, so junk from a half-filled form
     * never reaches the JSON column.
     *
     * @param  mixed  $rows
     * @return array<int, array{position:int, points:int}>
     */
    private function cleanTopperRewards($rows): array
    {
        return collect(is_array($rows) ? $rows : [])
            ->map(fn ($r) => ['position' => (int) ($r['position'] ?? 0), 'points' => (int) ($r['points'] ?? 0)])
            ->filter(fn ($r) => $r['position'] >= 1 && $r['points'] >= 1)
            ->unique('position')
            ->sortBy('position')
            ->values()
            ->all();
    }

    public function togglePublish(Course $course): RedirectResponse
    {
        $course->forceFill(['is_published' => ! $course->is_published])->save();

        $this->audit->log('course.updated', $course, after: ['is_published' => $course->is_published]);

        return back()->with('success', $course->is_published ? 'কোর্স প্রকাশ করা হয়েছে।' : 'কোর্স আড়াল করা হয়েছে।');
    }

    private function uniqueSlug(string $source, ?int $ignoreId = null): string
    {
        return Slug::unique(
            $source,
            fn (string $slug) => Course::query()
                ->where('slug', $slug)
                ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
                ->exists(),
            'course',
        );
    }
}
