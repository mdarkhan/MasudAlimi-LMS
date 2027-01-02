<?php

namespace App\Services\Live;

use App\Models\Lesson;
use App\Models\LiveClass;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\NotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Live classes (owner 2026-12-23) — the only writer of live_classes. Reminders are LiveClassNotificationService's work;
 * this one tells students at once only when a class they may be waiting for moves or is cancelled.
 */
class LiveClassService
{
    /** Most classes one weekly repeat may create. */
    public const MAX_SERIES = 60;

    public const SUBJECT = 'live_class';

    public function __construct(
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{title: string, note: ?string, mode: string, url: ?string, audience: string, course_id: ?int, lesson_id?: ?int, starts_at: CarbonImmutable, duration: ?int, may_run_over?: bool, send_email: bool, record?: bool}  $data
     * @param  list<int>  $repeatDays  weekdays 0 (Sunday) – 6; empty = a single class
     * @return Collection<int, LiveClass>
     */
    public function create(array $data, User $by, array $repeatDays = [], ?CarbonImmutable $repeatUntil = null): Collection
    {
        $starts = $this->dates($data['starts_at'], $repeatDays, $repeatUntil);
        $series = count($starts) > 1 ? (string) Str::uuid() : null;

        return DB::transaction(function () use ($data, $by, $starts, $series) {
            $classes = collect($starts)->map(fn (CarbonImmutable $at) => LiveClass::query()->create([
                ...$this->fields($data),
                'lesson_id' => $data['lesson_id'] ?? null,
                'series_id' => $series,
                'starts_at' => $at,
                'ends_at' => $this->endOf($at, $data),
                'created_by' => $by->getKey(),
            ]));
            $this->audit->log('live_class.created', $classes->first(), after: $this->facts($classes->first()) + ['classes' => $classes->count()]);

            return $classes;
        });
    }

    /** Save changes; $following also gives the later classes of the series the same details and time of day (dates stay). */
    public function update(LiveClass $class, array $data, bool $following = false): int
    {
        $before = $this->facts($class);
        $moved = $this->moves($class, $data['starts_at']);

        $count = DB::transaction(function () use ($class, $data, $following, $before) {
            $later = $following ? $this->later($class) : collect();
            $this->apply($class, $data, $data['starts_at']);
            foreach ($later as $next) {
                $this->apply($next, $data, CarbonImmutable::instance($next->starts_at)->setTimeFrom($data['starts_at']));
            }
            $this->audit->log('live_class.updated', $class, before: $before, after: $this->facts($class) + ['classes' => 1 + $later->count()]);

            return 1 + $later->count();
        });

        if ($moved && $class->stateAt() === LiveClass::UPCOMING) {
            $this->tell($class, 'লাইভ ক্লাসের সময় পরিবর্তন', "\"{$class->title}\" — নতুন সময়: ".$this->when($class));
        }

        return $count;
    }

    /** Cancel a class (and, if asked, every later one of its series) and tell its students once. */
    public function cancel(LiveClass $class, bool $following = false, bool $link = true): int
    {
        if (! in_array($class->stateAt(), [LiveClass::UPCOMING, LiveClass::OPEN], true)) {
            throw ValidationException::withMessages(['live_class' => __('live.not_current')]);
        }

        $count = DB::transaction(function () use ($class, $following) {
            $later = $following ? $this->later($class) : collect();
            foreach ($later->prepend($class) as $row) {
                $row->update(['cancelled_at' => now()]);
            }
            $this->audit->log('live_class.cancelled', $class, after: $this->facts($class) + ['classes' => $later->count()]);

            return $later->count();
        });

        $this->tell($class, 'লাইভ ক্লাস বাতিল', "\"{$class->title}\" ({$this->when($class)}) ক্লাসটি হচ্ছে না।"
            .($count > 1 ? ' এই সময়সূচির পরের ক্লাসগুলোও বাতিল।' : ''), $link ? null : route('student.live.index'));

        return $count;
    }

    /**
     * The ustaz begins before the set time (owner 2027-01-02): the class simply starts now, as long as planned, so joining,
     * closing, হাজিরা and the countdowns all follow. Students hear of it from live:notify once it can be joined.
     */
    public function startNow(LiveClass $class): void
    {
        if ($class->stateAt() !== LiveClass::UPCOMING) {
            throw ValidationException::withMessages(['live_class' => __('live.not_current')]);
        }
        $before = $this->facts($class);
        $start = CarbonImmutable::now()->startOfMinute();
        $minutes = $class->durationMinutes();
        DB::transaction(function () use ($class, $start, $minutes, $before) {
            $class->update(['starts_at' => $start, 'ends_at' => $minutes === null ? null : $start->addMinutes($minutes)]);
            $class->deliveries()->delete();   // a reminder that named the old time is followed by "it is starting"
            // A course's class is held on the day it goes live.
            $class->lesson?->update(['held_on' => $start->format('Y-m-d'), 'date_label' => \App\Services\Import\BengaliText::formatDateLabel($start->format('Y-m-d'))]);
            $this->audit->log('live_class.started_early', $class, before: $before, after: $this->facts($class));
        });
    }

    /** During the class: let it go on past its time. */
    public function allowOverrun(LiveClass $class): void
    {
        if (! $class->isOpen()) {
            throw ValidationException::withMessages(['live_class' => __('live.not_current')]);
        }
        $before = $this->facts($class);
        $class->update(['may_run_over' => true]);
        $this->audit->log('live_class.updated', $class, before: $before, after: $this->facts($class));
    }

    /** The ustaz finished: the join button goes away at once. */
    public function end(LiveClass $class): void
    {
        if (! $class->isOpen()) {
            throw ValidationException::withMessages(['live_class' => __('live.not_current')]);
        }
        $class->update(['ended_at' => now()]);
        $this->audit->log('live_class.ended', $class, after: $this->facts($class));
    }

    /** Remove a finished or cancelled class from the lists. A coming one is cancelled first, so students are told. */
    public function delete(LiveClass $class): void
    {
        if (in_array($class->stateAt(), [LiveClass::UPCOMING, LiveClass::OPEN], true)) {
            throw ValidationException::withMessages(['live_class' => __('live.cancel_first')]);
        }
        DB::transaction(function () use ($class) {
            $this->audit->log('live_class.deleted', $class, before: $this->facts($class));
            $this->notifications->forgetSubject(self::SUBJECT, (int) $class->getKey());
            $class->delete();
        });
    }

    /**
     * A course's class was saved: $live = its live details, null = it is a recorded class. A coming live class that is
     * switched to recorded is cancelled (its students are told); a finished one stays as it was.
     */
    public function syncLesson(Lesson $lesson, ?array $live, User $by): void
    {
        LiveClass::query()->where('lesson_id', $lesson->getKey())->where('course_id', '!=', $lesson->course_id)->update(['course_id' => $lesson->course_id]);
        $current = LiveClass::query()->current()->where('lesson_id', $lesson->getKey())->orderByDesc('id')->first();

        if ($live === null) {
            if ($current) {
                $this->cancel($current);
            }

            return;
        }
        $data = [...$live, 'title' => $lesson->title, 'note' => null, 'course_id' => $lesson->course_id, 'lesson_id' => $lesson->getKey()];
        $current ? $this->update($current, $data) : $this->create($data, $by);
    }

    /** Before a course's class is deleted (its live classes go with it): tell students, clear their bell rows. */
    public function forgetLesson(Lesson $lesson): void
    {
        foreach (LiveClass::query()->where('lesson_id', $lesson->getKey())->get() as $class) {
            if (in_array($class->stateAt(), [LiveClass::UPCOMING, LiveClass::OPEN], true)) {
                $this->cancel($class, link: false);
            } else {
                $this->notifications->forgetSubject(self::SUBJECT, (int) $class->getKey());
            }
        }
    }

    /** Classes this student can join right now (menu badge). */
    public function openCountFor(User $student): int
    {
        return LiveClass::query()->joinableAt()->visibleTo($student)->count();
    }

    /** The class to show on the student's dashboard: open now, else the next one within a day. */
    public function nextFor(User $student): ?LiveClass
    {
        return $this->first(LiveClass::query()->visibleTo($student)->with('course:id,title'), now()->addDay());
    }

    /** The public class to announce on the homepage: open now, else the next one within a week. */
    public function nextPublic(): ?LiveClass
    {
        return $this->first(LiveClass::query()->openToEveryone(), now()->addWeek());
    }

    /** One that can be joined now, else the earliest that starts before $until. @param  Builder<LiveClass>  $query */
    private function first(Builder $query, \DateTimeInterface $until): ?LiveClass
    {
        $query->orderBy('starts_at')->orderBy('id');

        return (clone $query)->joinableAt()->first()
            ?? $query->current()->where('starts_at', '<=', $until)->first();
    }

    /** @return list<CarbonImmutable> */
    private function dates(CarbonImmutable $first, array $days, ?CarbonImmutable $until): array
    {
        $dates = [$first];
        if ($days !== [] && $until !== null) {
            for ($at = $first->addDay(); $at->startOfDay()->lte($until->startOfDay()); $at = $at->addDay()) {
                if (in_array($at->dayOfWeek, $days, true)) {
                    $dates[] = $at;
                }
                if (count($dates) > self::MAX_SERIES) {
                    throw ValidationException::withMessages(['repeat_until' => __('live.too_many', ['n' => bn(self::MAX_SERIES)])]);
                }
            }
        }

        return $dates;
    }

    /** The form knows minutes only, so seconds never count as a new time. */
    private function moves(LiveClass $class, CarbonImmutable $start): bool
    {
        return $class->starts_at->format('Y-m-d H:i') !== $start->format('Y-m-d H:i');
    }

    private function apply(LiveClass $class, array $data, CarbonImmutable $start): void
    {
        $moved = $this->moves($class, $start);
        $class->update([
            ...$this->fields($data),
            'starts_at' => $start,
            'ends_at' => $this->endOf($start, $data),
            ...($moved ? ['staff_alerted_at' => null] : []),
        ]);
        $class->unsetRelation('course');
        if ($moved) {
            $class->deliveries()->delete();   // the reminders are sent again for the new time
            $class->emails()->delete();
        }
    }

    /** Later classes of the same series that are still to come. @return Collection<int, LiveClass> */
    private function later(LiveClass $class): Collection
    {
        return $class->series_id === null ? collect() : LiveClass::query()->current()
            ->where('series_id', $class->series_id)->whereKeyNot($class->getKey())
            ->where('starts_at', '>', $class->starts_at)
            ->orderBy('starts_at')->get();
    }

    /** No length given = no fixed end. */
    private function endOf(CarbonImmutable $start, array $data): ?CarbonImmutable
    {
        return $data['duration'] === null ? null : $start->addMinutes($data['duration']);
    }

    private function fields(array $data): array
    {
        return [
            'title' => $data['title'],
            'note' => $data['note'],
            'mode' => $data['mode'],
            'url' => $data['mode'] === LiveClass::MODE_AUDIO ? null : $data['url'],
            'audience' => $data['audience'],
            'course_id' => $data['audience'] === LiveClass::AUDIENCE_COURSE || isset($data['lesson_id']) ? $data['course_id'] : null,
            'may_run_over' => $data['may_run_over'] ?? true,
            'send_email' => $data['send_email'],
            // Only a course's class has a place to keep a recording.
            'record' => ($data['record'] ?? false) && $data['mode'] === LiveClass::MODE_AUDIO && isset($data['lesson_id']),
        ];
    }

    /** For the audit log. The link itself stays out: a Zoom link carries its passcode. */
    private function facts(LiveClass $class): array
    {
        return [
            'title' => $class->title,
            'audience' => $class->audience,
            'course_id' => $class->course_id,
            'service' => $class->provider(),
            'starts_at' => $class->starts_at->format('Y-m-d H:i'),
            'ends_at' => $class->ends_at?->format('Y-m-d H:i'),
            'ends_sharp' => $class->endsSharp(),
        ];
    }

    private function when(LiveClass $class): string
    {
        // Notifications are Bengali, also when the staff member works in English.
        $locale = app()->getLocale();
        app()->setLocale('bn');
        try {
            return (string) dt_label($class->starts_at);
        } finally {
            app()->setLocale($locale);
        }
    }

    private function tell(LiveClass $class, string $title, string $body, ?string $url = null): void
    {
        $url ??= route('student.live.show', $class);
        $class->audienceQuery()->chunkById(200, function ($students) use ($class, $title, $body, $url) {
            foreach ($students as $student) {
                $this->notifications->notify($student, self::SUBJECT, $title, $body, $url, self::SUBJECT, (int) $class->getKey());
            }
        });
    }
}
