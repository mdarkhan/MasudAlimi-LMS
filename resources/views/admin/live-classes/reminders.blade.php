{{-- How many reminder emails a live class sends, and how long before it. --}}
@php
    use App\Services\Live\LiveReminderSchedule;
    $hasOld = session()->hasOldInput();
    $config = ['rows' => $hasOld ? array_values((array) old('before', [])) : $rows, 'start' => $hasOld ? (bool) old('at_start') : $atStart];
    $mayEditMails = auth()->user()->hasPermission('mail_templates.manage');
@endphp
<x-layout.admin :title="__('live.mail_heading')" :heading="__('live.mail_heading')">
    <form method="POST" action="{{ route('admin.live-classes.reminders.update') }}" class="max-w-2xl">
        @csrf @method('PUT')
        <div x-data="{ ...@js($config), max: {{ LiveReminderSchedule::MAX }}, bn: @js(app()->getLocale() !== 'en'),
                       num(n) { return this.bn ? String(n).replace(/[0-9]/g, d => '০১২৩৪৫৬৭৮৯'[d]) : String(n) } }">
            <x-ui.card class="space-y-5">
                <fieldset class="space-y-3">
                    <legend class="mb-1.5 text-sm font-semibold text-ink">{{ __('live.mail_when') }}</legend>
                    <template x-for="(row, i) in rows" :key="i">
                        <div class="flex items-center gap-1.5 sm:gap-2">
                            <input type="number" x-model="row.value" x-bind:name="'before[' + i + '][value]'" min="1" required inputmode="numeric" aria-label="{{ __('live.mail_number') }}"
                                   class="w-16 sm:w-20 min-w-0 rounded-xl border border-line bg-surface-raised px-3 py-2.5 text-base text-ink outline-none transition-colors focus:border-brand focus:ring-4 focus:ring-brand/15 sm:text-sm">
                            <select x-model="row.unit" x-bind:name="'before[' + i + '][unit]'" aria-label="{{ __('live.mail_unit') }}"
                                    class="w-28 sm:w-32 min-w-0 shrink rounded-xl border border-line bg-surface-raised px-4 py-2.5 text-base text-ink outline-none transition-colors focus:border-brand focus:ring-4 focus:ring-brand/15 sm:text-sm">
                                @foreach (array_keys(LiveReminderSchedule::UNITS) as $unit)
                                    <option value="{{ $unit }}" x-bind:selected="row.unit === '{{ $unit }}'">{{ __('live.unit_'.$unit) }}</option>
                                @endforeach
                            </select>
                            <span class="shrink-0 text-sm text-ink">{{ __('live.mail_ago') }}</span>
                            <button type="button" @click="rows.splice(i, 1)" class="tap ms-auto rounded-lg p-2 text-muted hover:text-danger" aria-label="{{ __('live.mail_remove') }}" title="{{ __('live.mail_remove') }}"><x-ui.icon name="trash" class="w-4 h-4" /></button>
                        </div>
                    </template>
                    @foreach (array_unique($errors->all()) as $message)<p class="text-xs font-medium text-danger">{{ $message }}</p>@endforeach
                    <x-ui.button type="button" size="sm" variant="secondary" x-show="rows.length < max" @click="rows.push({ value: 1, unit: 'day' })"><x-ui.icon name="plus" class="w-4 h-4" /> {{ __('live.mail_add') }}</x-ui.button>
                </fieldset>
                <label class="flex items-center gap-2 text-sm text-ink"><input type="checkbox" name="at_start" value="1" x-model="start" class="rounded border-line text-brand"> {{ __('live.mail_start') }}</label>
                <p class="rounded-xl border border-line bg-surface-raised px-4 py-3 text-sm text-ink">
                    <span x-show="rows.length + (start ? 1 : 0) > 0" x-text="@js(__('live.mail_total')).replace(':n', num(rows.length + (start ? 1 : 0)))"></span>
                    <span x-show="rows.length + (start ? 1 : 0) === 0" x-cloak>{{ __('live.mail_none') }}</span>
                </p>
                <p class="text-xs text-muted">{{ __('live.mail_hint') }}</p>
            </x-ui.card>
        </div>
        <div class="mt-6 flex flex-wrap items-center justify-end gap-3">
            @if ($mayEditMails)<x-ui.button :href="route('admin.mail-templates.index').'#group-live'" variant="ghost"><x-ui.icon name="mail" class="w-4 h-4" /> {{ __('live.mail_templates') }}</x-ui.button>@endif
            <x-ui.button type="submit">{{ __('live.save') }}</x-ui.button>
        </div>
    </form>
</x-layout.admin>
