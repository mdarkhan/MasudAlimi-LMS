<?php

namespace App\Support;

/**
 * The scale at the left of every upright bar chart (owner 2026-12-25): round steps from zero, at most five, and what they count.
 * Bars are drawn against `top`, never against the tallest value, so a bar's height always agrees with the figures beside it.
 */
final class ChartAxis
{
    /**
     * @param  float  $top  the value at the top line, in the data's own unit
     * @param  list<array{value: float, label: string}>  $ticks  from zero up, evenly spaced
     * @param  string  $unit  what the figures are ("টাকা", "ঘণ্টা", "MB")
     */
    private function __construct(public readonly float $top, public readonly array $ticks, public readonly string $unit) {}

    /** Whole things: people, answers, taka. */
    public static function count(int|float $max, string $unit): self
    {
        return self::build((float) $max, 1, $unit);
    }

    public static function percent(string $unit): self
    {
        return self::fromStep(25, 4, 1, $unit, fn (float $n) => bn((int) $n).'%');
    }

    /** Seconds, shown in minutes or (over two hours) in hours. */
    public static function duration(int $maxSeconds): self
    {
        if ($maxSeconds > 7200) {
            return self::build((float) $maxSeconds, 3600, __('quran_stats.h'));
        }

        return self::build((float) $maxSeconds, 60, __('quran_stats.m'), [1, 2, 5, 10, 15, 20, 30]);
    }

    public static function bytes(int $maxBytes): self
    {
        $gb = $maxBytes >= 1024 ** 3;

        return self::build((float) $maxBytes, $gb ? 1024 ** 3 : 1024 ** 2, $gb ? 'GB' : 'MB', null, $gb ? 0.1 : 1);
    }

    /** A bar's height in percent. A real but tiny value stays visible; nothing is no bar at all. */
    public function height(int|float $value): float
    {
        return $value <= 0 ? 0.0 : round(max(1.5, min(100, $value / $this->top * 100)), 2);
    }

    /** @param  list<int>|null  $steps  the only steps allowed (minutes), else 1, 2, 5 × 10ⁿ */
    private static function build(float $max, int $per, string $unit, ?array $steps = null, float $least = 1): self
    {
        $value = max($max / $per, $least);
        $raw = $value / 5;
        $step = null;
        foreach ($steps ?? [] as $s) {
            if ($s >= $raw) {
                $step = $s;
                break;
            }
        }
        if ($step === null) {
            $size = 10 ** floor(log10($raw));
            $step = collect([1, 2, 5, 10])->map(fn (int $n) => round($n * $size, 6))->first(fn (float $n) => $n >= $raw - 1e-9);
        }
        $step = max($step, $least);

        return self::fromStep($step, (int) ceil(round($value / $step, 6)), $per, $unit,
            fn (float $n) => bn($step < 1 ? rtrim(rtrim(number_format($n, 1), '0'), '.') : number_format($n)));
    }

    private static function fromStep(float $step, int $count, int $per, string $unit, \Closure $label): self
    {
        $ticks = array_map(fn (int $i) => ['value' => $i * $step * $per, 'label' => $label($i * $step)], range(0, $count));

        return new self($step * $count * $per, $ticks, $unit);
    }
}
