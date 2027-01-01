<?php

namespace App\Services\Attendance;

use App\Models\Lesson;
use App\Models\LiveClass;
use App\Models\MediaProgress;
use App\Models\User;
use App\Services\Students\StudentActing;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of media_progress (owner 2027-01-01): how much of a class each student actually played.
 *
 * The page sends the stretches it played since its last report ([start, end] seconds of the class). They are merged with
 * what was played before, so dragging to the end, skipping ahead or listening twice never adds seconds that were not
 * heard. Nothing the page says about time is trusted (hard rule 3): a report may only add as many seconds as the server's
 * own clock allows since the last one, at the fastest speed the players offer (2×). It measures playing, not attention.
 */
final class MediaProgressService
{
    /** How often the page reports while it plays. */
    public const BEAT_SECONDS = 15;

    /** The players' fastest speed is 2×; a little over it for clocks that drift. */
    private const SPEED = 2.05;

    private const SLACK_SECONDS = 20;

    /** A first report, or one after a long gap, may bring this much. */
    private const FIRST_SECONDS = 40;

    /** A gap longer than this starts a new sitting. */
    private const SESSION_GAP_SECONDS = 600;

    /** The longest class we measure (a longer claimed length is cut). */
    private const MAX_DURATION = 6 * 3600;

    /** A live report more than this after the last one adds nothing (the page was away). */
    private const LIVE_GAP_SECONDS = 90;

    private const LIVE_STEP_SECONDS = 45;

    /** Played this share of a recording: the class is done (course completion), however late. */
    public const DONE_SHARE = 0.9;

    public function __construct(
        private readonly PresenceService $presence,
        private readonly \App\Services\Progress\LessonProgressService $progress,
    ) {}

    /**
     * A report from the audio player or the YouTube player.
     *
     * @param  list<mixed>  $segments  [[start, end], …] in seconds of the class
     */
    public function record(User $student, Lesson $lesson, string $kind, array $segments, ?float $clientDuration): ?MediaProgress
    {
        // A staff member looking at a student's panel is not that student.
        if (StudentActing::active() || ! in_array($kind, ['audio', 'video'], true)) {
            return null;
        }

        $row = DB::transaction(function () use ($student, $lesson, $kind, $segments, $clientDuration) {
            $row = MediaProgress::query()->createOrFirst(['user_id' => $student->getKey(), 'lesson_id' => $lesson->getKey(), 'kind' => $kind]);
            $row = MediaProgress::query()->whereKey($row->getKey())->lockForUpdate()->firstOrFail();

            $duration = $this->durationFor($lesson, $kind, $row, $clientDuration);
            if ($duration <= 0) {
                return $row;
            }

            $now = CarbonImmutable::now();
            $gap = $row->beat_at ? $row->beat_at->diffInSeconds($now, true) : null;
            $newSitting = $gap === null || $gap > self::SESSION_GAP_SECONDS;
            $allowance = $newSitting ? self::FIRST_SECONDS : $gap * self::SPEED + self::SLACK_SECONDS;

            $fresh = self::fit(self::clean($segments, $duration), $allowance);
            $merged = self::merge(array_merge($row->segments ?? [], $fresh));
            $heard = (int) min($duration, round(self::total($merged)));

            $row->fill([
                'duration_seconds' => $duration,
                'segments' => $merged,
                'heard_seconds' => $heard,
                'played_seconds' => $row->played_seconds + (int) round(self::total($fresh)),
                'sessions' => $row->sessions + ($newSitting && $fresh !== [] ? 1 : 0),
                'first_at' => $row->first_at ?? ($fresh !== [] ? $now : null),
                'last_at' => $fresh !== [] ? $now : $row->last_at,
                'beat_at' => $now,
            ]);
            if ($this->inTime($lesson, $now)) {
                $row->in_time_seconds = $heard;
            }
            $row->save();

            return $row;
        });

        // Course completion: the class is done once 90 % of it was played, in time or not. Only the server says so now;
        // a drag to the end no longer ticks it (the student's own "done" button still can, as before).
        if ($row->duration_seconds > 0 && $row->heard_seconds >= $row->duration_seconds * self::DONE_SHARE
            && \App\Support\Features::on('lesson_progress') && ! $this->progress->isCompleted($student, $lesson)) {
            $this->progress->setCompleted($student, $lesson, true);
        }

        return $row;
    }

