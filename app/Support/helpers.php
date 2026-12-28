<?php

use App\Services\Import\BengaliText;

if (! function_exists('resource_label_html')) {
    /**
     * Render a lesson-resource label safely. Legacy labels embed literal <br /> for
     * line breaks; we keep only those breaks and escape everything else, so a
     * malicious label can never inject markup.
     */
    function resource_label_html(?string $label): string
    {
        $withBreaks = preg_replace('#<br\s*/?>#i', "\n", (string) $label);

        return nl2br(e($withBreaks));
    }
}

if (! function_exists('chat_format')) {
    /**
     * A chat message body for display: HTML-escaped FIRST, then only `*bold*` (WhatsApp
     * style, what Ctrl+B inserts) is turned into <strong>. Nothing else is interpreted, so a
     * body can never inject markup. The client has a mirror of this in the thread component.
     */
    function chat_format(?string $body): \Illuminate\Support\HtmlString
    {
        $escaped = e((string) $body);

        return new \Illuminate\Support\HtmlString(preg_replace('/\*(?=\S)([^*\n]*?\S)\*/u', '<strong>$1</strong>', $escaped) ?? $escaped);
    }
}

if (! function_exists('csv_safe')) {
    /**
     * Neutralise formula injection in a CSV cell (OWASP CSV Injection). A cell
     * starting with =, +, -, @, tab or CR is interpreted as a formula by Excel,
     * Google Sheets and LibreOffice when the file is opened — e.g. a student's own
     * "phone" field (free text, self- or admin-edited: ProfileController::update,
     * StudentUpdateRequest) or an imported name could carry a payload like
     * `=cmd|' /C calc'!A0`. Prefixing with a single quote keeps the value literal
     * and still human-readable in the spreadsheet.
     */
    function csv_safe(int|string|float|null $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}

if (! function_exists('bn')) {
    /**
     * Render a number for display, locale-aware: Bengali digits in the Bengali
     * interface, Latin digits in the English interface. Used for interface figures
     * (counts, points, scores); content strings are unaffected.
     */
    function bn(int|string|float|null $value): string
    {
        if ($value === null) {
            return '';
        }

        $value = (string) $value;

        return app()->getLocale() === 'en'
            ? BengaliText::toLatinDigits($value)
            : BengaliText::toBengaliDigits($value);
    }
}

if (! function_exists('duration_label')) {
    /**
     * A student-facing duration in full: hours (only when there are any), then minutes AND seconds
     * always — 58 s is "0 মিঃ 58 সেঃ", 754 s is "12 মিঃ 34 সেঃ", 3725 s is "1 ঘঃ 2 মিঃ 5 সেঃ" (compact units; en: 12m 34s).
     * Unknown (null) renders as an em dash.
     */
    function duration_label(?int $seconds): string
    {
        if ($seconds === null) {
            return '—';
        }

        $seconds = max(0, $seconds);
        $parts = [];
        if ($seconds >= 3600) {
            $parts[] = __('exams.dur_h', ['count' => bn(intdiv($seconds, 3600))]);
        }
        $parts[] = __('exams.dur_m', ['count' => bn(intdiv($seconds % 3600, 60))]);
        $parts[] = __('exams.dur_s', ['count' => bn($seconds % 60)]);

        return implode(' ', $parts);
    }
}


if (! function_exists('dt_label')) {
    /**
     * Readable date (+ time) for the admin panel: "10 অক্টোবর 2026, 11:44 PM" style — day, month NAME, year, then a
     * 12-hour clock. Bengali digits and month names in the Bengali UI, Latin in the English UI. Null in, null out,
     * so `dt_label($x) ?? '—'` works. (Eloquent datetimes are already in the app timezone, Asia/Dhaka.)
     */
    function dt_label(?\DateTimeInterface $date, bool $withTime = true): ?string
    {
        if ($date === null) {
            return null;
        }

        $month = trans('ui.months')[(int) $date->format('n')] ?? $date->format('M');
        $out = bn($date->format('j')).' '.$month.' '.bn($date->format('Y'));

        return $withTime ? $out.', '.bn($date->format('g:i')).' '.$date->format('A') : $out;
    }
}

if (! function_exists('date_label')) {
    /** Date only — see dt_label(). */
    function date_label(?\DateTimeInterface $date): ?string
    {
        return dt_label($date, false);
    }
}

if (! function_exists('field_error_id')) {
    /**
     * The id of a form field's validation message (x-ui.field), referenced by the control's
     * aria-describedby so a screen reader reads the error with the field. Array names
     * ("resources[0][kind]") become a valid, stable id.
     */
    function field_error_id(string $name): string
    {
        return trim(preg_replace('/[^A-Za-z0-9_-]+/', '-', $name), '-').'-error';
    }
}

if (! function_exists('logo_asset')) {
    /** URL of a file of the site logo the super admin chose (App\Services\Settings\Appearance::LOGOS), e.g. logo_asset('icon-192.png'). */
    function logo_asset(string $file): string
    {
        return app(\App\Services\Settings\Appearance::class)->logoAsset($file);
    }
}

if (! function_exists('cdn_image')) {
    /**
     * A resized, modern-format copy of a picture on this site, made by Cloudflare's image transformations
     * (/cdn-cgi/image/...): the browser gets WebP or AVIF at the width it shows, not the full upload. Only this
     * site's own files are resized; any other URL, or the switch off (config media.cdn_resize, off outside
     * production), returns the URL unchanged. Cloudflare never enlarges (fit=scale-down).
     */
    function cdn_image(?string $url, int $width, int $quality = 80): ?string
    {
        if (! $url || ! config('media.cdn_resize')) {
            return $url;
        }
        $path = parse_url($url, PHP_URL_PATH);
        $host = parse_url($url, PHP_URL_HOST);
        $ownHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        if (! $path || str_starts_with($path, '/cdn-cgi/') || ($host && $host !== $ownHost && $host !== request()->getHost())) {
            return $url;
        }
        $query = parse_url($url, PHP_URL_QUERY);

        return "/cdn-cgi/image/width={$width},quality={$quality},fit=scale-down,format=auto{$path}".($query ? "?{$query}" : '');
    }
}

if (! function_exists('cdn_srcset')) {
    /**
     * A srcset of cdn_image() copies at the given widths ("…480w, …800w"), or null when nothing would be resized,
     * so the img keeps only its src.
     */
    function cdn_srcset(?string $url, array $widths, int $quality = 80): ?string
    {
        if (! $url || cdn_image($url, $widths[0], $quality) === $url) {
            return null;
        }

        return collect($widths)->map(fn (int $w) => cdn_image($url, $w, $quality)." {$w}w")->implode(', ');
    }
}
