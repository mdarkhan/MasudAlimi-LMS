@props(['icon', 'title', 'step' => null, 'hint' => null])
{{-- One block of the sign-up form (owner 2026-12-21): a soft panel with a numbered icon tile, the section title in a
     clear larger type and a short hint; the field labels inside stay smaller (.signup-section in app.css). --}}
<fieldset {{ $attributes->merge(['class' => 'signup-section rounded-2xl border border-line bg-surface-raised/50 p-4 sm:p-5']) }}>
    <legend class="sr-only">{{ $title }}</legend>
    <div class="flex items-start gap-3 mb-4" aria-hidden="true">
        <span class="relative grid place-items-center w-10 h-10 shrink-0 rounded-xl bg-brand-tint text-brand-strong">
            <x-ui.icon :name="$icon" class="w-5 h-5" />
            @if ($step)
                <span class="absolute -top-1.5 -right-1.5 grid place-items-center w-5 h-5 rounded-full bg-brand text-brand-ink text-[10px] font-bold ring-2 ring-card">{{ bn($step) }}</span>
            @endif
        </span>
        <div class="min-w-0 pt-0.5">
            <p class="text-base sm:text-lg font-bold text-ink leading-snug">{{ $title }}</p>
            @if ($hint)<p class="text-xs sm:text-sm text-muted leading-relaxed">{{ $hint }}</p>@endif
        </div>
    </div>
    {{ $slot }}
</fieldset>
