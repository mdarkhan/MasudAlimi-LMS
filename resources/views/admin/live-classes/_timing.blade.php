{{-- When a live class starts, how long it is (empty = no fixed length) and whether it may run over. Inside liveForm(). $prefix, $class (or null) --}}
@php $over = session()->hasOldInput() ? old($prefix.'may_run_over', '1') === '1' : ($class->may_run_over ?? true); @endphp
<div class="space-y-3">
    <div class="grid gap-5 sm:grid-cols-[1fr_10rem]">
        <x-ui.field :label="__('live.starts_at')" :name="$prefix.'starts_at'" :required="true">
            <x-ui.input type="datetime-local" :name="$prefix.'starts_at'" :required="$prefix === ''" :value="old($prefix.'starts_at', $class?->starts_at->format('Y-m-d\TH:i'))" />
        </x-ui.field>
        <x-ui.field :label="__('live.duration')" :name="$prefix.'duration'">
            <x-ui.input type="number" :name="$prefix.'duration'" min="10" max="480" x-model="duration" :placeholder="__('live.no_limit_short')" :value="old($prefix.'duration', $class ? $class->durationMinutes() : 60)" />
        </x-ui.field>
    </div>
    <input type="hidden" name="{{ $prefix }}may_run_over" value="0">
    <label class="flex items-center gap-2 text-sm text-ink" x-show="duration"><input type="checkbox" name="{{ $prefix }}may_run_over" value="1" @checked($over) class="rounded border-line text-brand"> {{ __('live.may_run_over') }}</label>
    <p class="text-xs text-muted" x-show="duration">{{ __('live.duration_hint') }}</p>
    <p class="text-sm text-ink" x-show="! duration" x-cloak>{{ __('live.no_limit_hint') }}</p>
</div>
