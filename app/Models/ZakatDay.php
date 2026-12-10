<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user's Zakat day (owner 2026-12-10): the date they picked and its Hijri day/month — the anniversary
 * recurs on that Hijri date every year. Written only by ZakatDayService. Never holds an amount.
 */
#[Fillable(['user_id', 'picked_date', 'hijri_day', 'hijri_month', 'remind_days', 'email'])]
class ZakatDay extends Model
{
    protected function casts(): array
    {
        return [
            'picked_date' => 'immutable_date',
            'hijri_day' => 'integer',
            'hijri_month' => 'integer',
            'remind_days' => 'array',
            'email' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
