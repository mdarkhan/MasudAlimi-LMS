<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * How many rows a list shows per page — every admin list and the student panel's lists (lessons, points,
 * leaderboards). `?per_page=` (one of OPTIONS) changes it AND is remembered on the signed-in user
 * (users.per_page), so every list opens at that size afterwards. One choice per person, shared by all lists —
 * the owner asked for "pick 100 once, see 100 next time".
 */
class PerPage
{
    public const OPTIONS = [25, 50, 100, 200];

    public const DEFAULT = 50;

    public static function resolve(Request $request): int
    {
        $user = $request->user();
        $asked = (int) $request->query('per_page', 0);

        if (in_array($asked, self::OPTIONS, true)) {
            if ($user && (int) $user->per_page !== $asked) {
                $user->forceFill(['per_page' => $asked])->saveQuietly();
            }

            return $asked;
        }

        $saved = (int) ($user?->per_page ?? 0);

        return in_array($saved, self::OPTIONS, true) ? $saved : self::DEFAULT;
    }
}
