<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BulkLessonRequest;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\MediaFile;
use App\Services\Courses\BulkLessonService;
use App\Services\Media\AudioStorageService;
use App\Services\Settings\SettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** "Add many classes": audio files and YouTube links become classes after one look at the list (perm:lessons.manage). */
class BulkLessonController extends Controller
{
    public function __construct(private readonly BulkLessonService $bulk) {}

    public function create(Request $request, AudioStorageService $storage, SettingService $settings): View
    {
        $courses = $this->bulk->courseData();

        return view('admin.lessons.bulk', [
            'courses' => $courses,
            'selected' => collect($courses)->firstWhere('slug', $request->query('course'))['id'] ?? null,
            'storage' => [
                'configured' => $storage->configured(),
                'cors_ok' => (bool) $settings->get('r2_cors_ok'),
                'types' => array_keys(AudioStorageService::TYPES),
                'max_bytes' => $storage->maxFileBytes(),
                'max_label' => MediaFile::formatBytes($storage->maxFileBytes()),
                'free_bytes' => max(0, $storage->quotaBytes() - $storage->usedBytes()),
            ],
        ]);
    }

    public function store(BulkLessonRequest $request): JsonResponse
    {
        $data = $request->validated();
        $lesson = $this->bulk->save(Course::query()->findOrFail($data['course_id']), $data);

        return response()->json([
            'id' => $lesson->id,
            'title' => $lesson->title,
            'published' => (bool) $lesson->is_published,
            'edit_url' => route('admin.lessons.edit', $lesson),
        ]);
    }

    /** Pasted YouTube links → their titles, in the order given. */
    public function youtube(Request $request): JsonResponse
    {
        $data = $request->validate(['links' => ['required', 'array', 'min:1', 'max:60'], 'links.*' => ['string', 'max:500']]);
        $ids = array_map(fn (string $link) => Lesson::parseYoutubeId($link), $data['links']);
        $titles = $this->bulk->youtubeTitles(array_values(array_unique(array_filter($ids))));

        return response()->json(['videos' => array_map(fn (string $link, ?string $id) => [
            'link' => $link, 'id' => $id, 'title' => $id ? $titles[$id] : null,
        ], $data['links'], $ids)]);
    }

    public function publish(Request $request): RedirectResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);
        $count = $this->bulk->publish(array_map('intval', $data['ids']));
        $slug = Lesson::query()->with('course')->find($data['ids'][0])?->course?->slug;

        return redirect()->route('admin.lessons.index', array_filter(['course' => $slug]))
            ->with('success', __('lessons.bulk_published', ['n' => bn($count)]));
    }
}
