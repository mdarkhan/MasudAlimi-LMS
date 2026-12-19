<?php

namespace App\Models;

use Database\Factories\CourseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

#[Fillable(['slug', 'title', 'description', 'sort_order', 'is_published', 'free_lessons', 'cover_path', 'topper_rewards'])]
class Course extends Model
{
    /** @use HasFactory<CourseFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'sort_order' => 'integer',
            'free_lessons' => 'integer',
            'topper_rewards' => 'array',
        ];
    }

    /** Highest number of free classes staff may set (the admin form's limit). */
    public const MAX_FREE_LESSONS = 50;

    /** Icon per course (book / document / microphone / group), keyed by slug — the stable identifier. */
    public function icon(): string
    {
        return ['seerat' => 'courses', 'tafsir' => 'document', 'jummah' => 'microphone', 'halakah' => 'group'][$this->slug] ?? 'courses';
    }

    /**
     * Background image of the homepage card and the public course page: the staff upload, else the site's own
     * drawing for this course (public/images/courses/{slug}.webp, from scripts/course-covers.py), else null.
     */
    public function coverUrl(): ?string
    {
        if ($this->cover_path) {
            return Storage::disk(config('filesystems.uploads_disk'))->url($this->cover_path);
        }

        return is_file(public_path("images/courses/{$this->slug}.webp")) ? asset("images/courses/{$this->slug}.webp") : null;
    }

    /**
     * The course's published classes in display order: (sort_order, id) — the order the
     * student list, the admin builder and previous/next navigation use.
     *
     * @return Collection<int, Lesson>
     */
    public function publishedLessons(): Collection
    {
        return Lesson::query()
            ->where('course_id', $this->getKey())
            ->where('is_published', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * The ONE rule for the public preview: the first `free_lessons` published classes of a
     * published course are open to anyone (guests included); every later class needs an account.
     *
     * @return Collection<int, int>
     */
    public function freeLessonIds(): Collection
    {
        if (! $this->is_published || $this->free_lessons < 1) {
            return collect();
        }

        return Lesson::query()
            ->where('course_id', $this->getKey())
            ->where('is_published', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->limit($this->free_lessons)
            ->pluck('id');
    }

    /** @return HasMany<Lesson, $this> */
    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class)->orderBy('sort_order');
    }

    /**
     * Students enrolled in this course (course_user). Used to address a course's students —
     * e.g. a feedback form — never to gate lessons or exams.
     *
     * @return BelongsToMany<User, $this>
     */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('enrolled_at');
    }

    /** @return HasMany<Quiz, $this> */
    public function quizzes(): HasMany
    {
        return $this->hasMany(Quiz::class);
    }

    /** @return HasMany<CourseCompletion, $this> */
    public function completions(): HasMany
    {
        return $this->hasMany(CourseCompletion::class);
    }

    /**
     * The configured position → points rewards, cleaned and sorted by position. Each row
     * is { position:int, points:int } with position ≥ 1 and points ≥ 1.
     *
     * @return array<int, array{position:int, points:int}>
     */
    public function topperRewardRows(): array
    {
        return collect($this->topper_rewards ?? [])
            ->map(fn ($r) => ['position' => (int) ($r['position'] ?? 0), 'points' => (int) ($r['points'] ?? 0)])
            ->filter(fn ($r) => $r['position'] >= 1 && $r['points'] >= 1)
            ->unique('position')
            ->sortBy('position')
            ->values()
            ->all();
    }
}
