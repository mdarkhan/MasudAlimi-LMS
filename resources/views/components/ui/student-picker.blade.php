{{--
    Searchable multi-select of students: a filter box, "select all shown", a live count and a
    scrollable checkbox list. Posts {name}[] = user ids. Rolls match in Bengali or Latin digits.
--}}
@props(['name' => 'user_ids', 'students', 'selected' => [], 'height' => 'max-h-72'])

@php
    $selected = array_map('intval', (array) $selected);
    $toLatin = fn ($s) => strtr((string) $s, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
    $rows = $students->map(fn ($s) => ['id' => (int) $s->id, 'name' => $s->display_name, 'roll' => (string) $s->roll, 'key' => mb_strtolower($s->name.' '.$s->name_en.' '.$toLatin($s->roll))])->values();
@endphp

<div {{ $attributes->merge(['class' => 'rounded-xl border border-line bg-surface-raised']) }}
     x-data="{
        q: '',
        picked: @js($selected),
        rows: @js($rows),
        digits(n) { return document.documentElement.lang === 'en' ? String(n) : String(n).replace(/\d/g, d => '০১২৩৪৫৬৭৮৯'[d]); },
        norm(s) { return String(s).toLowerCase().replace(/[০-৯]/g, d => '০১২৩৪৫৬৭৮৯'.indexOf(d)); },
        shown() { const n = this.norm(this.q.trim()); return n ? this.rows.filter(r => r.key.includes(n)) : this.rows; },
        allShown() { const s = this.shown(); return s.length > 0 && s.every(r => this.picked.includes(r.id)); },
        toggleShown() {
            const ids = this.shown().map(r => r.id);
            this.picked = this.allShown() ? this.picked.filter(id => !ids.includes(id)) : [...new Set([...this.picked, ...ids])];
        },
     }">
    <div class="flex flex-wrap items-center gap-2 p-3 border-b border-line">
        <div class="relative flex-1 min-w-48">
            <x-ui.icon name="search" class="w-4 h-4 text-muted absolute start-3 top-1/2 -translate-y-1/2" />
            <input type="search" x-model="q" enterkeyhint="done" @keydown.enter.prevent="$el.blur()" placeholder="{{ __('ui.picker_search') }}" aria-label="{{ __('ui.picker_search') }}"
                   class="w-full rounded-lg bg-card border border-line focus:border-brand outline-none ps-9 pe-3 py-2 text-sm text-ink">
        </div>
        <button type="button" @click="toggleShown()" class="tap text-sm font-semibold text-brand hover:underline px-1"
                x-text="allShown() ? @js(__('ui.picker_clear_shown')) : @js(__('ui.picker_select_shown'))"></button>
        <span class="text-xs text-muted tabular-nums ms-auto" x-text="@js(__('ui.picker_selected')) + ': ' + digits(picked.length)"></span>
    </div>

    <div class="{{ $height }} overflow-y-auto p-1.5">
        <template x-for="r in shown()" :key="r.id">
            <label class="flex items-center gap-3 rounded-lg px-2.5 py-2 cursor-pointer hover:bg-ink/5 has-[:checked]:bg-brand-tint/50">
                <input type="checkbox" name="{{ $name }}[]" :value="r.id" x-model.number="picked" class="w-4 h-4 accent-[var(--color-brand)]">
                <span class="flex-1 min-w-0 truncate text-sm text-ink" x-text="r.name"></span>
                <span class="text-xs text-muted tabular-nums" x-text="digits(r.roll)"></span>
            </label>
        </template>
        <p x-show="shown().length === 0" class="text-sm text-muted text-center py-6">{{ __('ui.picker_none') }}</p>
    </div>
</div>
