{{-- "আপনার যাকাত দিবস" card (owner 2026-12-10), shared by the calculator page and the student panel's page.
     Anyone may pick a date and see its Hijri date and the days left to the next Zakat day (looked up from
     zakat.day.info; a guest's date stays only in their own browser). A signed-in user may keep it and choose
     bell/email reminders (ZakatDayService). Never stores an amount. --}}
@php
    $zdUser = auth()->user();
    $zd = $zdUser ? \App\Models\ZakatDay::query()->where('user_id', $zdUser->getKey())->first() : null;
    $zdBoot = [
        'saved' => $zd?->picked_date?->toDateString(),
        'infoUrl' => route('zakat.day.info'),
        'guest' => ! $zdUser,
        'en' => app()->getLocale() === 'en',
        't' => [
            'left' => __('zakat.day_left', ['n' => '__N__']),
            'since' => __('zakat.day_since', ['date' => '__D__', 'n' => '__N__']),
            'firstDue' => __('zakat.day_first_due', ['date' => '__D__', 'n' => '__N__']),
            'error' => __('zakat.day_error'),
        ],
    ];
    // The picker opens on the Hijri calendar (owner 2026-12-20); the value it keeps is still the Gregorian date.
    $zdHijriMonths = array_values(app()->getLocale() === 'en' ? \App\Services\Calendar\CalendarService::HIJRI_MONTHS_EN : \App\Services\Calendar\CalendarService::HIJRI_MONTHS_BN);
    $zdOffset = (int) app(\App\Services\Settings\SettingService::class)->get('hijri_offset_days', 0);
    $zdRemind = $zd ? array_map('intval', $zd->remind_days ?? []) : \App\Services\Zakat\ZakatDayService::DEFAULT_REMIND;
@endphp

<section id="zakat-day" x-data="zakatDay(@js($zdBoot))" class="scroll-mt-24 rounded-2xl border border-line bg-card p-4 sm:p-5">
    <div class="flex items-start gap-3">
        <span class="grid place-items-center w-11 h-11 shrink-0 rounded-xl bg-gradient-to-br from-emerald-500 to-emerald-700 text-white shadow-sm" aria-hidden="true">
            <x-ui.icon name="calendar" class="w-6 h-6" />
        </span>
        <div class="min-w-0">
            <h2 class="font-bold text-ink text-lg leading-tight">{{ __('zakat.day_title') }}</h2>
            <p class="text-sm text-muted mt-0.5">{{ __('zakat.day_intro') }}</p>
        </div>
    </div>

    {{-- The public layout has no flash toast, so the card shows its own message there (the student panel's toast shows it otherwise). --}}
    @if (($zdInlineFlash ?? true) && session('success') && in_array(session('success'), [__('zakat.day_saved'), __('zakat.day_removed')], true))
        <p class="mt-3 rounded-lg bg-brand-tint px-3 py-2 text-sm font-semibold text-brand-strong" role="status">{{ session('success') }}</p>
    @endif

    <div class="mt-4 grid gap-4 md:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)] items-start">
        <div>
            <label for="zakat-day-date" class="block text-sm font-semibold text-ink mb-1.5">{{ __('zakat.day_date') }}</label>
            <input id="zakat-day-date" type="date" x-ref="date" value="{{ $zd?->picked_date?->toDateString() }}"
                   max="{{ now()->toDateString() }}" min="1950-01-01" x-on:change="pick($event.target.value)"
                   data-calendar="hijri" data-hijri-offset="{{ $zdOffset }}" data-hijri-months="{{ json_encode($zdHijriMonths, JSON_UNESCAPED_UNICODE) }}"
                   class="w-full rounded-lg border border-line bg-surface px-3 py-2 text-ink">
            <p x-show="date" x-cloak class="text-xs text-muted mt-1.5">{{ __('zakat.day_greg_of') }} <span class="font-semibold text-ink" x-text="gregText()"></span></p>
            <p class="text-xs text-muted mt-1.5 leading-relaxed">{{ __('zakat.day_date_hint') }}</p>
        </div>

        <div class="rounded-xl bg-surface border border-line p-4 min-h-[7rem]" aria-live="polite">
            <p x-show="!info && !loading && !error" class="text-sm text-muted">{{ __('zakat.day_empty') }}</p>
            <p x-show="loading" x-cloak class="text-sm text-muted">{{ __('ui.loading') }}</p>
            <p x-show="error" x-cloak class="text-sm text-rose-700 dark:text-rose-300" x-text="error"></p>
            <template x-if="info && !loading">
                <div>
                    <p class="text-xs text-muted">{{ __('zakat.day_your_day') }}</p>
                    <p class="text-lg font-black text-ink leading-tight" x-text="info.day_label"></p>
                    {{-- The first Hijri year since the picked date is still running (owner 2026-12-21): no Zakat is due yet,
                         but it may be paid in advance and set against the Zakat when the year is complete. --}}
                    <template x-if="info.first_year">
                        <div class="mt-2">
                            <p class="text-lg font-black text-amber-800 dark:text-amber-300 leading-snug">{{ __('zakat.day_first_title') }}</p>
                            <p class="text-sm text-ink mt-1" x-text="firstDueText(info.next_hijri, info.days_until)"></p>
                            <p class="text-sm text-ink mt-3 leading-relaxed">{{ __('zakat.day_first_body') }}</p>
                            <p class="text-sm text-ink mt-2 rounded-lg bg-brand-tint/60 px-2.5 py-2 leading-relaxed">{{ __('zakat.day_first_advance') }}</p>
                        </div>
                    </template>
                    <template x-if="!info.first_year">
                        <div>
                            <p class="mt-2 text-2xl font-black text-brand-strong leading-tight" x-text="info.is_today ? @js(__('zakat.day_today')) : leftText(info.days_until)"></p>
                            <p class="text-sm text-ink mt-1">{{ __('zakat.day_next') }} <span class="font-semibold" x-text="info.next_hijri"></span></p>
                            <p class="text-xs text-muted mt-1" x-show="info.previous_hijri && !info.is_today" x-text="sinceText(info.previous_hijri, info.days_since)"></p>
                            <p class="text-xs text-ink mt-3 rounded-lg bg-brand-tint/60 px-2.5 py-2 leading-relaxed">{{ __('zakat.day_wealth_note') }}</p>
                        </div>
                    </template>
                </div>
            </template>
        </div>
    </div>

    {{-- Reminders --}}
    <div class="mt-4 border-t border-line pt-4">
        @if ($zdUser)
            <form method="POST" action="{{ route('zakat.day.save') }}" class="space-y-3">
                @csrf
                <input type="hidden" name="date" :value="date">
                <p class="text-sm font-semibold text-ink">{{ __('zakat.day_remind_title') }}</p>
                <div class="flex flex-wrap gap-2">
                    @foreach (\App\Services\Zakat\ZakatDayService::REMIND_OPTIONS as $d)
                        <label class="inline-flex items-center gap-2 rounded-full border border-line bg-surface px-3 py-1.5 text-sm cursor-pointer has-[:checked]:border-brand has-[:checked]:bg-brand-tint">
                            <input type="checkbox" name="remind_days[]" value="{{ $d }}" class="accent-[var(--color-brand)]" @checked(in_array($d, $zdRemind, true))>
                            {{ $d === 0 ? __('zakat.day_on_day') : __('zakat.day_before', ['n' => bn($d)]) }}
                        </label>
                    @endforeach
                </div>
                <label class="flex items-start gap-2 text-sm text-ink">
                    <input type="checkbox" name="email" value="1" class="mt-1 accent-[var(--color-brand)]" @checked($zd ? $zd->email : true) @disabled(blank($zdUser->email))>
                    <span>
                        {{ __('zakat.day_email') }}
                        @if (blank($zdUser->email))
                            <span class="block text-xs text-muted">{{ __('zakat.day_no_email') }}</span>
                        @else
                            <span class="block text-xs text-muted">{{ $zdUser->email }}</span>
                        @endif
                    </span>
                </label>
                <p class="text-xs text-muted">{{ __('zakat.day_bell_note') }}</p>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="submit" :disabled="!date" class="press inline-flex items-center gap-1.5 rounded-full bg-brand text-brand-ink px-4 py-2 text-sm font-bold shadow-sm hover:bg-brand-strong disabled:opacity-50">
                        <x-ui.icon name="bell" class="w-4 h-4" /> {{ $zd ? __('zakat.day_update') : __('zakat.day_save') }}
                    </button>
                    @if ($zd)
                        <button type="submit" form="zakat-day-remove" class="press rounded-full border border-rose-500/50 bg-card px-4 py-2 text-sm font-semibold text-danger hover:bg-rose-600 hover:border-rose-600 hover:text-white">{{ __('zakat.day_remove') }}</button>
                    @endif
                </div>
            </form>
            @if ($zd)
                <form id="zakat-day-remove" method="POST" action="{{ route('zakat.day.destroy') }}" class="hidden">@csrf @method('DELETE')</form>
            @endif
        @else
            <p class="text-sm text-ink">
                <x-ui.icon name="bell" class="w-4 h-4 inline -mt-0.5 text-brand" />
                {{ __('zakat.day_guest') }}
                <a href="{{ route('login') }}" class="tap text-brand font-semibold underline underline-offset-2">{{ __('zakat.day_login') }}</a>
            </p>
            <p class="text-xs text-muted mt-1">{{ __('zakat.day_guest_private') }}</p>
        @endif
    </div>
</section>

@once
    <script>
        window.zakatDay = function (boot) {
            return {
                date: boot.saved || '',
                info: null,
                loading: false,
                error: '',
                _b: boot,
                init() {
                    // The printed statement (zakatCalc) shows the Zakat day too — tell it whenever it changes.
                    this.$watch('info', (i) => window.dispatchEvent(new CustomEvent('zakat-day', { detail: i ? { day: i.day_label, next: i.next_hijri } : null })));
                    // A guest's date lives only in this browser; a signed-in user's comes from their account.
                    if (!this.date && boot.guest) {
                        try { this.date = localStorage.getItem('zakat:day') || ''; } catch (e) {}
                        if (this.date) { this.$refs.date.value = this.date; this.$nextTick(() => this.$refs.date.dispatchEvent(new Event('dp:sync'))); }
                    }
                    if (this.date) this.lookup();
                },
                pick(v) {
                    this.date = v || '';
                    if (boot.guest) { try { v ? localStorage.setItem('zakat:day', v) : localStorage.removeItem('zakat:day'); } catch (e) {} }
                    this.date ? this.lookup() : (this.info = null);
                },
                async lookup() {
                    this.loading = true; this.error = '';
                    try {
                        const r = await fetch(boot.infoUrl + '?date=' + encodeURIComponent(this.date), { headers: { Accept: 'application/json' } });
                        if (!r.ok) throw new Error();
                        this.info = await r.json();
                    } catch (e) {
                        this.info = null; this.error = boot.t.error;
                    }
                    this.loading = false;
                },
                gregText() {
                    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(this.date || '');
                    return m ? new Intl.DateTimeFormat(boot.en ? 'en-GB' : 'bn-BD', { day: 'numeric', month: 'long', year: 'numeric' }).format(new Date(+m[1], +m[2] - 1, +m[3])) : '';
                },
                num(n) { return boot.en ? String(n) : String(n).replace(/[0-9]/g, c => '০১২৩৪৫৬৭৮৯'[c]); },
                leftText(n) { return boot.t.left.replace('__N__', this.num(n)); },
                firstDueText(d, n) { return boot.t.firstDue.replace('__D__', d).replace('__N__', this.num(n)); },
                sinceText(d, n) { return boot.t.since.replace('__D__', d).replace('__N__', this.num(n)); },
            };
        };
    </script>
@endonce
