<?php

namespace App\Services\Courses;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\MediaFile;
use App\Services\Audit\AuditLogger;
use App\Services\Import\BengaliText;
use App\Services\Media\AudioStorageService;
use App\Support\Slug;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * Many classes at once (owner 2026-12-22). The browser reads the file names, shows them for checking, uploads each
 * recording to R2 and then saves ONE class per call — so a closed tab or a failed file never loses the finished ones.
 */
class BulkLessonService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AudioStorageService $audio,
    ) {}

    /** The class number in a title ("সীরাত-০১", "সীরাত-২৬: হিজরত") or null. */
    public static function numberOf(string $title): ?int
    {
        return preg_match('/(?<!\d)(\d{1,3})(?=\s*(?:$|[:।|(\-–—]))/u', self::latin($title), $m) ? (int) $m[1] : null;
    }

    /** What stands before the number in the course's class titles ("সীরাত"); the course title when there is none yet. */
    public static function prefixOf(Course $course, Collection $lessons): string
    {
        $prefixes = $lessons->map(function (Lesson $l) {
            $title = BengaliText::normalise($l->title);

            return preg_match('/^(.*?)[\s\-–—:]*[0-9০-৯]{1,3}(?=\s*(?:$|[:।|(\-–—]))/u', $title, $m) ? trim($m[1]) : '';
        })->filter()->countBy()->sortDesc();

        return (string) ($prefixes->keys()->first() ?? $course->title);
    }

    /** @return list<array<string, mixed>> what the page needs to recognise classes that already exist */
    public function courseData(): array
    {
        return Course::query()->with(['lessons' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])->inOrder()->get()
            ->map(fn (Course $c) => [
                'id' => $c->id,
                'title' => $c->title,
                'is_free' => $c->is_free,
                'slug' => $c->slug,
                'prefix' => self::prefixOf($c, $c->lessons),
                'lessons' => $c->lessons->map(fn (Lesson $l) => [
                    'id' => $l->id,
                    'num' => self::numberOf($l->title),
                    'title' => $l->title,
                    'uploaded' => $l->media_provider === 'r2' && $l->audio_file_id !== null,
                    'audio' => $l->media_provider !== 'none' && ($l->audio_file_id || $l->media_url),
                    'video' => $l->youtubeVideoId() !== null,
                ])->all(),
            ])->all();
    }

    /**
     * Create one class, or give an existing one its recording / video. Saving the same recording or video twice (a lost
     * reply, "try again") returns the class already made.
     *
     * @param  array{action: string, lesson_id?: ?int, number: int, title?: ?string, held_on?: ?string, audio_file_id?: ?int, video_url?: ?string, publish?: bool, known?: array<int, int>}  $data
     */
    public function save(Course $course, array $data): Lesson
    {
        $file = isset($data['audio_file_id']) ? MediaFile::query()->findOrFail($data['audio_file_id']) : null;
        $video = $data['video_url'] ?? null;
        $oldAudio = null;

        $lesson = DB::transaction(function () use ($course, $data, $file, $video, &$oldAudio) {
            // One at a time per course: the uploads run side by side but the order of the classes must not race.
            Course::query()->whereKey($course->id)->lockForUpdate()->first();

            $already = $file ? Lesson::query()->where('audio_file_id', $file->id)->first() : null;
            if ($already) {
                if ($already->course_id !== $course->id) {
                    throw ValidationException::withMessages(['audio_file_id' => __('lessons.bulk_file_used')]);
                }

                return $already;
            }

            $media = [
                ...($file ? [
                    'media_provider' => 'r2', 'media_url' => null, 'media_file_id' => null, 'audio_file_id' => $file->id,
                    ...$this->duration($file->duration_seconds),
                ] : []),
                ...($video ? ['video_url' => $video] : []),
            ];

            if ($data['action'] === 'attach') {
                $lesson = Lesson::query()->where('course_id', $course->id)->findOrFail($data['lesson_id']);
                $before = $lesson->only(['title', 'media_provider', 'media_url', 'audio_file_id', 'video_url']);
                $oldAudio = $file ? $lesson->audioFile : null;
                if ($lesson->held_on === null && filled($data['held_on'] ?? null)) {
                    $media += ['held_on' => $data['held_on'], 'date_label' => BengaliText::formatDateLabel($data['held_on'])];
                }
                $lesson->fill($media)->save();
                $this->audit->log('lesson.updated', $lesson, before: $before, after: $lesson->only(array_keys($before)));

                return $lesson;
            }

            if (! $file) {
                $id = Lesson::parseYoutubeId($video);
                $same = Lesson::query()->where('course_id', $course->id)->whereNotNull('video_url')->get()
                    ->first(fn (Lesson $l) => $l->youtubeVideoId() === $id);
                if ($same) {
                    return $same;
                }
            }

            $lesson = Lesson::query()->create([
                'course_id' => $course->id,
                'slug' => Slug::unique($data['title'], fn (string $s) => Lesson::query()->where('slug', $s)->exists(), 'lesson'),
                'title' => $data['title'],
                'held_on' => $data['held_on'] ?? null,
                'date_label' => BengaliText::formatDateLabel($data['held_on'] ?? null),
                'media_provider' => 'none',
                ...$media,
                'is_published' => (bool) ($data['publish'] ?? false),
                'sort_order' => $this->makeRoom($course, (int) $data['number'], $data['known'] ?? []),
            ]);
            $this->audit->log('lesson.created', $lesson, after: $lesson->only(['slug', 'title', 'is_published']));

            return $lesson;
        });

        if ($oldAudio) {
            $this->audio->delete($oldAudio);   // kept when another class still uses it
        }

        return $lesson;
    }

    /** @param list<int> $ids */
    public function publish(array $ids): int
    {
        $lessons = Lesson::query()->whereIn('id', $ids)->where('is_published', false)->get();
        foreach ($lessons as $lesson) {
            $lesson->forceFill(['is_published' => true])->save();
            $this->audit->log('lesson.updated', $lesson, after: ['is_published' => true]);
        }

        return $lessons->count();
    }

    /**
     * The videos' titles from YouTube's public oEmbed address (no key). A private, deleted or unreachable one is null.
     *
     * @param  list<string>  $ids
     * @return array<string, ?string>
     */
    public function youtubeTitles(array $ids): array
    {
        $titles = [];
        foreach (array_chunk($ids, 10) as $chunk) {
            $replies = Http::pool(fn (Pool $pool) => array_map(fn (string $id) => $pool->as('v'.$id)->timeout(8)->acceptJson()
                ->get('https://www.youtube.com/oembed', ['format' => 'json', 'url' => 'https://www.youtube.com/watch?v='.$id]), $chunk));
            foreach ($chunk as $id) {
                $r = $replies['v'.$id] ?? null;
                $title = $r instanceof \Illuminate\Http\Client\Response && $r->successful() ? $r->json('title') : null;
                $titles[$id] = is_string($title) ? mb_substr($title, 0, 300) : null;
            }
        }

        return $titles;
    }

    /**
     * The sort_order for class $number: right after the last class with a smaller number, moving the later ones down.
     *
     * @param  array<int, int>  $known  lesson id => number, for classes of this batch whose title no longer shows it
     */
    private function makeRoom(Course $course, int $number, array $known): int
    {
        $lessons = Lesson::query()->where('course_id', $course->id)->orderBy('sort_order')->orderBy('id')->get(['id', 'title', 'sort_order']);
        $num = fn (Lesson $l) => $known[$l->id] ?? self::numberOf($l->title);

        $before = $lessons->filter(fn ($l) => $num($l) !== null && $num($l) <= $number)->last();
        $next = $lessons->first(fn ($l) => $num($l) !== null && $num($l) > $number);
        $at = match (true) {
            $before !== null => $lessons->search(fn ($l) => $l->id === $before->id) + 1,
            $next !== null => $lessons->search(fn ($l) => $l->id === $next->id),
            default => $lessons->count(),
        };
        if ($at === $lessons->count()) {
            return $at === 0 ? 0 : $lessons->last()->sort_order + 1;
        }

        $position = $lessons[$at]->sort_order;
        Lesson::query()->where('course_id', $course->id)->whereIn('id', $lessons->slice($at)->pluck('id'))->increment('sort_order');

        return $position;
    }

    /** @return array<string, mixed> */
    private function duration(?int $seconds): array
    {
        if (! $seconds) {
            return [];
        }
        $minutes = max(1, (int) round($seconds / 60));
        [$h, $m] = [intdiv($minutes, 60), $minutes % 60];
        $label = trim(($h ? $h.' ঘণ্টা ' : '').($m ? $m.' মিনিট' : ''));

        return ['duration_minutes' => $minutes, 'duration_label' => BengaliText::toBengaliDigits($label)];
    }

    private static function latin(string $value): string
    {
        return BengaliText::toLatinDigits(BengaliText::normalise($value));
    }
}
