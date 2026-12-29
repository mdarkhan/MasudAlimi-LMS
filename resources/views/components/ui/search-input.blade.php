@props(['name' => 'q', 'value' => '', 'label', 'form' => null])
{{-- The search field of a list (GET form). The button and the keyboard's own "search" key both send it: without them a phone
     keyboard only offers "next" when a filter follows the field. Class goes on the box, everything else on the input. --}}
<div {{ $attributes->only('class')->merge(['class' => 'relative']) }}>
    <input type="search" name="{{ $name }}" value="{{ $value }}" enterkeyhint="search" autocomplete="off" @if ($form) form="{{ $form }}" @endif
           placeholder="{{ $label }}" aria-label="{{ $label }}" {{ $attributes->except('class') }}
           class="w-full rounded-xl bg-surface-raised border border-line pl-4 pr-13 py-2.5 text-base sm:text-sm text-ink placeholder-muted outline-none focus:border-brand">
    <button type="submit" @if ($form) form="{{ $form }}" @endif aria-label="{{ __('ui.search') }}" title="{{ __('ui.search') }}"
            class="absolute inset-y-1 right-1 grid w-10 place-items-center rounded-lg bg-brand text-brand-ink hover:bg-brand-strong transition-colors">
        <x-ui.icon name="search" class="w-4 h-4" />
    </button>
</div>