    /**
     * A student's page still plays a live audio class (LiveListenerService::here, about every half minute). Their share is
     * the time they were there while the ustaz was on air, out of live_classes.aired_seconds.
     */
    public function liveBeat(LiveClass $class, User $student): void
    {
        if (StudentActing::active() || $class->lesson_id === null || ! $student->isStudent() || ! $class->onAir()) {
            return;
        }
        $lesson = $class->lesson;
        if ($lesson === null) {
            return;
        }

        DB::transaction(function () use ($class, $student, $lesson) {
            $row = MediaProgress::query()->createOrFirst(['user_id' => $student->getKey(), 'lesson_id' => $lesson->getKey(), 'kind' => 'live']);
            $row = MediaProgress::query()->whereKey($row->getKey())->lockForUpdate()->firstOrFail();
            $now = CarbonImmutable::now();
            $gap = $row->beat_at ? $row->beat_at->diffInSeconds($now, true) : null;
            $step = $gap !== null && $gap <= self::LIVE_GAP_SECONDS ? (int) min($gap, self::LIVE_STEP_SECONDS) : 0;
            $aired = max((int) $class->aired_seconds, 1);
            $heard = min($aired, $row->heard_seconds + $step);

            $row->fill([
                'duration_seconds' => $aired,
                'heard_seconds' => $heard,
                'played_seconds' => $row->played_seconds + $step,
                'sessions' => $row->sessions + ($gap === null || $gap > self::LIVE_GAP_SECONDS ? 1 : 0),
                'first_at' => $row->first_at ?? $now,
                'last_at' => $now,
                'beat_at' => $now,
            ]);
            if ($this->inTime($lesson, $now)) {
                $row->in_time_seconds = $heard;
            }
            $row->save();
        });
    }

    /** The ustaz's page is still on air: add the time since its last sign of life (LiveBroadcastService::beat). */
    public static function airedStep(?\DateTimeInterface $lastSeen): int
    {
        if ($lastSeen === null) {
            return 0;
        }
        $gap = CarbonImmutable::instance($lastSeen)->diffInSeconds(CarbonImmutable::now(), true);

        return $gap <= self::LIVE_GAP_SECONDS ? (int) min($gap, self::LIVE_STEP_SECONDS) : 0;
    }

    private function inTime(Lesson $lesson, CarbonImmutable $now): bool
    {
        $course = $lesson->course;

        return $course === null || ! $course->presence_on || $now->lte($this->presence->deadline($course, $lesson));
    }

    /** The class's length: our own file's, else what the page said the first time (kept, so it cannot shrink later). */
    private function durationFor(Lesson $lesson, string $kind, MediaProgress $row, ?float $clientDuration): int
    {
        $known = $kind === 'audio' ? (int) ($lesson->audioFile?->duration_seconds ?? 0) : 0;
        $seconds = $known > 0 ? $known : ($row->duration_seconds > 0 ? $row->duration_seconds : (int) round((float) $clientDuration));

        return $seconds >= 30 ? min($seconds, self::MAX_DURATION) : 0;
    }

    /**
     * Only well-formed stretches inside the class, at most 200 of them.
     *
     * @param  list<mixed>  $segments
     * @return list<array{0: float, 1: float}>
     */
    public static function clean(array $segments, int $duration): array
    {
        $out = [];
        foreach (array_slice($segments, 0, 200) as $s) {
            if (! is_array($s) || count($s) !== 2 || ! is_numeric($s[0] ?? null) || ! is_numeric($s[1] ?? null)) {
                continue;
            }
            $a = max(0.0, (float) $s[0]);
            $b = min((float) $duration, (float) $s[1]);
            if (is_finite($a) && is_finite($b) && $b > $a) {
                $out[] = [round($a, 1), round($b, 1)];
            }
        }

        return $out;
    }

    /**
     * Keep stretches in the order they were sent until the seconds the clock allows are used up.
     *
     * @param  list<array{0: float, 1: float}>  $segments
     * @return list<array{0: float, 1: float}>
     */
    public static function fit(array $segments, float $allowance): array
    {
        $out = [];
        foreach ($segments as [$a, $b]) {
            if ($allowance <= 0) {
                break;
            }
            $b = min($b, $a + $allowance);
            $allowance -= $b - $a;
            $out[] = [$a, round($b, 1)];
        }

        return $out;
    }

    /**
     * Sorted, with overlapping stretches joined (and gaps too short to matter: a third of a second).
     *
     * @param  list<array{0: float|int, 1: float|int}>  $segments
     * @return list<array{0: float, 1: float}>
     */
    public static function merge(array $segments): array
    {
        $segments = array_values(array_filter($segments, fn ($s) => is_array($s) && count($s) === 2 && $s[1] > $s[0]));
        usort($segments, fn ($x, $y) => $x[0] <=> $y[0]);
        $out = [];
        foreach ($segments as [$a, $b]) {
            $last = count($out) - 1;
            if ($last >= 0 && $a <= $out[$last][1] + 0.3) {
                $out[$last][1] = max($out[$last][1], (float) $b);
            } else {
                $out[] = [(float) $a, (float) $b];
            }
        }

        return $out;
    }

    /** @param  list<array{0: float, 1: float}>  $segments */
    public static function total(array $segments): float
    {
        return array_sum(array_map(fn ($s) => $s[1] - $s[0], $segments));
    }
}
