<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A question set an admin saved for reuse ("সংরক্ষিত টেমপ্লেট"). The built-in templates are
 * not rows — they live in App\Services\Feedback\FeedbackTemplates.
 */
#[Fillable(['title', 'description', 'questions', 'created_by'])]
class FeedbackTemplate extends Model
{
    protected function casts(): array
    {
        return ['questions' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
