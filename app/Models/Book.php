<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'slug', 'title', 'author', 'publisher', 'page_count', 'details', 'cover_path',
    'sort_order', 'is_published',
])]
class Book extends Model
{
    /** @use HasFactory<\Database\Factories\BookFactory> */
    use HasFactory;

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    protected function casts(): array
    {
        return [
            'page_count' => 'integer',
            'sort_order' => 'integer',
            'is_published' => 'boolean',
        ];
    }

    /** @return HasMany<BookPurchaseLink, $this> */
    public function purchaseLinks(): HasMany
    {
        return $this->hasMany(BookPurchaseLink::class)->orderBy('sort_order');
    }

    /** @param  Builder<Book>  $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true);
    }

    public function coverUrl(): ?string
    {
        return $this->cover_path ? Storage::disk(config('filesystems.uploads_disk'))->url($this->cover_path) : null;
    }

    /** @return list<string> the people on the cover ("A | B"); which of them translated is not recorded. */
    public function people(): array
    {
        return array_values(array_filter(array_map('trim', explode('|', (string) $this->author))));
    }

    /** Page title for search results: the book and its people, or fewer of them when the line would be cut off. */
    public function seoTitle(): string
    {
        $people = $this->people();
        foreach ([implode(', ', $people), in_array('মাসউদ আলিমী', $people, true) ? 'মাসউদ আলিমী' : '', $people[0] ?? ''] as $names) {
            if ($names !== '' && mb_strlen($this->title.' — '.$names) <= 55) {
                return $this->title.' — '.$names;
            }
        }

        return $this->title;
    }

    /** Meta description: what staff wrote about the book; a short or missing text is followed by the plain facts. */
    public function seoDescription(): string
    {
        $written = \App\Support\StructuredData::plain((string) $this->details);
        if (mb_strlen($written) >= 50) {
            return $written;
        }

        return trim(implode(' ', array_filter([
            $written !== '' ? rtrim($written, ' ।.').'।' : __('public.book_seo', ['title' => $this->title]),
            $this->people() !== [] ? __('public.book_seo_people', ['names' => implode(', ', $this->people())]) : null,
            filled($this->publisher) ? __('public.book_seo_publisher', ['name' => $this->publisher]) : null,
            $this->page_count ? __('public.book_seo_pages', ['n' => bn($this->page_count)]) : null,
        ])));
    }
}
