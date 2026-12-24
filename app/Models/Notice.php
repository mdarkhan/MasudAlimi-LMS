<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['title', 'body', 'tone', 'show_card', 'show_ticker', 'link_url', 'link_label', 'is_active', 'starts_at', 'ends_at', 'priority', 'audience', 'created_by'])]
class Notice extends Model
{
    public const AUDIENCE_PUBLIC = 'public';
    public const AUDIENCE_STUDENTS = 'students';
    public const AUDIENCE_ALL = 'all';

    /** Look of a notice (owner 2026-12-20): announcement = brand green + megaphone, info = blue, urgent = red + warning. */
    public const TONES = ['announcement', 'info', 'urgent'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'priority' => 'integer',
            'show_card' => 'boolean',
            'show_ticker' => 'boolean',
        ];
    }

    /**
     * Currently live by SERVER time: active, started (or no start), not ended (or no
     * end). No cron flips a flag — the window is evaluated at read time (brief §14).
     *
     * @param  Builder<Notice>  $query
     */
    public function scopeActiveAt(Builder $query, ?CarbonInterface $now = null): void
    {
        $now ??= now();

        $query->where('is_active', true)
            ->where(fn ($w) => $w->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($w) => $w->whereNull('ends_at')->orWhere('ends_at', '>=', $now));
    }

    /**
     * Notices for a given audience — the audience itself plus "all".
     *
     * @param  Builder<Notice>  $query
     */
    public function scopeForAudience(Builder $query, string $audience): void
    {
        $query->whereIn('audience', array_unique([$audience, self::AUDIENCE_ALL]));
    }

    /** Live public notices that asked for the scrolling line under the header, highest priority first. */
    public static function ticker(): \Illuminate\Support\Collection
    {
        return static::query()->activeAt()->forAudience(self::AUDIENCE_PUBLIC)
            ->where('show_ticker', true)
            ->orderByDesc('priority')->orderByDesc('id')
            ->get();
    }

    /** Speed steps of the scrolling line (admin → notices): step n passes 2n characters a second. */
    public const TICKER_SPEEDS = [1, 10];

    /**
     * How often the texts are repeated in one round, so that a round is wider than any screen (a character is about 6px)
     * and the line never runs empty before it starts again; and the round's length in characters, gaps included.
     *
     * @param  iterable<string>  $texts
     * @return array{repeat: int, length: int}
     */
    public static function tickerRound(iterable $texts): array
    {
        $length = max(1, (int) collect($texts)->sum(fn (string $t) => mb_strlen($t) + 8));
        $repeat = (int) ceil(260 / $length);

        return ['repeat' => max(1, $repeat), 'length' => $length * max(1, $repeat)];
    }

    /** The one short line the ticker shows: the title, else the start of the body. */
    public function tickerText(): string
    {
        return $this->title ?: \Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', $this->body), 160);
    }

    /**
     * The body split for display: paragraphs, a numbered list and paragraphs after it (App\Support\PointList).
     *
     * @return array{intro: list<string>, items: list<array{label: ?string, text: string}>, outro: list<string>}
     */
    public function contentBlocks(): array
    {
        return \App\Support\PointList::parse($this->body);
    }
}
