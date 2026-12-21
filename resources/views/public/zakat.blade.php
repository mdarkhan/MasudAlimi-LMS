@php
    use App\Services\Zakat\ZakatCalculatorService as Z;

    $en = app()->getLocale() === 'en';
    $old = $old ?? [];
    $result = $result ?? null;
    $val = fn ($k) => old($k, $old[$k] ?? '');
    // Money with Bangladeshi grouping (১২,৩৪,৫৬৭.০০) — the server fallback matches the live preview.
    $money = function ($n, int $dp = 2) use ($currency) {
        $n = (float) $n;
        $parts = explode('.', number_format($n, $dp, '.', ''));
        $int = $parts[0];
        $last3 = substr($int, -3);
        $rest = substr($int, 0, -3);
        $grouped = $rest !== '' ? preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).','.$last3 : $last3;

        return $currency.' '.bn($grouped.($dp ? '.'.$parts[1] : ''));
    };
    $vori = (float) $constants['vori_to_gram'];
    $factor = (float) $saleFactor;
    $percent = bn(rtrim(rtrim(number_format($factor * 100, 2, '.', ''), '0'), '.'));

    // Price per gram for the Nisab karat of each metal (BAJUS table, else the hand-typed price).
    $marketPerGram = [
        'gold' => $metalTable ? (float) $metalTable['gold'][$nisabKarat['gold']] : (float) $goldRate,
        'silver' => $metalTable ? (float) $metalTable['silver'][$nisabKarat['silver']] : (float) $silverRate,
    ];
    $assetKeys = array_merge(...array_values($assetGroups));
    $values = [];
    foreach ([...$assetKeys, ...$liabilityKeys, 'advance_paid'] as $k) {
        $values[$k] = (float) $val($k) ?: 0;
    }

    $boot = [
        'currency' => $currency,
        'rate' => (float) $constants['rate'],
        'options' => $nisabOptions,
        'goldNisab' => $goldNisab,       // server-computed (selling price) strings, or null
        'silverNisab' => $silverNisab,
        'goldRate' => $goldRate,         // market price per gram (Nisab karat)
        'silverRate' => $silverRate,
        'factor' => $factor,
        'table' => $metalTable,          // per-karat per-gram market prices (BAJUS) or null
        'nisabKarat' => $nisabKarat,
        'vori' => $vori,
        'bnDigits' => ! $en,
        'goldGrams' => (float) $constants['gold_nisab_grams'],
        'silverGrams' => (float) $constants['silver_nisab_grams'],
        'customGold' => (string) old('custom_gold_rate', $old['custom_gold_rate'] ?? ''),
        'customSilver' => (string) old('custom_silver_rate', $old['custom_silver_rate'] ?? ''),
        'assetKeys' => $assetKeys,
        'liabilityKeys' => $liabilityKeys,
        'groups' => $assetGroups,
        'values' => $values,
        // Labels for the printed statement (public/_zakat_print).
        'labels' => collect([...$assetKeys])->mapWithKeys(fn ($k) => [$k => __('zakat.a_'.$k)])
            ->merge(collect($liabilityKeys)->mapWithKeys(fn ($k) => [$k => __('zakat.l_'.$k)]))->all(),
        'groupLabels' => collect(array_keys($assetGroups))->mapWithKeys(fn ($g) => [$g => __('zakat.group_'.$g)])->all(),
        'locale' => $en ? 'en-GB' : 'bn-BD',
    ];
    $server = $result;
    $metalName = ['gold' => __('zakat.basis_gold'), 'silver' => __('zakat.basis_silver')];
    $groupIcons = ['metals' => 'sparkles', 'cash' => 'points', 'dues' => 'document', 'business' => 'trend-up', 'investments' => 'group', 'other' => 'more'];
    $openGroups = ['metals', 'cash'];
    $inputClass = 'w-full rounded-lg border border-line bg-surface-raised px-3 py-2 text-base sm:text-sm tabular-nums';
@endphp

