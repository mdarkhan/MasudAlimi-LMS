<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * The period picker shared by the admin statistics pages: quick choices (?range=7|30|90|month|year|all) or any
 * ?from=Y-m-d&to=Y-m-d. Clamped to today, swapped if reversed, at most two years long.
 */
final class DateRange
{
    public const PRESETS = ['7', '30', '90', 'month', 'year', 'all'];

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: ?string} from, to, active preset */
    public static function fromRequest(Request $request, ?CarbonImmutable $since = null, string $default = '30'): array
    {
        $today = CarbonImmutable::now()->startOfDay();
        $preset = in_array($request->query('range'), self::PRESETS, true) ? (string) $request->query('range') : null;
        $parse = static function ($v): ?CarbonImmutable {
            try {
                return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? CarbonImmutable::createFromFormat('Y-m-d', $v)->startOfDay() : null;
            } catch (\Throwable) {
                return null;
            }
        };
        $from = $parse($request->query('from'));
        $to = $parse($request->query('to'));

        if ($from === null && $to === null) {
            $preset ??= $default;
            [$from, $to] = match ($preset) {
                '7' => [$today->subDays(6), $today],
                '90' => [$today->subDays(89), $today],
                'month' => [$today->startOfMonth(), $today],
                'year' => [$today->subYear()->addDay(), $today],
                'all' => [($since ?? $today)->startOfDay(), $today],
                default => [$today->subDays(29), $today],
            };
        } else {
            $preset = null;
            $from ??= $today->subDays(29);
            $to ??= $today;
        }
        if ($to->gt($today)) {
            $to = $today;
        }
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        if ($from->diffInDays($to) > 730) {
            $from = $to->subDays(730);
        }

        return [$from, $to, $preset];
    }
}
