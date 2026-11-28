<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['feedback_response_id', 'feedback_question_id', 'text_value', 'rating_value'])]
class FeedbackAnswer extends Model
{
    protected function casts(): array
    {
        return ['rating_value' => 'integer'];
    }

    /** @return BelongsTo<FeedbackResponse, $this> */
    public function response(): BelongsTo
    {
        return $this->belongsTo(FeedbackResponse::class, 'feedback_response_id');
    }

    /** @return BelongsTo<FeedbackQuestion, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(FeedbackQuestion::class, 'feedback_question_id');
    }

    /** @return BelongsToMany<FeedbackOption, $this> */
    public function options(): BelongsToMany
    {
        return $this->belongsToMany(FeedbackOption::class, 'feedback_answer_options');
    }
}
