<?php

namespace App\Support;

use App\Services\Import\BengaliText;

/**
 * Unicode-safe slugs.
 *
 * Unlike Str::slug (which strips every non-ASCII character and would reduce a
 * Bengali title to nothing), this preserves Bengali/Arabic letters and digits so an
 * authored title like "সীরাত-২৮ হিজরতের পূর্বপ্রস্তুতি" becomes a real, readable slug
 * rather than a generic "lesson-2". English titles still get ordinary lowercase
 * Latin slugs.
 *
 * The result is deterministic and safe to place in a URL path (Laravel matches
 * percent-encoded UTF-8 route segments against the stored slug).
 */
class Slug
{
    /**
     * Build a base slug. Keeps Unicode letters, combining marks (Bengali matra /
     * nukta) and numbers; every run of anything else collapses to a single hyphen.
     */
    public static function make(string $text, string $fallback = 'item'): string
    {
        // NFC first so য়/ড়/ঢ় and their matras compare and render consistently.
        $text = BengaliText::normalise($text);
        $text = mb_strtolower($text, 'UTF-8');

        // \p{L} letters, \p{M} combining marks, \p{N} numbers — everything else → "-".
        $slug = preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '-', $text) ?? '';
        $slug = trim($slug, '-');

        return $slug !== '' ? $slug : $fallback;
    }

    /**
     * An English-only slug (a–z, 0–9, "-"), for links people copy into chats where Bengali would turn
     * into %E0%A6… noise. Bengali is transliterated ("রমযান মাহফিল" → "ramayan mahaphil"); the
     * inherent vowel that romanisation adds to a word's last consonant is dropped so words read
     * naturally. Returns $fallback when nothing Latin survives.
     */
    public static function latin(string $text, string $fallback = 'item', int $maxLength = 60): string
    {
        $text = BengaliText::normalise($text);

        $tr = class_exists(\Transliterator::class) ? \Transliterator::create('Any-Latin; Latin-ASCII; Lower()') : null;
        if ($tr) {
            // Romanise each Bengali word on its own, so only those lose the inherent final "a"
            // ("matamata" → "matamat") — English words like "agenda" are left alone.
            $text = preg_replace_callback('/[\x{0980}-\x{09FF}]+/u', function ($m) use ($tr) {
                $word = (string) $tr->transliterate($m[0]);

                return preg_replace('/^([a-z]*[bcdfghjklmnpqrstvwxyz])a$/', '$1', $word, 1) ?? $word;
            }, $text) ?? $text;
            $text = (string) $tr->transliterate($text);   // anything else non-Latin (Arabic, accents)
        }

        $slug = strtolower($text);
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
        $slug = trim($slug, '-');

        if (strlen($slug) > $maxLength) {
            // Cut at a word boundary so the link does not end mid-word.
            $cut = substr($slug, 0, $maxLength + 1);
            $slug = rtrim(str_contains($cut, '-') ? substr($cut, 0, (int) strrpos($cut, '-')) : substr($slug, 0, $maxLength), '-');
        }

        return $slug !== '' ? $slug : $fallback;
    }

    /** True when $value is already an English-only slug. */
    public static function isLatin(string $value): bool
    {
        return (bool) preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $value);
    }

    /**
     * Build a slug that does not yet exist, appending -2, -3, … on collision.
     *
     * @param  callable(string):bool  $exists  returns true if the slug is taken
     */
    public static function unique(string $text, callable $exists, string $fallback = 'item'): string
    {
        $base = self::make($text, $fallback);
        $slug = $base;
        $n = 1;

        while ($exists($slug)) {
            $slug = $base.'-'.(++$n);
        }

        return $slug;
    }
}
