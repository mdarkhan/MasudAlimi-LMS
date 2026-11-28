<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One student's submission to a form (at most one per form). Written only by FeedbackResponseService. */
#[Fillable(['feedback_form_id', 'user_id', 'source', 'respondent_name', 'respondent_phone', 'respondent_email', 'submitted_at'])]
class FeedbackResponse extends Model
{
    public const SOURCE_STUDENT = 'student';

    /** Answered through the form's public link (no account). */
    public const SOURCE_PUBLIC = 'public';

    public function isPublic(): bool
    {
        return $this->source === self::SOURCE_PUBLIC;
    }

    /** Who answered, for staff — the student's name, or what a public respondent typed. */
    public function respondentName(): ?string
    {
        return $this->isPublic() ? $this->respondent_name : $this->student?->name;
    }

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime'];
    }

    /** @return BelongsTo<FeedbackForm, $this> */
    public function form(): BelongsTo
    {
        return $this->belongsTo(FeedbackForm::class, 'feedback_form_id');
    }

    /** @return BelongsTo<User, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasMany<FeedbackAnswer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(FeedbackAnswer::class);
    }
}
