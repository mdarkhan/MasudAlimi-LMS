<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The bell reminders one student got about a live class. Emails are LiveClassEmail (email_status is no longer written). */
#[Fillable(['live_class_id', 'user_id', 'soon_at', 'live_at'])]
class LiveClassDelivery extends Model
{
    protected function casts(): array
    {
        return ['soon_at' => 'datetime', 'live_at' => 'datetime'];
    }

    /** @return BelongsTo<LiveClass, $this> */
    public function liveClass(): BelongsTo
    {
        return $this->belongsTo(LiveClass::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
