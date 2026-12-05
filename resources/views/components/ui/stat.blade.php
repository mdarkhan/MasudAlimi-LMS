@props(['label', 'value', 'sub' => null, 'tone' => 'brand'])
@php
    // A plain whole number (Bengali or Latin digits) counts up on the first visit to the page (app.js).
    $plain = strtr(trim(strip_tags((string) $value)), ['০'=>'0','১'=>'1','২'=>'2','৩'=>'3','৪'=>'4','৫'=>'5','৬'=>'6','৭'=>'7','৮'=>'8','৯'=>'9']);
    $count = ctype_digit($plain) && strlen($plain) < 9 ? (int) $plain : null;
    $tones = ['brand' => 'text-brand', 'ink' => 'text-ink', 'amber' => 'text-amber-700 dark:text-amber-400', 'rose' => 'text-rose-600 dark:text-rose-400'];
@endphp
<div class="bg-card border border-line rounded-(--radius-card) shadow-(--shadow-soft) p-5 text-center">
    <p class="text-base font-semibold tracking-wide text-muted">{{ $label }}</p>
    <p class="mt-2 text-2xl sm:text-3xl font-black {{ $tones[$tone] ?? $tones['brand'] }} tabular-nums" @if ($count) data-stat-count="{{ $count }}" @endif>{{ $value }}</p>
    @if ($sub)<p class="text-xs text-muted mt-1">{{ $sub }}</p>@endif
</div>