<x-layout.public :title="__('zakat.heading')" :description="__('zakat.intro')" :canonical="route('zakat.index')">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 py-8 sm:py-12" x-data="zakatCalc(@js($boot))" x-on:beforeprint.window="stampPrint()">
        @include('public._zakat_print')
        {{-- Page-only artwork: the calculator badge and the gold / silver coins (gold here by owner request, 2026-12-09) --}}
        <svg width="0" height="0" class="absolute" aria-hidden="true" focusable="false">
            <defs>
                <radialGradient id="zc-gold" cx="35%" cy="30%" r="75%"><stop offset="0" stop-color="#FFF4C2"/><stop offset=".45" stop-color="#E7BE4F"/><stop offset="1" stop-color="#9A6B12"/></radialGradient>
                <linearGradient id="zc-gold-rim" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#B8871E"/><stop offset="1" stop-color="#6E4A08"/></linearGradient>
                <radialGradient id="zc-silver" cx="35%" cy="30%" r="75%"><stop offset="0" stop-color="#FFFFFF"/><stop offset=".5" stop-color="#C9D0D7"/><stop offset="1" stop-color="#7C8791"/></radialGradient>
                <linearGradient id="zc-silver-rim" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#A3ADB6"/><stop offset="1" stop-color="#5B6670"/></linearGradient>
            </defs>
            <symbol id="zc-coin-gold" viewBox="0 0 40 40">
                <circle cx="20" cy="20" r="19" fill="url(#zc-gold-rim)"/><circle cx="20" cy="20" r="16.5" fill="url(#zc-gold)"/>
                <circle cx="20" cy="20" r="13.5" fill="none" stroke="#9A6B12" stroke-opacity=".45" stroke-dasharray="1.2 1.6"/>
                <text x="20" y="24.6" text-anchor="middle" font-family="Georgia, 'Times New Roman', serif" font-weight="700" font-size="12.5" fill="#6E4A08">Au</text>
            </symbol>
            <symbol id="zc-coin-silver" viewBox="0 0 40 40">
                <circle cx="20" cy="20" r="19" fill="url(#zc-silver-rim)"/><circle cx="20" cy="20" r="16.5" fill="url(#zc-silver)"/>
                <circle cx="20" cy="20" r="13.5" fill="none" stroke="#5B6670" stroke-opacity=".45" stroke-dasharray="1.2 1.6"/>
                <text x="20" y="24.6" text-anchor="middle" font-family="Georgia, 'Times New Roman', serif" font-weight="700" font-size="12.5" fill="#46515B">Ag</text>
            </symbol>
        </svg>

        <header class="mb-7 flex items-start gap-4">
            <span class="relative shrink-0 grid place-items-center w-14 h-14 sm:w-16 sm:h-16 rounded-2xl bg-gradient-to-br from-brand to-brand-strong text-white shadow-lg shadow-brand/25 ring-1 ring-white/20" aria-hidden="true">
                <svg viewBox="0 0 24 24" class="w-8 h-8 sm:w-9 sm:h-9" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="4.5" y="2.5" width="15" height="19" rx="2.6"/>
                    <rect x="7.3" y="5.3" width="9.4" height="4" rx="1" fill="currentColor" fill-opacity=".22"/>
                    <g fill="currentColor" stroke="none">
                        <circle cx="8.6" cy="12.9" r="1"/><circle cx="12" cy="12.9" r="1"/><circle cx="15.4" cy="12.9" r="1"/>
                        <circle cx="8.6" cy="16.1" r="1"/><circle cx="12" cy="16.1" r="1"/>
                        <circle cx="8.6" cy="19.1" r=".95"/><circle cx="12" cy="19.1" r=".95"/>
                        <rect x="14.45" y="15.1" width="1.9" height="5" rx=".95"/>
                    </g>
                </svg>
                <svg viewBox="0 0 40 40" class="absolute -right-1.5 -bottom-1.5 w-6 h-6 drop-shadow"><use href="#zc-coin-gold"/></svg>
            </span>
            <div class="min-w-0">
                <h1 class="text-2xl sm:text-3xl font-black text-ink">{{ __('zakat.heading') }}</h1>
                <p class="text-muted mt-1 max-w-3xl">{{ __('zakat.intro') }}</p>
                <p class="mt-2 inline-flex items-center gap-1.5 rounded-full bg-brand-tint px-3 py-1 text-xs font-semibold text-brand-strong">
                    <x-ui.icon name="check" class="w-3.5 h-3.5" /> {{ __('zakat.hero_badge') }}
                </p>
            </div>
        </header>

        <div class="grid gap-4 lg:grid-cols-2 mb-6">
            {{-- Today's prices, per ভরি: the BAJUS market rate and the selling price Zakat uses --}}
            @if ($marketPerGram['gold'] > 0 || $marketPerGram['silver'] > 0)
                <section class="rounded-2xl border border-line bg-card p-4 sm:p-5">
                    <div class="flex flex-wrap items-baseline justify-between gap-2 mb-3">
                        <h2 class="font-bold text-ink">{{ __('zakat.today_prices') }}</h2>
                        @if ($pricesUpdatedAt)
                            <span class="text-xs text-muted">{{ __('zakat.price_as_of', ['when' => $en ? $pricesUpdatedAt->format('j M Y, g:i A') : bn($pricesUpdatedAt->format('d/m/Y, h:i'))]) }}</span>
                        @endif
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        @foreach (['gold', 'silver'] as $metal)
                            @continue($marketPerGram[$metal] <= 0)
                            @php $tileNisab = $metal === 'gold' ? $goldNisab : $silverNisab; @endphp
                            <div @class([
                                'relative overflow-hidden rounded-xl border p-3.5',
                                'border-amber-300/70 bg-gradient-to-br from-amber-50 to-yellow-50/40 dark:border-amber-700/40 dark:from-amber-950/40 dark:to-transparent' => $metal === 'gold',
                                'border-slate-300/80 bg-gradient-to-br from-slate-50 to-white dark:border-slate-600/50 dark:from-slate-800/50 dark:to-transparent' => $metal === 'silver',
                            ])>
                                <div class="flex items-center gap-2.5">
                                    <svg viewBox="0 0 40 40" class="w-9 h-9 shrink-0 drop-shadow-sm" aria-hidden="true"><use href="#zc-coin-{{ $metal }}"/></svg>
                                    <p class="text-sm font-bold text-ink leading-tight">{{ $metalName[$metal] }}@if ($metalTable)<span class="block text-xs font-semibold text-muted">{{ __('zakat.karat_'.$nisabKarat[$metal]) }}</span>@endif</p>
                                </div>
                                <p class="mt-2.5 text-xl font-black text-ink tabular-nums">{{ $money(round($marketPerGram[$metal] * $factor * $vori), 0) }} <span class="text-xs font-normal text-muted">{{ __('zakat.per_vori') }}</span></p>
                                <p class="text-xs text-brand-strong font-semibold">{{ __('zakat.sale_price', ['percent' => $percent]) }}</p>
                                <p class="text-xs text-muted tabular-nums mt-0.5">{{ __('zakat.market_rate') }}: {{ $money(round($marketPerGram[$metal] * $vori), 0) }} / {{ __('zakat.per_vori') }}</p>
                                @if ($tileNisab !== null)
                                    <div class="mt-2.5 pt-2 border-t border-line/70 flex items-baseline justify-between gap-2">
                                        <span class="text-xs font-semibold text-muted">{{ __('zakat.tile_nisab_'.$metal) }}</span>
                                        <span class="text-sm font-bold text-ink tabular-nums">{{ $money(round((float) $tileNisab), 0) }}</span>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    <p class="text-xs text-muted mt-3 leading-relaxed">{{ __('zakat.today_source', ['percent' => $percent]) }}</p>
                </section>
            @endif

            {{-- How to fill --}}
            <section class="rounded-2xl border border-line bg-card p-4 sm:p-5 @if (! ($marketPerGram['gold'] > 0 || $marketPerGram['silver'] > 0)) lg:col-span-2 @endif">
                <h2 class="font-bold text-ink mb-2">{{ __('zakat.howto_title') }}</h2>
                <ul class="space-y-1.5 text-sm text-ink list-disc ps-5 marker:text-brand">
                    <li>{{ __('zakat.howto_1') }}</li>
                    <li>{{ __('zakat.howto_2') }}</li>
                    <li>{{ __('zakat.howto_3') }}</li>
                    <li>{{ __('zakat.howto_4') }} <a href="{{ route('ask-ustaz.show') }}" class="text-brand font-semibold underline underline-offset-2">{{ __('zakat.ask_ustaz') }}</a></li>
                </ul>
            </section>
        </div>

        <form method="POST" action="{{ route('zakat.calculate') }}" class="grid gap-6 lg:grid-cols-[1.5fr_1fr] items-start">
            @csrf
            <div class="space-y-5 min-w-0">
                {{-- Zakat year (always Hijri) + the ustaz's four Nisab cases (owner 2026-12-20). The case matching the
                     entered assets is selected automatically and follows the assets as they change; the visitor may still pick another. --}}
                <x-ui.card>
                    <div class="flex items-center gap-3 rounded-xl bg-brand-tint/50 border border-brand/15 px-3.5 py-2.5">
                        <span class="grid place-items-center w-9 h-9 rounded-lg bg-brand text-brand-ink shrink-0" aria-hidden="true"><x-ui.icon name="calendar" class="w-5 h-5" /></span>
                        <p class="font-bold text-ink min-w-0">{{ __('zakat.year_hijri') }}</p>
                        <span class="ms-auto rounded-full bg-card border border-line px-3 py-1 text-sm font-bold text-brand-strong tabular-nums">{{ __('zakat.year_rate') }}</span>
                    </div>

                    <fieldset class="mt-5">
                        <legend class="font-semibold text-ink">{{ __('zakat.basis') }}</legend>
                        <p class="text-xs text-muted mt-0.5">{{ __('zakat.basis_hint') }}</p>
                        {{-- Display only (owner 2026-12-21): the case is chosen from the entered assets and cannot be picked by hand. --}}
                        @php $opt0 = $server && (float) $server['gross'] > 0 ? $server['rule'] : null; @endphp
                        <ul class="mt-3 grid gap-2.5 sm:grid-cols-2" role="list">
                            @foreach ($nisabOptions as $i => $opt)
                                <li class="flex gap-3 rounded-xl border p-3.5 transition-colors {{ $opt0 === $opt ? 'border-brand bg-brand-tint/60 ring-1 ring-brand' : 'border-line bg-surface opacity-70' }}"
                                    :class="selected === '{{ $opt }}' ? 'border-brand bg-brand-tint/60 ring-1 ring-brand' : 'border-line bg-surface opacity-70'"
                                    :aria-current="selected === '{{ $opt }}' ? 'true' : null">
                                    <span class="grid place-items-center w-5 h-5 mt-0.5 rounded-full shrink-0 border-2 {{ $opt0 === $opt ? 'border-brand bg-brand shadow-[inset_0_0_0_3px_var(--color-card)]' : 'border-line' }}"
                                          :class="selected === '{{ $opt }}' ? 'border-brand bg-brand shadow-[inset_0_0_0_3px_var(--color-card)]' : 'border-line'" aria-hidden="true"></span>
                                    <span class="min-w-0">
                                        <span class="flex items-center gap-1.5 font-bold text-ink leading-snug">
                                            @if ($opt === 'gold_only')<svg viewBox="0 0 40 40" class="w-4 h-4 shrink-0" aria-hidden="true"><use href="#zc-coin-gold"/></svg>@else<svg viewBox="0 0 40 40" class="w-4 h-4 shrink-0" aria-hidden="true"><use href="#zc-coin-silver"/></svg>@endif
                                            {{ __('zakat.opt_'.$opt) }}
                                        </span>
                                        <span class="block text-xs text-muted mt-1 leading-relaxed">{{ __('zakat.opt_'.$opt.'_desc') }}</span>
                                        <span class="flex flex-wrap gap-1.5 mt-1.5">
                                            <span class="rounded-full bg-card border border-line px-2 py-0.5 text-[0.7rem] font-semibold text-brand-strong">{{ __($opt === 'gold_only' ? 'zakat.opt_nisab_gold' : 'zakat.opt_nisab_silver') }}</span>
                                            <span x-show="selected === '{{ $opt }}'" @if ($opt0 !== $opt) x-cloak @endif class="inline-flex items-center gap-1 rounded-full bg-brand text-brand-ink px-2 py-0.5 text-[0.7rem] font-bold"><x-ui.icon name="check" class="w-3 h-3" />{{ __('zakat.opt_selected') }}</span>
                                        </span>
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    </fieldset>
                </x-ui.card>

                {{-- Step 1: assets, in groups --}}
                <div class="space-y-3">
                    <h2 class="font-bold text-ink text-lg">{{ __('zakat.step_assets') }}</h2>
                    @foreach ($assetGroups as $group => $keys)
                        <details class="group/zk rounded-(--radius-card) border border-line bg-card shadow-(--shadow-soft)" @if (in_array($group, $openGroups, true)) open @endif>
                            <summary class="flex items-center gap-3 cursor-pointer list-none p-4 sm:px-5 select-none">
                                @if ($group === 'metals')
                                    <span class="relative w-8 h-8 shrink-0" aria-hidden="true"><svg viewBox="0 0 40 40" class="absolute left-0 top-0 w-6 h-6 drop-shadow-sm"><use href="#zc-coin-silver"/></svg><svg viewBox="0 0 40 40" class="absolute right-0 bottom-0 w-6 h-6 drop-shadow-sm"><use href="#zc-coin-gold"/></svg></span>
                                @else
                                    <span class="grid place-items-center w-8 h-8 rounded-lg bg-brand-tint text-brand shrink-0"><x-ui.icon :name="$groupIcons[$group]" class="w-4 h-4" /></span>
                                @endif
                                <span class="font-semibold text-ink flex-1">{{ __('zakat.group_'.$group) }}</span>
                                <span class="text-xs text-muted tabular-nums" x-show="filled('{{ $group }}') > 0" x-text="filledText('{{ $group }}')" x-cloak></span>
                                <x-ui.icon name="chevron-down" class="w-4 h-4 text-muted transition-transform group-open/zk:rotate-180" />
                            </summary>
                            <div class="px-4 sm:px-5 pb-5 space-y-4 border-t border-line pt-4">
                                @foreach ($keys as $key)
                                    <x-ui.field :label="__('zakat.a_'.$key)" name="{{ $key }}" :hint="\Illuminate\Support\Facades\Lang::has('zakat.a_'.$key.'_hint') ? __('zakat.a_'.$key.'_hint') : null">
                                        <x-ui.input type="number" step="0.01" min="0" name="{{ $key }}" x-model.number="v.{{ $key }}" value="{{ $val($key) }}" placeholder="0" inputmode="decimal" />
                                    </x-ui.field>
                                @endforeach

                                @if ($group === 'metals')
                                    {{-- Weight → selling value: ভরি-আনা-রতি and/or grams at the chosen karat --}}
                                    <div class="rounded-xl border border-dashed border-line bg-surface p-3 sm:p-4 print:hidden">
                                        <p class="text-sm font-semibold text-brand">{{ __('zakat.metal_helper') }}</p>
                                        <p class="text-xs text-muted mt-0.5">{{ __('zakat.metal_helper_hint') }}</p>
                                        <div class="mt-3 grid sm:grid-cols-2 gap-4">
                                            @foreach (['gold' => 'gold_value', 'silver' => 'silver_value'] as $metal => $target)
                                                <div class="space-y-2 min-w-0">
                                                    <p class="text-xs font-semibold text-ink">{{ $metalName[$metal] }}</p>
                                                    @if ($metalTable)
                                                        <select x-model="k.{{ $metal }}" aria-label="{{ __('zakat.karat') }}" class="{{ $inputClass }}">
                                                            @foreach ($karats as $karat)
                                                                <option value="{{ $karat }}">{{ __('zakat.karat_'.$karat) }}</option>
                                                            @endforeach
                                                        </select>
                                                    @endif
                                                    <div class="grid grid-cols-4 gap-1.5">
                                                        @foreach (['v' => 'weight_vori', 'a' => 'weight_ana', 'r' => 'weight_roti', 'g' => 'weight_grams'] as $u => $label)
                                                            <label class="min-w-0">
                                                                <span class="block text-[11px] text-muted mb-0.5">{{ __('zakat.'.$label) }}</span>
                                                                <input type="number" step="any" min="0" x-model.number="w.{{ $metal }}.{{ $u }}" placeholder="0" class="{{ $inputClass }} px-2" />
                                                            </label>
                                                        @endforeach
                                                    </div>
                                                    <p class="text-xs text-muted tabular-nums" x-text="perGram('{{ $metal }}') > 0 ? @js(__('zakat.helper_rate', ['rate' => '__R__'])).replace('__R__', cur(perGram('{{ $metal }}') * _b.vori, 0)) : @js(__('zakat.helper_no_rate'))"></p>
                                                    <div class="flex items-center justify-between gap-2">
                                                        <span class="text-sm text-ink font-bold tabular-nums" x-text="cur(metalValue('{{ $metal }}'))"></span>
                                                        <x-ui.button size="sm" variant="subtle" x-bind:disabled="metalValue('{{ $metal }}') <= 0" x-on:click="v.{{ $target }} = metalValue('{{ $metal }}')">{{ __('zakat.apply_value') }}</x-ui.button>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                        <p class="text-xs text-muted mt-3">{{ __('zakat.vori_note') }}</p>
                                    </div>
                                @endif
                            </div>
                        </details>
                    @endforeach
                </div>

                {{-- Step 2: deductible debts --}}
                <div class="space-y-3">
                    <h2 class="font-bold text-ink text-lg">{{ __('zakat.step_debts') }}</h2>
                    <x-ui.card>
                        <p class="text-sm text-ink rounded-lg bg-brand-tint/50 border border-line px-3 py-2 mb-4">{{ __('zakat.debts_note') }}</p>
                        <div class="space-y-4">
                            @foreach ($liabilityKeys as $key)
                                <x-ui.field :label="__('zakat.l_'.$key)" name="{{ $key }}">
                                    <x-ui.input type="number" step="0.01" min="0" name="{{ $key }}" x-model.number="v.{{ $key }}" value="{{ $val($key) }}" placeholder="0" inputmode="decimal" />
                                </x-ui.field>
                            @endforeach
                        </div>
                        {{-- Advance Zakat (owner 2026-12-21): not a debt — it comes off the Zakat, not off the wealth. --}}
                        <div class="mt-5 pt-4 border-t border-dashed border-line">
                            <x-ui.field :label="__('zakat.advance_paid')" name="advance_paid" :hint="__('zakat.advance_paid_hint')">
                                <x-ui.input type="number" step="0.01" min="0" name="advance_paid" x-model.number="v.advance_paid" value="{{ $val('advance_paid') }}" placeholder="0" inputmode="decimal" />
                            </x-ui.field>
                        </div>
                    </x-ui.card>
                </div>

                {{-- Only for a metal with no price: the visitor's own selling price, for THIS calculation only (never
                     stored). One box per metal, so a gold price can never be used as the silver Nisab. --}}
                @if ($goldNisab === null || $silverNisab === null)
                    <x-ui.card>
                        <div class="grid sm:grid-cols-2 gap-3">
                            @foreach (['gold' => $goldNisab, 'silver' => $silverNisab] as $metal => $nisabValue)
                                @if ($nisabValue === null)
                                    <x-ui.field :label="__('zakat.custom_rate', ['metal' => $metalName[$metal]])" name="custom_{{ $metal }}_rate" :hint="__('zakat.custom_rate_hint')">
                                        <x-ui.input type="number" step="0.01" min="0" name="custom_{{ $metal }}_rate" x-model="custom.{{ $metal }}" value="{{ $val('custom_'.$metal.'_rate') }}" placeholder="0" />
                                    </x-ui.field>
                                @endif
                            @endforeach
                        </div>
                    </x-ui.card>
                @endif

                <div class="flex flex-wrap items-center gap-2 print:hidden">
                    <x-ui.button type="submit">{{ __('zakat.calculate') }}</x-ui.button>
                    <x-ui.button variant="secondary" x-on:click="printSheet()">{{ __('zakat.print') }}</x-ui.button>
                    <x-ui.button variant="ghost" x-on:click="clearAll()">{{ __('zakat.reset') }}</x-ui.button>
                    {{-- A name for the printed statement only: no `name` attribute, so it is never sent or stored. Admin → যাকাত may hide it. --}}
                    @if ($printOpts['name'])
                        <input type="text" x-model="printName" maxlength="80" autocomplete="name" aria-label="{{ __('zakat.print_name') }}"
                               placeholder="{{ __('zakat.print_name_ph') }}" title="{{ __('zakat.print_name_hint') }}"
                               class="flex-1 min-w-[12rem] rounded-full border border-line bg-surface-raised px-4 py-2 text-base sm:text-sm">
                    @endif
                </div>
            </div>

            {{-- Result (Alpine live; falls back to the server result without JS) --}}
            <div class="lg:sticky lg:top-20 space-y-4">
                <x-ui.card class="bg-brand-tint/30">
                    <h2 class="font-bold text-ink mb-3">{{ __('zakat.result') }}</h2>
                    <dl class="space-y-1.5 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('zakat.total_assets') }}</dt><dd class="tabular-nums font-semibold text-end" x-text="cur(gross)">{{ $money($server['gross'] ?? 0) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('zakat.deductible') }}</dt><dd class="tabular-nums text-end" x-text="'− ' + cur(deductible)">− {{ $money($server['deductible'] ?? 0) }}</dd></div>
                        <div class="flex justify-between gap-3 border-t border-line pt-1.5"><dt class="text-ink font-semibold">{{ __('zakat.net') }}</dt><dd class="tabular-nums font-bold text-end" x-text="cur(net)">{{ $money($server['net'] ?? 0) }}</dd></div>
                    </dl>

                    <div class="mt-3 pt-3 border-t border-line text-sm">
                        <div class="flex justify-between gap-3">
                            @php $b0 = $server['basis'] ?? 'silver'; @endphp
                            <dt class="text-muted flex items-center gap-1.5">
                                <svg viewBox="0 0 40 40" class="w-4 h-4 shrink-0" aria-hidden="true" x-show="basis === 'gold'" @if ($b0 !== 'gold') x-cloak @endif><use href="#zc-coin-gold"/></svg>
                                <svg viewBox="0 0 40 40" class="w-4 h-4 shrink-0" aria-hidden="true" x-show="basis === 'silver'" @if ($b0 !== 'silver') x-cloak @endif><use href="#zc-coin-silver"/></svg>
                                <span x-text="nisabLabel()">{{ __('zakat.nisab_weight_'.$b0) }}</span>
                            </dt>
                            <dd class="tabular-nums text-end" x-text="nisab === null ? '—' : cur(nisab)">{{ $server && $server['nisab'] ? $money($server['nisab']) : '—' }}</dd>
                        </div>
                        <p class="text-xs text-muted mt-1" x-show="gross > 0" x-text="ruleText()">{{ $server && (float) $server['gross'] > 0 ? __('zakat.rule_'.$server['rule']) : '' }}</p>
                        <p class="mt-2" x-show="ratesMissing()" x-cloak><span class="text-amber-700 dark:text-amber-400 text-xs" x-text="ratesMissingText()"></span></p>
                        <p class="mt-2 font-semibold" :class="reached() ? 'text-brand' : 'text-muted'" x-text="reached() ? @js(__('zakat.reached')) : @js(__('zakat.below'))">{{ $server ? ($server['nisab_reached'] ? __('zakat.reached') : __('zakat.below')) : __('zakat.below') }}</p>
                    </div>

                    @php $adv0 = (float) ($server['advance'] ?? 0) > 0; @endphp
                    <dl class="mt-3 pt-3 border-t border-line space-y-1.5 text-sm" x-show="advance > 0" @if (! $adv0) x-cloak @endif>
                        <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('zakat.zakat_amount') }}</dt><dd class="tabular-nums text-end" x-text="cur(zakat)">{{ $money($server['zakat'] ?? 0) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('zakat.advance_used') }}</dt><dd class="tabular-nums text-end" x-text="'− ' + cur(advanceUsed)">− {{ $money($server['advance'] ?? 0) }}</dd></div>
                    </dl>

                    <div class="mt-4 rounded-xl bg-card border border-line p-4 text-center">
                        <p class="text-xs text-muted">{{ __('zakat.due') }}</p>
                        <p class="text-3xl font-black text-brand tabular-nums break-all" x-text="cur(due)">{{ $money($server['due'] ?? 0) }}</p>
                        <p class="text-xs text-muted mt-1" x-text="rateLine()">{{ __('zakat.rate_line', ['rate' => bn('2.5%')]) }}</p>
                    </div>
                    <p class="mt-2 text-xs text-ink rounded-lg bg-brand-tint/60 px-2.5 py-2 leading-relaxed" x-show="advanceLeft > 0" x-cloak x-text="advanceLeftText()"></p>
                </x-ui.card>

                <p class="text-xs text-muted leading-relaxed px-1">{{ __('zakat.disclaimer') }}</p>
            </div>
        </form>

        @if (\App\Support\Features::on('zakat_reminders'))
            <div class="mt-8">@include('public._zakat_day')</div>
        @endif

        {{-- Notes + the caution: Zakat is an amanah, and the figures are the user's responsibility --}}
        <div class="mt-8 grid gap-4">
            <section class="rounded-2xl border border-line bg-card p-4 sm:p-5">
                <h2 class="font-bold text-ink mb-2">{{ __('zakat.notes_title') }}</h2>
                <ul class="space-y-1.5 text-sm text-ink list-disc ps-5 marker:text-brand">
                    <li>{{ __('zakat.note_private') }}</li>
                    <li>{{ __('zakat.note_scope') }}</li>
                    <li>{{ __('zakat.note_print') }}</li>
                </ul>
            </section>
            <section role="note" aria-labelledby="zakat-warning" class="relative overflow-hidden rounded-2xl border border-rose-300 bg-rose-50 dark:border-rose-500/40 dark:bg-rose-950/35 p-4 sm:p-5 ps-5 sm:ps-6">
                <span class="absolute inset-y-0 start-0 w-1.5 bg-rose-600 dark:bg-rose-500" aria-hidden="true"></span>
                <h2 id="zakat-warning" class="font-black text-rose-700 dark:text-rose-300 flex items-center gap-2 mb-2 text-lg">
                    <svg viewBox="0 0 24 24" class="w-6 h-6 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z" fill="currentColor" fill-opacity=".12"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
                    {{ __('zakat.warning_title') }}
                </h2>
                <p class="text-sm sm:text-[0.95rem] leading-relaxed text-rose-950 dark:text-rose-100">{{ __('zakat.warning_body') }}</p>
            </section>
        </div>
    </div>

    <script>
        window.zakatCalc = function (boot) {
            const blank = () => ({ v: 0, a: 0, r: 0, g: 0 });
            return {
                v: Object.assign({}, boot.values),
                w: { gold: blank(), silver: blank() },
                k: { gold: boot.nisabKarat.gold, silver: boot.nisabKarat.silver },
                // The Nisab case always follows the entered assets; it cannot be picked by hand (owner 2026-12-21).
                init() {
                    // The Zakat day picked in the card below (_zakat_day), shown on the printed statement.
                    window.addEventListener('zakat-day', (e) => { this.printDay = e.detail; });
                    // The date seal carries the day the statement is printed (owner 2026-12-21).
                    window.addEventListener('beforeprint', () => { this.sealAt = Date.now(); });
                },
                printDay: null,
                sealAt: Date.now(),   // when the seal was stamped (a number: Alpine proxies Date objects)
                sealDay() {
                    return new Intl.DateTimeFormat(@js(app()->getLocale() === 'en' ? 'en-GB' : 'bn-BD'), { day: 'numeric', month: 'long', timeZone: 'Asia/Dhaka' }).format(new Date(this.sealAt));
                },
                sealYear() {
                    return new Intl.DateTimeFormat(@js(app()->getLocale() === 'en' ? 'en-GB' : 'bn-BD'), { year: 'numeric', timeZone: 'Asia/Dhaka' }).format(new Date(this.sealAt));
                },
                custom: { gold: boot.customGold, silver: boot.customSilver },
                _b: boot,

                num(x) { const n = parseFloat(x); return isNaN(n) || n < 0 ? 0 : n; },
                sum(keys) { return keys.reduce((s, k) => s + this.num(this.v[k]), 0); },
                get gross() { return this.sum(this._b.assetKeys); },
                get deductible() { return Math.min(this.sum(this._b.liabilityKeys), this.gross); },
                get net() { return Math.max(0, this.gross - this.deductible); },

                // Mirrors ZakatCalculatorService::matchingOption / basisFor — the ustaz's four cases: only gold → gold
                // Nisab; only silver, gold/silver mixed (or with cash/goods), only cash/goods → silver Nisab.
                get matched() {
                    const g = this.num(this.v.gold_value) > 0, s = this.num(this.v.silver_value) > 0;
                    const others = this._b.assetKeys.some(k => k !== 'gold_value' && k !== 'silver_value' && this.num(this.v[k]) > 0);
                    if (g && !s && !others) return 'gold_only';
                    if (s && !g && !others) return 'silver_only';
                    if (g || s) return 'metal_mixed';
                    return 'cash_goods';
                },
                get selected() { return this.gross > 0 ? this.matched : null; },
                get rule() { return this.matched; },
                get basis() { return this.rule === 'gold_only' ? 'gold' : 'silver'; },
                // The site's price always wins; the visitor's own selling price (for that metal) is a fallback for this calculation only.
                get nisab() {
                    const n = this.basis === 'gold' ? this._b.goldNisab : this._b.silverNisab;
                    if (n !== null) return parseFloat(n);
                    const r = this.num(this.custom[this.basis]);
                    return r > 0 ? (this.basis === 'gold' ? this._b.goldGrams : this._b.silverGrams) * r : null;
                },
                get rate() { return this._b.rate; },
                reached() { return this.nisab !== null && this.net > 0 && this.net >= this.nisab; },
                get zakat() { return this.reached() ? this.net * this.rate : 0; },
                // Advance Zakat comes off the Zakat (not the wealth); any surplus carries to next year. Mirrors the service.
                get advance() { return this.num(this.v.advance_paid); },
                get advanceUsed() { return Math.min(this.advance, this.zakat); },
                get advanceLeft() { return Math.max(0, this.advance - this.advanceUsed); },
                get due() { return Math.max(0, this.zakat - this.advanceUsed); },
                advanceLeftText() { return @js(__('zakat.advance_left', ['amount' => '__A__'])).replace('__A__', this.cur(this.advanceLeft)); },
                ratesMissing() { return this.nisab === null; },

                filled(group) { return (this._b.groups[group] || []).filter(k => this.num(this.v[k]) > 0).length; },
                filledText(group) { return @js(__('zakat.group_filled', ['n' => '__N__'])).replace('__N__', this.digits(String(this.filled(group)))); },
                clearAll() {
                    Object.keys(this.v).forEach(k => this.v[k] = 0);
                    this.w = { gold: blank(), silver: blank() };
                },

                // Selling price per gram for the weight helper: the chosen karat from today's table, else the site's
                // price (both × the selling-price factor), else the visitor's own selling price for that metal.
                perGram(metal) {
                    const t = this._b.table;
                    if (t && t[metal] && t[metal][this.k[metal]]) return this.num(t[metal][this.k[metal]]) * this._b.factor;
                    const site = this.num(metal === 'gold' ? this._b.goldRate : this._b.silverRate);
                    return site > 0 ? site * this._b.factor : this.num(this.custom[metal]);
                },
                grams(metal) {
                    const w = this.w[metal], b = this._b.vori;
                    return this.num(w.v) * b + this.num(w.a) * b / 16 + this.num(w.r) * b / 96 + this.num(w.g);
                },
                metalValue(metal) { return Math.round(this.grams(metal) * this.perGram(metal) * 100) / 100; },

                nisabLabel() { return this.basis === 'gold' ? @js(__('zakat.nisab_weight_gold')) : @js(__('zakat.nisab_weight_silver')); },
                ruleText() {
                    const t = @js(collect($nisabOptions)->mapWithKeys(fn ($o) => [$o => __('zakat.rule_'.$o)])->all());
                    return t[this.rule];
                },
                ratesMissingText() {
                    return @js(__('zakat.rates_missing', ['basis' => '__B__'])).replace('__B__', this.basis === 'gold' ? @js(__('zakat.basis_gold')) : @js(__('zakat.basis_silver')));
                },
                rateLine() { return @js(__('zakat.rate_line', ['rate' => '__R__'])).replace('__R__', this.digits('2.5%')); },

                // Printed statement: only the lines that were filled, grouped like the form.
                printGroups() {
                    return Object.entries(this._b.groups).map(([key, keys]) => {
                        const rows = keys.filter(k => this.num(this.v[k]) > 0).map(k => ({ key: k, label: this._b.labels[k], amount: this.num(this.v[k]) }));
                        return { key, label: this._b.groupLabels[key], rows, total: rows.reduce((s, r) => s + r.amount, 0) };
                    }).filter(g => g.rows.length > 0);
                },
                printDebts() {
                    return this._b.liabilityKeys.filter(k => this.num(this.v[k]) > 0).map(k => ({ key: k, label: this._b.labels[k], amount: this.num(this.v[k]) }));
                },
                printedAt: '',
                printName: '',
                printOption() {
                    const t = @js(collect($nisabOptions)->mapWithKeys(fn ($o) => [$o => __('zakat.opt_'.$o)])->all());
                    return t[this.rule];
                },
                stampPrint() {
                    this.$nextTick(() => this.fitSheet());
                    this.printedAt = new Date().toLocaleString(this._b.locale, { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' });
                },
                // Measure the statement off-screen at A4 width; if it is taller than one page, zoom its body down to fit.
                // Zooms the statement body so the page is filled: short content grows (≤125%), very long content
                // shrinks (≥70%). Measured off-screen at A4 width; a few passes because the zoom changes line wrapping.
                // The body then gets the page's remaining height, so the warning sits just above the footer.
                fitSheet() {
                    const sheet = document.getElementById('zakat-sheet');
                    if (!sheet) return;
                    const body = sheet.querySelector('.zp-fit');
                    const prev = sheet.getAttribute('style');
                    sheet.style.cssText = 'display:block;position:fixed;left:-10000px;top:0;visibility:hidden;min-height:0';
                    body.style.minHeight = '';
                    const page = 296.5 * 96 / 25.4 - 10;   // a little slack: zoomed print rounding can push an exact fit onto a 2nd page
                    let z = 1;
                    body.style.setProperty('--zp-zoom', z);
                    for (let i = 0; i < 4; i++) {
                        const bh = body.getBoundingClientRect().height;
                        const room = page - (sheet.getBoundingClientRect().height - bh);
                        const next = Math.min(1.25, Math.max(0.7, z * room / bh));
                        if (Math.abs(next - z) < 0.004) break;
                        z = next;
                        body.style.setProperty('--zp-zoom', z.toFixed(3));
                    }
                    // Never overflow: step down until it fits.
                    const fits = () => sheet.getBoundingClientRect().height <= page;
                    for (let i = 0; i < 20 && !fits() && z > 0.7; i++) { z -= 0.01; body.style.setProperty('--zp-zoom', z.toFixed(3)); }
                    const room = page - (sheet.getBoundingClientRect().height - body.getBoundingClientRect().height);
                    body.style.minHeight = (room / z) + 'px';
                    prev === null ? sheet.removeAttribute('style') : sheet.setAttribute('style', prev);
                },
                // The saved PDF gets a tidy file name (browsers use the page title), then the title is put back.
                printSheet() {
                    const title = document.title;
                    document.title = 'zakat-' + new Date().toISOString().slice(0, 10);
                    this.stampPrint();
                    this.$nextTick(() => {
                        window.print();
                        setTimeout(() => { document.title = title; }, 500);
                    });
                },

                digits(s) { return this._b.bnDigits ? s.replace(/[0-9]/g, c => '০১২৩৪৫৬৭৮৯'[c]) : s; },
                // Bangladeshi grouping (12,34,567.00), Bengali digits in the Bengali UI.
                cur(n, dp = 2) {
                    const s = (Math.round(n * 100) / 100).toLocaleString('en-IN', { minimumFractionDigits: dp, maximumFractionDigits: dp });
                    return this._b.currency + ' ' + this.digits(s);
                },
            };
        };
    </script>
</x-layout.public>
