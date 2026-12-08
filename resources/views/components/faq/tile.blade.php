@props(['icon' => 'document', 'color' => 'emerald', 'size' => 'md'])
{{-- A FAQ section's coloured icon tile (iOS-Settings style, like the sidebar). Colours are FaqSection::COLORS. --}}
@php
    $tones = [
        'emerald' => 'from-emerald-400 to-teal-600', 'sky' => 'from-sky-400 to-blue-600', 'violet' => 'from-violet-400 to-purple-600',
        'amber' => 'from-amber-400 to-orange-500', 'rose' => 'from-rose-400 to-pink-600', 'teal' => 'from-teal-400 to-cyan-600',
        'indigo' => 'from-indigo-400 to-blue-700', 'slate' => 'from-slate-400 to-slate-600',
    ];
    $box = ['sm' => 'size-7 rounded-lg', 'md' => 'size-9 rounded-xl', 'lg' => 'size-11 rounded-2xl'][$size] ?? 'size-9 rounded-xl';
    $ic = ['sm' => 'w-3.5 h-3.5', 'md' => 'w-[18px] h-[18px]', 'lg' => 'w-5 h-5'][$size] ?? 'w-[18px] h-[18px]';
@endphp
<span {{ $attributes->merge(['class' => "shrink-0 inline-grid place-items-center bg-gradient-to-br text-white shadow-sm {$box} ".($tones[$color] ?? $tones['emerald'])]) }} aria-hidden="true"><x-ui.icon :name="$icon" :class="$ic" /></span>
