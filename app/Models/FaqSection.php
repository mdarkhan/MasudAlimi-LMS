<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'icon', 'color', 'sort_order'])]
class FaqSection extends Model
{
    /** Icons a section may use (all exist in both designs' icon sets). */
    public const ICONS = ['profile', 'lock', 'lessons', 'exam', 'results', 'practice', 'leaderboard', 'points', 'checklist', 'clock', 'bell', 'download', 'quran', 'message', 'settings', 'sparkles', 'document', 'shield'];

    /** Colour names; the classes live in components/faq/tile.blade.php. */
    public const COLORS = ['emerald', 'sky', 'violet', 'amber', 'rose', 'teal', 'indigo', 'slate'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    public function faqs(): HasMany
    {
        return $this->hasMany(Faq::class)->orderBy('sort_order')->orderBy('id');
    }
}
