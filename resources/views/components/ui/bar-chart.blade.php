@props([
    'axis',              // App\Support\ChartAxis: the scale at the left; use $axis->height($value) for each bar
    'label',             // the chart's name for screen readers
    'labels' => [],      // one text per bar, written under it
    'every' => 12,       // at most this many of them are written (half as many on a phone)
    'role' => 'img',
    'minWidth' => null,  // e.g. "45rem": the bars scroll sideways when there is less room, the scale stays; opens at [data-today]
])
{{-- The one upright bar chart (owner 2026-12-25): slim bars, a scale with its unit at the left, a line per step.
     The slot is one .bc-slot per bar (or group of bars), each holding .bc-bar elements. --}}
@php $step = max(1, (int) ceil(count($labels) / $every)); $steps = count($axis->ticks) - 1; @endphp
<div {{ $attributes->merge(['class' => 'bar-chart']) }}>
    <p class="bc-unit">{{ $axis->unit }}</p>
    <div class="bc-body">
        <div class="bc-scale" aria-hidden="true">
            @foreach (array_reverse($axis->ticks) as $t)<span>{{ $t['label'] }}</span>@endforeach
        </div>
        <div @class(['bc-main', 'overflow-x-auto pb-2.5' => $minWidth]) @if ($minWidth) x-data x-init="const t = $el.querySelector('[data-today]'); if (t) $el.scrollLeft = t.offsetLeft - $el.clientWidth / 2" @endif>
            <div class="relative" @if ($minWidth) style="min-width: {{ $minWidth }}" @endif>
                <div class="bc-plot" role="{{ $role }}" aria-label="{{ $label }}" style="--steps: {{ $steps }}">{{ $slot }}</div>
                <div class="bc-labels" aria-hidden="true">
                    @foreach ($labels as $i => $text)
                        <span @class(['max-sm:invisible' => count($labels) > $every / 2 && $i % ($step * 2) !== 0])>{{ $i % $step === 0 ? $text : '' }}</span>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>
