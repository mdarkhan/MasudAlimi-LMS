<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A message staff sent to students. Written only by AnnouncementService. Body is plain text, always escaped. */
#[Fillable(['title', 'body', 'link', 'audience', 'course_id', 'send_email', 'recipients_count', 'created_by'])]
class Announcement extends Model
{
    public const AUDIENCE_ALL = 'all';
    public const AUDIENCE_COURSE = 'course';

    protected function casts(): array
    {
        return ['send_email' => 'boolean', 'recipients_count' => 'integer'];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(AnnouncementRecipient::class);
    }
}
