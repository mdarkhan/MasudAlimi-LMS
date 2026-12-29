<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A message staff sent to students. Written only by AnnouncementService. Body: HTML from the editor, cleaned by RichText on save and on display (older ones are plain text). */
#[Fillable(['title', 'body', 'tone', 'link', 'audience', 'course_id', 'send_email', 'recipients_count', 'created_by'])]
class Announcement extends Model
{
    public const AUDIENCE_ALL = 'all';
    public const AUDIENCE_COURSE = 'course';

    /** Every active student EXCEPT those enrolled on the course or with a live registration for it (owner 2026-12-29). */
    public const AUDIENCE_EXCEPT_COURSE = 'except_course';

    public const AUDIENCES = [self::AUDIENCE_ALL, self::AUDIENCE_COURSE, self::AUDIENCE_EXCEPT_COURSE];

    /** Does this audience name a course? */
    public static function needsCourse(string $audience): bool
    {
        return in_array($audience, [self::AUDIENCE_COURSE, self::AUDIENCE_EXCEPT_COURSE], true);
    }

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
