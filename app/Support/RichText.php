<?php

namespace App\Support;

/**
 * Short admin-written rich text (e.g. the homepage "about the ustaz" bio) → safe HTML.
 *
 * Values written by x-ui.rich-editor are HTML and go through HtmlSanitizer's allow-list. Older values
 * were plain text typed into a textarea (line breaks only): those are escaped and turned into paragraphs,
 * so nothing saved before the editor existed loses its layout or is ever rendered as markup.
 */
final class RichText
{
    public static function toHtml(?string $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        if (! self::looksLikeHtml($value)) {
            $paragraphs = preg_split('/\R{2,}/u', str_replace("\r\n", "\n", $value)) ?: [];

            return implode('', array_map(
                fn (string $p) => '<p>'.str_replace("\n", '<br>', e(trim($p))).'</p>',
                array_filter($paragraphs, fn (string $p) => trim($p) !== ''),
            ));
        }

        $html = str_replace('<p></p>', '', HtmlSanitizer::clean(self::paragraphs($value)));

        // An editor that was cleared still leaves "<br>" or "<p></p>" behind — that is empty, not a bio.
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) === '' ? '' : $html;
    }

    /** The same text for a bell, a list or a plain-text mail: no tags, one line per paragraph or list item. */
    public static function toText(?string $value): string
    {
        $html = preg_replace('#<br\s*/?>|</(p|h[2-4]|li|blockquote|pre)>#i', "$0\n", self::toHtml($value)) ?? '';

        return trim(preg_replace('/[ \t\x{00A0}]*\n\s*/u', "\n", html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
    }

    /** For x-mail::rich: colour names become classes of the mail theme, site paths full addresses, and it stays on one line
     *  (a blank line would hand the rest to the mail's Markdown parser). */
    public static function forMail(?string $value): string
    {
        return strtr(preg_replace(['/\s*\R\s*/u', '#<p>(\s|\x{00A0}|<br\s*/?>)*</p>#u'], [' ', ''], self::toHtml($value)) ?? '', [
            ' data-color="' => ' class="c-', ' href="/' => ' href="'.rtrim((string) config('app.url'), '/').'/',
        ]);
    }

    /** Browsers put each new line of the editor in a <div> and leave the first one bare; as paragraphs the lines stay apart. */
    private static function paragraphs(string $html): string
    {
        $html = preg_replace('#<(/?)div\b[^>]*>#i', '<$1p>', $html) ?? $html;

        return preg_replace('#^(?!\s*<(?:p|h[1-6]|ul|ol|blockquote|pre)\b)(.+?)(?=<(?:p|h[1-6]|ul|ol|blockquote|pre)\b|$)#is', '<p>$1</p>', $html, 1) ?? $html;
    }

    private static function looksLikeHtml(string $value): bool
    {
        return (bool) preg_match('/<\s*\/?\s*[a-z][a-z0-9]*[\s>\/]/i', $value);
    }
}
