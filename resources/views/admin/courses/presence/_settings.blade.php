{{-- A course's হাজিরা rules. $course --}}
@php
    $hours = (int) ($course->presence_hours ?: 168);
    $inDays = $hours % 24 === 0;
@endphp
<form method="POST" action="{{ route('admin.courses.presence.settings', $course) }}" class="space-y-5">
    @csrf @method('PUT')
    <label class="flex items-start gap-3 rounded-xl border border-line bg-surface-raised p-3.5">
        <input type="checkbox" name="presence_on" value="1" class="mt-0.5 w-5 h-5 shrink-0 accent-[var(--color-brand)]" @checked(old('_token') ? old('presence_on') : $course->presence_on)>
        <span class="text-sm font-semibold text-ink">{{ __('presence.on') }}</span>
    </label>
    <label class="flex items-start gap-3 rounded-xl border border-line bg-surface-raised p-3.5">
        <input type="checkbox" name="presence_public" value="1" class="mt-0.5 w-5 h-5 shrink-0 accent-[var(--color-brand)]" @checked(old('_token') ? old('presence_public') : $course->presence_public)>
        <span><span class="block text-sm font-semibold text-ink">{{ __('presence.public') }}</span>
            <span class="mt-0.5 block text-xs text-muted">{{ __('presence.public_hint') }}</span></span>
    </label>

    <div class="grid gap-4 sm:grid-cols-2">
        <x-ui.field :label="__('presence.need_percent')" name="presence_percent" :hint="__('presence.need_hint')">
            <div class="relative">
                <x-ui.input name="presence_percent" type="number" min="10" max="100" step="5" inputmode="numeric" required class="pr-9" :value="old('presence_percent', $course->presence_percent)" />
                <span class="pointer-events-none absolute right-3.5 top-1/2 -translate-y-1/2 text-sm text-muted">%</span>
            </div>
        </x-ui.field>
        <x-ui.field :label="__('presence.window')" name="presence_window" :hint="__('presence.window_hint')">
            {{-- A grid, not flex: the select component always carries w-full, which beat a fixed width and pushed it out of the card. --}}
            <div class="grid grid-cols-[minmax(0,1fr)_7rem] gap-2">
                <x-ui.input name="presence_window" type="number" min="1" inputmode="numeric" required
                            :value="old('presence_window', $inDays ? $hours / 24 : $hours)" />
                <x-ui.select name="presence_unit" aria-label="{{ __('presence.window') }}">
                    <option value="hours" @selected(old('presence_unit', $inDays ? 'days' : 'hours') === 'hours')>{{ __('presence.unit_hours') }}</option>
                    <option value="days" @selected(old('presence_unit', $inDays ? 'days' : 'hours') === 'days')>{{ __('presence.unit_days') }}</option>
                </x-ui.select>
            </div>
            @error('presence_hours')<p class="text-sm text-danger">{{ $message }}</p>@enderror
        </x-ui.field>
        <x-ui.field :label="__('presence.from')" name="presence_from" :hint="__('presence.from_hint')">
            <x-ui.input name="presence_from" type="date" :max="today()->toDateString()" :value="old('presence_from', $course->presence_from?->format('Y-m-d'))" />
        </x-ui.field>
    </div>

    @if (\App\Support\Features::on('live_classes'))
        <label class="flex items-start gap-3 rounded-xl border border-line bg-surface-raised p-3.5">
            <input type="checkbox" name="presence_live_call" value="1" class="mt-0.5 w-5 h-5 shrink-0 accent-[var(--color-brand)]" @checked(old('_token') ? old('presence_live_call') : $course->presence_live_call)>
            <span><span class="block text-sm font-semibold text-ink">{{ __('presence.live_call') }}</span>
                <span class="mt-0.5 block text-xs text-muted">{{ __('presence.live_call_hint') }}</span></span>
        </label>
    @endif

    <x-ui.button type="submit">{{ __('presence.save') }}</x-ui.button>
</form>
