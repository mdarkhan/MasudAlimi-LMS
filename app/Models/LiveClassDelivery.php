<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['live_class_id', 'user_id', 'soon_at', 'live_at', 'email_status'])]
class LiveClassDelivery extends Model
{
    public const EMAIL_PENDING = 'pending';

    public const EMAIL_SENT = 'sent';

    public const EMAIL_FAILED = 'failed';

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
