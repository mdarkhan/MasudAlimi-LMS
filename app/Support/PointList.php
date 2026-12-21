<?php

namespace App\Support;

/**
 * Plain admin text → paragraphs + a numbered list, for notices and a course's registration details
 * (owner 2026-12-20). A list is either one item per line ("১. …", "2) …", "- …", "• …") or, when the text is
 * one block, an inline run "১. … ২. … ৩. …" numbered 1, 2, 3… in order — at least three, so a stray "৫." in a
 * sentence is never taken for a list. Items with a short "label: text" keep the label apart (shown bold).
 * Returns plain strings only; views always escape them.
 */
final class PointList
{
    /** @return array{intro: list<string>, items: list<array{label: ?string, text: string}>, outro: list<string>} */
    public static function parse(?string $text): array
    {
        $body = str_replace(["\r\n", "\r"], "\n", trim((string) $text));
        $out = ['intro' => [], 'items' => [], 'outro' => []];
        if ($body === '') {
            return $out;
        }

        $marker = '/^\s*(?:[০-৯0-9]{1,2}[.)]|[-•*])\s+(.+)$/u';
        $lines = array_values(array_filter(array_map('trim', explode("\n", $body)), fn ($l) => $l !== ''));
        // A number alone on its line ("১" then the text on the next line, as pasted from a phone notice) joins its text.
        for ($i = 0; $i < count($lines) - 1; $i++) {
            if (preg_match('/^([০-৯0-9]{1,2})[.)]?$/u', $lines[$i], $n) && ! preg_match('/^[০-৯0-9]{1,2}[.)]?$/u', $lines[$i + 1])) {
                array_splice($lines, $i, 2, [$n[1].'. '.$lines[$i + 1]]);
            }
        }

        if (count(preg_grep($marker, $lines)) >= 2) {
            foreach ($lines as $line) {
                if (preg_match($marker, $line, $m)) {
                    $out['items'][] = self::item($m[1]);
                } else {
                    $out[$out['items'] === [] ? 'intro' : 'outro'][] = $line;
                }
            }

            return $out;
        }

        $flat = preg_replace('/\s+/u', ' ', $body);
        preg_match_all('/(?<=^|\s)([০-৯0-9]{1,2})[.)]\s/u', $flat, $found, PREG_OFFSET_CAPTURE);
        $digits = array_combine(mb_str_split('০১২৩৪৫৬৭৮৯'), range(0, 9));
        $cuts = [];
        $expect = 1;
        foreach ($found[1] as $i => [$number]) {
            if ((int) strtr($number, $digits) === $expect) {
                $cuts[] = [$found[0][$i][1], strlen($found[0][$i][0])];
                $expect++;
            }
        }

        if (count($cuts) < 3) {
            $out['intro'] = $lines;

            return $out;
        }

        $intro = trim(substr($flat, 0, $cuts[0][0]));
        if ($intro !== '') {
            $out['intro'][] = $intro;
        }
        foreach ($cuts as $i => [$at, $len]) {
            $end = $cuts[$i + 1][0] ?? strlen($flat);
            $piece = trim(substr($flat, $at + $len, $end - $at - $len));
            // The last item may run into a closing line ("… উপহার। শুরু: ২ জানুয়ারি") — keep that line apart.
            if (! isset($cuts[$i + 1]) && preg_match('/^(.+?[।.!?])\s+([^।:：]{1,24}[:：].+)$/u', $piece, $m)) {
                $piece = $m[1];
                $out['outro'][] = trim($m[2]);
            }
            $out['items'][] = self::item($piece);
        }

        return $out;
    }

    /** @return array{label: ?string, text: string} "পরিচালক: উস্তায …" → label + text when the label is short. */
    private static function item(string $text): array
    {
        if (preg_match('/^([^:：।]{1,28})[:：]\s*(.+)$/u', $text, $m)) {
            return ['label' => trim($m[1]), 'text' => trim($m[2])];
        }

        return ['label' => null, 'text' => $text];
    }
    /** True when the value is HTML from the rich editor (not plain text typed before it existed). */
    public static function looksLikeHtml(string $value): bool
    {
        return (bool) preg_match('/<\s*\/?\s*[a-z][a-z0-9]*[\s>\/]/i', $value);
    }

    /**
     * Plain text → safe HTML with the same structure as parse(): paragraphs, then an ordered list (a "label:" is
     * bold), then the closing paragraphs. Everything is escaped. Used to show old plain details and to seed the
     * rich editor with them.
     */
    public static function toHtml(?string $text): string
    {
        $blocks = self::parse($text);
        $html = '';
        foreach ($blocks['intro'] as $p) {
            $html .= '<p>'.e($p).'</p>';
        }
        if ($blocks['items'] !== []) {
            $html .= '<ol>';
            foreach ($blocks['items'] as $item) {
                $html .= '<li>'.($item['label'] ? '<strong>'.e($item['label']).':</strong> ' : '').e($item['text']).'</li>';
            }
            $html .= '</ol>';
        }
        foreach ($blocks['outro'] as $p) {
            $html .= '<p>'.e($p).'</p>';
        }

        return $html;
    }
}
