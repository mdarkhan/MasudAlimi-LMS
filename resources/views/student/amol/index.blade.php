<x-layout.student :title="__('amol.heading')" :heading="__('amol.heading')">
    <x-ui.card class="mb-5">
        <p class="text-ink leading-relaxed italic">{{ __('amol.verse') }}</p>
        <p class="text-xs text-muted mt-1">— {{ __('amol.verse_ref') }}</p>
    </x-ui.card>

    <x-ui.card class="mb-5">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <h2 class="font-bold text-ink flex items-center gap-2"><x-ui.icon name="clock" class="w-4 h-4 text-brand" /> {{ __('amol.prayer_times_heading') }}</h2>
            <span class="text-sm text-muted">{{ __('amol.next_prayer') }}:
                <strong class="text-brand">{{ __('amol.group_'.$prayer['next']) }} · {{ bn($prayer['next_at']->format('g:i')) }} {{ $prayer['next_at']->format('A') }}</strong></span>
        </div>
        <div class="grid grid-cols-3 sm:grid-cols-6 gap-2 text-center">
            @foreach (\App\Services\Calendar\PrayerTimeService::PRAYERS as $key)
                <div @class(['rounded-lg border px-2 py-2', 'border-brand bg-brand-tint/40' => $prayer['current'] === $key, 'border-line bg-surface' => $prayer['current'] !== $key])>
                    <p class="text-xs text-muted">{{ $key === 'sunrise' ? __('amol.sunrise') : __('amol.group_'.$key) }}</p>
                    <p class="font-bold text-ink tabular-nums">{{ bn($prayer['times'][$key]->format('g:i')) }}</p>
                </div>
            @endforeach
        </div>
        <p class="text-xs text-muted mt-2">{{ __('amol.prayer_times_note') }}</p>
    </x-ui.card>

    <x-amol.date-nav :date="$date" :today="$today" route="student.amol.index" />

    @if (! $isToday)
        <x-ui.alert class="mb-5">{{ __('amol.view_only') }}</x-ui.alert>
    @endif

    @php $parts = \App\Models\Amol::partition($checklist); @endphp

    <x-ui.card>
        <div class="flex flex-wrap items-center gap-x-3 gap-y-2 mb-4">
            <h2 class="mr-auto sm:mr-0 font-bold text-ink whitespace-nowrap">{{ date_label($date) }}</h2>
            <span id="amol-progress" class="order-last basis-full sm:order-none sm:basis-0 sm:grow min-w-0 sm:text-center text-sm font-semibold text-muted tabular-nums">
                {{ __('amol.progress', ['done' => bn($checklist->where('is_done', true)->count()), 'total' => bn($checklist->count())]) }}
            </span>
            <x-amol.expand-all />
        </div>

        {{-- The five daily prayers, each a dropdown of its sunnah/prayer/takbir-e-oola. --}}
        <div class="space-y-2 mb-2">
            @foreach ($parts['grouped'] as $group => $items)
                @continue($items->isEmpty())
                <x-amol.group-row :group="$group" :items="$items" :editable="$isToday" :time="$prayer['times'][$group] ?? null" />
            @endforeach
        </div>

        {{-- The deeds that belong to no particular prayer sit in a dropdown of their own, like the prayers. --}}
        @if ($parts['ungrouped']->isNotEmpty())
            <x-amol.group-row group="daily" :items="$parts['ungrouped']" :editable="$isToday" />
        @endif

        <p id="amol-toggle-error" class="hidden mt-3 text-sm font-medium text-danger" role="alert">
            {{ __('amol.toggle_failed') }}
        </p>
    </x-ui.card>

    <x-ui.card class="mt-5">
        <h2 class="font-bold text-ink mb-2 flex items-center gap-2">
            <x-ui.icon name="message" class="w-4 h-4 text-brand" /> {{ __('amol.note_heading') }}
        </h2>
        @if ($note && $note->note !== '')
            <p class="text-sm text-ink leading-relaxed whitespace-pre-wrap [&_strong]:font-extrabold">{!! chat_format($note->note) !!}</p>
            <p class="text-xs text-muted mt-2">
                {{ __('amol.note_by', ['name' => $note->commentedBy?->name ?? '—', 'at' => dt_label($note->commented_at) ?? '']) }}
            </p>
        @else
            <p class="text-sm text-muted italic">{{ __('amol.no_note') }}</p>
        @endif
    </x-ui.card>

    @if (\App\Support\Features::on('prayer_reminders') && \App\Support\Features::on('push'))
        {{-- Prayer-time reminders: a push at the start of each prayer. The switch shows what really happens: it is on
             only while some device of this student can receive it; turning it on asks for notifications here first. --}}
        <x-ui.card class="mt-5">
            <div x-data="prayerReminders({ on: @js((bool) auth()->user()->prayer_reminders), elsewhere: @js(app(\App\Services\Push\PushService::class)->hasSubscription(auth()->user())), url: @js(route('push.prayer')) })">
                <div class="flex items-center gap-3">
                    <span class="w-9 h-9 rounded-xl bg-brand-tint text-brand grid place-items-center shrink-0"><x-ui.icon name="bell" class="w-4 h-4" /></span>
                    <div class="flex-1 min-w-0">
                        <p class="font-semibold text-ink text-sm">{{ __('amol.reminders') }}</p>
                        <p class="text-xs text-muted">{{ __('amol.reminders_hint') }}</p>
                    </div>
                    <button type="button" role="switch" :aria-checked="active.toString()" @click="toggle()" :disabled="busy || unavailable"
                            class="relative inline-flex h-7 w-12 shrink-0 rounded-full transition-colors disabled:opacity-50" :class="active ? 'bg-brand' : 'bg-line'">
                        <span class="sr-only">{{ __('amol.reminders') }}</span>
                        <span class="absolute top-0.5 left-0.5 h-6 w-6 rounded-full bg-white shadow transition-transform" :class="active && 'translate-x-5'"></span>
                    </button>
                </div>
            </div>
            <x-pwa.prompts class="mt-3 space-y-3" />
        </x-ui.card>
    @endif

    <div class="mt-5"><x-amol.summary-strip :stats="$stats" /></div>

    <div id="amol-stats" class="mt-5 scroll-mt-20">
        <x-amol.stats :stats="$stats" :analysis="true" />
    </div>

    @once
        <script>
            // Each row's own click handler: PUT to its toggle URL, optimistic flip with
            // revert-on-failure. Disabled rows (a past day) never reach this — see
            // components/amol/item-row.blade.php.
            document.addEventListener('DOMContentLoaded', function () {
                var csrf = document.querySelector('meta[name="csrf-token"]')?.content;
                var errorEl = document.getElementById('amol-toggle-error');
                var progressEl = document.getElementById('amol-progress');
                var progressTemplate = @js(__('amol.progress', ['done' => '__DONE__', 'total' => '__TOTAL__']));
                var groupProgressTemplate = @js(__('amol.group_progress', ['done' => '__DONE__', 'total' => '__TOTAL__']));
                var isBengali = @js(app()->getLocale() !== 'en');
                var bnDigits = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];

                function localeNumber(n) {
                    var s = String(n);
                    return isBengali ? s.replace(/[0-9]/g, function (d) { return bnDigits[+d]; }) : s;
                }

                function setRow(row, isDone) {
                    row.dataset.done = isDone ? '1' : '0';
                    row.classList.toggle('border-brand/40', isDone);
                    row.classList.toggle('bg-brand-tint/40', isDone);
                    row.classList.toggle('border-line', !isDone);
                    row.classList.toggle('bg-surface', !isDone);
                    var check = row.querySelector('.amol-check');
                    check.classList.toggle('bg-brand', isDone);
                    check.classList.toggle('border-brand', isDone);
                    check.classList.toggle('text-brand-ink', isDone);
                    check.classList.toggle('border-line', !isDone);
                    check.classList.toggle('text-transparent', !isDone);
                    if (isDone) { check.classList.remove('check-pop'); void check.offsetWidth; check.classList.add('check-pop'); }
                }

                function refreshProgress() {
                    if (progressEl) {
                        var rows = document.querySelectorAll('.amol-row[data-done]');
                        var done = 0;
                        rows.forEach(function (r) { if (r.dataset.done === '1') done++; });
                        progressEl.textContent = progressTemplate
                            .replace('__DONE__', localeNumber(done))
                            .replace('__TOTAL__', localeNumber(rows.length));
                    }

                    document.querySelectorAll('.amol-group').forEach(function (group) {
                        var summary = group.querySelector('.amol-group-progress');
                        if (!summary) return;
                        var groupRows = group.querySelectorAll('.amol-row[data-done]');
                        var groupDone = 0;
                        groupRows.forEach(function (r) { if (r.dataset.done === '1') groupDone++; });
                        summary.textContent = groupProgressTemplate
                            .replace('__DONE__', localeNumber(groupDone))
                            .replace('__TOTAL__', localeNumber(groupRows.length));
                    });
                }

                document.querySelectorAll('.amol-row[data-url]').forEach(function (row) {
                    row.addEventListener('click', function () {
                        if (row.disabled || row.dataset.busy) return;
                        row.dataset.busy = '1';
                        errorEl.classList.add('hidden');

                        var wasDone = row.dataset.done === '1';
                        setRow(row, !wasDone);
                        refreshProgress();

                        fetch(row.dataset.url, {
                            method: 'PUT',
                            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                        })
                            .then(function (res) {
                                if (!res.ok) throw new Error('toggle failed');
                                return res.json();
                            })
                            .then(function (data) {
                                setRow(row, !!data.is_done);
                                refreshProgress();
                            })
                            .catch(function () {
                                setRow(row, wasDone);
                                refreshProgress();
                                errorEl.classList.remove('hidden');
                            })
                            .finally(function () {
                                delete row.dataset.busy;
                            });
                    });
                });
            });
        </script>
    @endonce
</x-layout.student>
