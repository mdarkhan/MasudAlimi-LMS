<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['faq_section_id', 'question', 'answer', 'audience', 'sort_order', 'is_published'])]
class Faq extends Model
{
    public const AUDIENCES = ['public', 'students', 'both'];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_published' => 'boolean',
        ];
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(FaqSection::class, 'faq_section_id');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(FaqVote::class);
    }

    /** @param  Builder<Faq>  $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true);
    }

    /** Shown on the public homepage. @param  Builder<Faq>  $query */
    public function scopeForPublic(Builder $query): void
    {
        $query->published()->whereIn('audience', ['public', 'both']);
    }

    /** Shown on the student panel's help page. @param  Builder<Faq>  $query */
    public function scopeForStudents(Builder $query): void
    {
        $query->published()->whereIn('audience', ['students', 'both']);
    }
}
