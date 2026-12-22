<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LessonRequest;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\MediaFile;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Import\BengaliText;
use App\Services\Media\AudioStorageService;
use App\Services\Settings\SettingService;
use App\Support\PerPage;
use App\Support\Slug;
use App\Support\TableSort;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class LessonController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AudioStorageService $audioStorage,
        private readonly SettingService $settings,
    ) {}

    public function index(Request $request): View
    {
        $courseFilter = $request->query('course');

        $sort = TableSort::from($request, ['default', 'title', 'course', 'date', 'views', 'status'], 'default');
        $all = Lesson::query()
            ->with('course')
            ->withCount(['resources', 'views'])
            ->when($courseFilter, fn ($q) => $q->whereHas('course', fn ($c) => $c->where('slug', $courseFilter)))
            ->orderBy('course_id')
            ->orderBy('sort_order')
            ->get();
        $lessons = $sort->paginate($all, [
            'title' => fn ($l) => $l->title,
            'course' => fn ($l) => $l->course?->title,
            'date' => fn ($l) => $l->held_on,
            'views' => fn ($l) => $l->views_count,
            'status' => fn ($l) => $l->is_published ? 1 : 0,
        ], $request, PerPage::resolve($request));

        return view('admin.lessons.index', [
            'lessons' => $lessons,
            'sort' => $sort,
            'courses' => Course::query()->orderBy('sort_order')->get(),
            'courseFilter' => $courseFilter,
            // One click for the drafts a bulk upload left behind — only when one course is chosen.
            'drafts' => $courseFilter ? $all->where('is_published', false)->take(500)->pluck('id')->all() : [],
            // The denominator for each lesson's "viewed by" figure — how many active
            // students exist to view it at all.
            'activeStudentCount' => User::query()->students()->where('status', User::STATUS_ACTIVE)->count(),
        ]);
    }

    public function create(): View
    {
        return view('admin.lessons.create', [
            'courses' => Course::query()->orderBy('sort_order')->get(),
            'audio' => $this->audioContext(null),
        ]);
    }

    public function store(LessonRequest $request): RedirectResponse
    {
        $lesson = DB::transaction(function () use ($request) {
            $data = $request->validated();

            $lesson = Lesson::query()->create([
                'course_id' => $data['course_id'],
                'slug' => $this->uniqueSlug($data['title']),
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'syllabus' => $data['syllabus'] ?? null,
                // The calendar picker is the only source of truth for the date; the
                // Bengali label shown to students is always derived from it, never
                // typed by hand.
                'held_on' => $data['held_on'] ?? null,
                'date_label' => BengaliText::formatDateLabel($data['held_on'] ?? null),
                'duration_minutes' => $data['duration_minutes'] ?? null,
                'duration_label' => $data['duration_label'] ?? null,
                ...$this->mediaFields($data),
                'video_url' => $data['video_url'] ?? null,
                'is_published' => $request->boolean('is_published'),
                'sort_order' => (int) ($data['sort_order'] ?? (Lesson::query()->where('course_id', $data['course_id'])->max('sort_order') + 1)),
            ]);

            $this->syncResources($lesson, $request->input('resources', []));

            return $lesson;
        });

        $this->audit->log('lesson.created', $lesson, after: $lesson->only(['slug', 'title', 'is_published']));

        return redirect()->route('admin.lessons.edit', $lesson)->with('success', 'ক্লাস তৈরি করা হয়েছে।');
    }

    public function edit(Lesson $lesson): View
    {
        $lesson->load('resources', 'audioFile');

        return view('admin.lessons.edit', [
            'lesson' => $lesson,
            'courses' => Course::query()->orderBy('sort_order')->get(),
            'audio' => $this->audioContext($lesson),
        ]);
    }

    public function update(LessonRequest $request, Lesson $lesson): RedirectResponse
    {
        $before = $lesson->only(['course_id', 'title', 'is_published']);
        $oldAudio = $lesson->audioFile;

        DB::transaction(function () use ($request, $lesson) {
            $data = $request->validated();

            $lesson->fill([
                'course_id' => $data['course_id'],
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'syllabus' => $data['syllabus'] ?? null,
                'held_on' => $data['held_on'] ?? null,
                'date_label' => BengaliText::formatDateLabel($data['held_on'] ?? null),
                'duration_minutes' => $data['duration_minutes'] ?? null,
                'duration_label' => $data['duration_label'] ?? null,
                ...$this->mediaFields($data),
                'video_url' => $data['video_url'] ?? null,
                'is_published' => $request->boolean('is_published'),
                'sort_order' => (int) ($data['sort_order'] ?? $lesson->sort_order),
            ])->save();

            $this->syncResources($lesson, $request->input('resources', []));
        });

        // A replaced or removed upload frees its space in the bucket (kept if another lesson uses it).
        if ($oldAudio && $oldAudio->getKey() !== $lesson->audio_file_id) {
            $this->audioStorage->delete($oldAudio);
        }

        $this->audit->log('lesson.updated', $lesson,
            before: $before,
            after: $lesson->only(['course_id', 'title', 'is_published']),
        );

        return redirect()->route('admin.lessons.edit', $lesson)->with('success', 'ক্লাস হালনাগাদ করা হয়েছে।');
    }

    public function destroy(Lesson $lesson): RedirectResponse
    {
        $this->audit->log('lesson.deleted', $lesson, before: $lesson->only(['slug', 'title']));
        $audio = $lesson->audioFile;
        $lesson->delete();   // resources cascade

        if ($audio) {
            $this->audioStorage->delete($audio);
        }

        return redirect()->route('admin.lessons.index')->with('success', 'ক্লাস মুছে ফেলা হয়েছে।');
    }

    public function togglePublish(Lesson $lesson): RedirectResponse
    {
        $lesson->forceFill(['is_published' => ! $lesson->is_published])->save();

        $this->audit->log('lesson.updated', $lesson, after: ['is_published' => $lesson->is_published]);

        return back()->with('success', $lesson->is_published ? 'ক্লাস প্রকাশ করা হয়েছে।' : 'ক্লাস আড়াল করা হয়েছে।');
    }

    /**
     * Replace the lesson's resources from the submitted rows. A row with no label is
     * dropped; an empty or "#" URL is stored as NULL so it renders as plain text
     * rather than a dead link (the legacy placeholder problem).
     */
    private function syncResources(Lesson $lesson, array $rows): void
    {
        $lesson->resources()->delete();

        $order = 0;
        foreach ($rows as $row) {
            $label = trim((string) ($row['label'] ?? ''));
            if ($label === '') {
                continue;
            }

            $url = trim((string) ($row['url'] ?? ''));
            $url = ($url === '' || $url === '#') ? null : $url;

            $lesson->resources()->create([
                'label' => $label,
                'url' => $url,
                'kind' => $row['kind'] ?? 'link',
                'sort_order' => $order++,
            ]);
        }
    }

    /**
     * The lesson's audio columns for the chosen source. An upload keeps no link; a link keeps no upload.
     *
     * @return array<string, mixed>
     */
    private function mediaFields(array $data): array
    {
        if ($data['media_provider'] === 'r2') {
            return ['media_provider' => 'r2', 'media_url' => null, 'media_file_id' => null, 'audio_file_id' => (int) $data['audio_file_id']];
        }

        $url = $data['media_provider'] === 'none' ? null : ($data['media_url'] ?? null);

        return [
            'media_provider' => $data['media_provider'],
            'media_url' => $url,
            'media_file_id' => $this->driveFileId($url),
            'audio_file_id' => null,
        ];
    }

    /** What the lesson form's audio card needs. @return array<string, mixed> */
    private function audioContext(?Lesson $lesson): array
    {
        $file = null;
        $oldId = old('audio_file_id');
        if ($oldId) {
            $file = MediaFile::query()->where('status', MediaFile::STATUS_READY)->find($oldId);
        } elseif ($lesson?->audioFile?->isReady()) {
            $file = $lesson->audioFile;
        }

        $configured = $this->audioStorage->configured();

        return [
            'configured' => $configured,
            'cors_ok' => (bool) $this->settings->get('r2_cors_ok'),
            'types' => array_keys(AudioStorageService::TYPES),
            'max_bytes' => $this->audioStorage->maxFileBytes(),
            'max_label' => MediaFile::formatBytes($this->audioStorage->maxFileBytes()),
            'used_label' => MediaFile::formatBytes($this->audioStorage->usedBytes()),
            'quota_label' => MediaFile::formatBytes($this->audioStorage->quotaBytes()),
            'current' => $file ? [
                'id' => $file->getKey(),
                'name' => $file->original_name,
                'size' => $file->sizeLabel(),
                'duration' => $file->durationLabel(),
                'seconds' => $file->duration_seconds,
                'play_url' => $configured ? $this->safePlayUrl($file) : null,
            ] : null,
        ];
    }

    private function safePlayUrl(MediaFile $file): ?string
    {
        try {
            return $this->audioStorage->playUrl($file);
        } catch (\Throwable) {
            return null;
        }
    }

    private function driveFileId(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }

        return Lesson::parseDriveFileId($url);
    }

    private function uniqueSlug(string $title): string
    {
        return Slug::unique(
            $title,
            fn (string $slug) => Lesson::query()->where('slug', $slug)->exists(),
            'lesson',
        );
    }
}
