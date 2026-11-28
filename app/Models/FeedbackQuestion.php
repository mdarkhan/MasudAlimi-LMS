<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['feedback_form_id', 'type', 'body', 'help_text', 'is_required', 'allow_other', 'sort_order'])]
class FeedbackQuestion extends Model
{
    public const TYPE_SHORT_TEXT = 'short_text';

    public const TYPE_PARAGRAPH = 'paragraph';

    public const TYPE_SINGLE = 'single';

    public const TYPE_MULTIPLE = 'multiple';

    public const TYPE_DROPDOWN = 'dropdown';

    public const TYPE_YES_NO = 'yes_no';

    public const TYPE_RATING = 'rating';

    public const TYPE_SCALE = 'scale';

    /** Builder order. */
    public const TYPES = [
        self::TYPE_SINGLE, self::TYPE_MULTIPLE, self::TYPE_DROPDOWN, self::TYPE_YES_NO,
        self::TYPE_RATING, self::TYPE_SCALE, self::TYPE_SHORT_TEXT, self::TYPE_PARAGRAPH,
    ];

    /** Yes/No questions always get exactly these two options (Bengali content, never localised). */
    public const YES_NO_OPTIONS = ['হ্যাঁ', 'না'];

    /** Ratings are 1..RATING_MAX stars; a scale is 1..SCALE_MAX. */
    public const RATING_MAX = 5;

    public const SCALE_MAX = 10;

    public const SHORT_TEXT_MAX = 300;

    public const PARAGRAPH_MAX = 3000;

    public const OTHER_MAX = 300;

    /** The value a student's "other" choice posts instead of an option id. */
    public const OTHER = 'other';

    protected function casts(): array
    {
        return ['is_required' => 'boolean', 'allow_other' => 'boolean'];
    }

    /** Answered by picking stored options. */
    public function hasOptions(): bool
    {
        return in_array($this->type, [self::TYPE_SINGLE, self::TYPE_MULTIPLE, self::TYPE_DROPDOWN, self::TYPE_YES_NO], true);
    }

    /** Options the admin writes (yes/no's are fixed). */
    public function hasEditableOptions(): bool
    {
        return in_array($this->type, [self::TYPE_SINGLE, self::TYPE_MULTIPLE, self::TYPE_DROPDOWN], true);
    }

    /** Exactly one option may be picked. */
    public function isSingleChoice(): bool
    {
        return in_array($this->type, [self::TYPE_SINGLE, self::TYPE_DROPDOWN, self::TYPE_YES_NO], true);
    }

    /** Only radio/checkbox questions can carry an "other: ____" choice. */
    public static function supportsOther(string $type): bool
    {
        return in_array($type, [self::TYPE_SINGLE, self::TYPE_MULTIPLE], true);
    }

    public function acceptsOther(): bool
    {
        return $this->allow_other && self::supportsOther($this->type);
    }

    public function isText(): bool
    {
        return in_array($this->type, [self::TYPE_SHORT_TEXT, self::TYPE_PARAGRAPH], true);
    }

    /** Rating (stars) or scale — stored in rating_value. */
    public function isNumeric(): bool
    {
        return in_array($this->type, [self::TYPE_RATING, self::TYPE_SCALE], true);
    }

    public function maxValue(): int
    {
        return $this->type === self::TYPE_SCALE ? self::SCALE_MAX : self::RATING_MAX;
    }

    /** @return BelongsTo<FeedbackForm, $this> */
    public function form(): BelongsTo
    {
        return $this->belongsTo(FeedbackForm::class, 'feedback_form_id');
    }

    /** @return HasMany<FeedbackOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(FeedbackOption::class)->orderBy('sort_order')->orderBy('id');
    }
}
