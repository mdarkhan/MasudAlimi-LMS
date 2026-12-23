@props([
    'label' => null,
    'name' => null,
    'for' => null,   // the control's id when it is not its name (the same form repeated on one page)
    'hint' => null,
    'required' => false,
])

<div {{ $attributes->merge(['class' => 'space-y-1.5']) }}>
    @if ($label)
        <label @if ($for ?? $name) for="{{ $for ?? $name }}" @endif class="block text-sm font-semibold text-ink">
            {{ $label }}
            @if ($required)<span class="text-danger">*</span>@endif
        </label>
    @endif

    {{ $slot }}

    @if ($hint)
        <p class="text-xs text-muted">{{ $hint }}</p>
    @endif

    @if ($name)
        @error($name)
            <p id="{{ field_error_id($name) }}" class="text-xs font-medium text-danger">{{ $message }}</p>
        @enderror
    @endif
</div>
