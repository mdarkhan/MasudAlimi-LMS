{{-- The Zakat control panel (owner 2026-12-20, Admin\ZakatSettingController): gold/silver prices and the Nisab karat,
     the selling %, what the printed statement shows, and the Zakat day status — everything Zakat-related in one place. --}}
@php
    $when = fn ($d) => dt_label($d);
    $section = 'grid grid-cols-[minmax(0,1fr)] gap-4 lg:grid-cols-[15rem_minmax(0,1fr)] lg:gap-8 py-6 first:pt-0 last:pb-0';
    $footer = 'flex justify-end border-t border-line pt-4 mt-5';
    $print = [
        'name' => (bool) old('zakat_print_name', $zakat['zakat_print_name']),
        'sign' => (bool) old('zakat_print_sign', $zakat['zakat_print_sign']),
        'title' => (string) old('zakat_sign_title', $zakat['zakat_sign_title']),
        'label' => (string) old('zakat_sign_label', $zakat['zakat_sign_label']),
        'titleDefault' => __('zakat.p_sign_title'),
        'labelDefault' => __('zakat.p_sign'),
        'imageOn' => (bool) old('zakat_sign_image_on', $zakat['zakat_sign_image_on']),
        'seal' => (bool) old('zakat_sign_seal', $zakat['zakat_sign_seal']),
        'img' => $signUrl,
        'custom' => $signCustom,
        'reset' => false,
    ];
@endphp

<x-layout.admin :title="__('zakat.admin_heading')" :heading="__('zakat.admin_heading')">
    <div class="max-w-5xl space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-muted max-w-2xl">{{ __('zakat.admin_intro') }}</p>
            <a href="{{ route('zakat.index') }}" target="_blank" rel="noopener" class="tap gap-1.5 text-sm font-semibold text-brand hover:underline">
                <x-ui.icon name="globe" class="w-4 h-4" /> {{ __('zakat.admin_open_page') }}
            </a>
        </div>

        {{-- ── Prices & Nisab ─────────────────────────────────────────────── --}}
        <x-ui.card :padded="false" class="p-5 sm:p-7">
            <div class="divide-y divide-line">
            <section class="{{ $section }}">
                <div>
                    <h2 class="font-bold text-ink">{{ __('zakat.admin_prices') }}</h2>
                    <p class="text-xs text-muted mt-1 leading-relaxed">{{ __('zakat.admin_prices_hint') }}</p>
                    <p class="text-xs text-muted mt-1 leading-relaxed">
                        {{ ($goldUpdatedAt || $silverUpdatedAt) ? __('settings.rates_updated', ['when' => $when($goldUpdatedAt ?? $silverUpdatedAt)]) : __('settings.rates_never') }}
                    </p>
                </div>
                @php
                    // Reference weights come from the calculator itself so this preview can never disagree with it.
                    // Prices are stored per gram (BAJUS publishes per gram) but staff see and type them per ভরি.
                    $Z = \App\Services\Zakat\ZakatCalculatorService::class;
                    $perVori = fn ($g) => ($g === null || $g === '') ? '' : (string) $Z::perVori($g);
                    // Whole Taka with Bangladeshi grouping (২,০৯,৪২৭), matching the public calculator.
                    $bdt = function (int $n) { $s = (string) $n; $l = substr($s, -3); $r = substr($s, 0, -3); return bn($r !== '' ? preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $r).','.$l : $l); };
                    $zk = [
                        'goldGrams' => (float) $Z::NISAB_GOLD_GRAMS,
                        'silverGrams' => (float) $Z::NISAB_SILVER_GRAMS,
                        'vori' => (float) $Z::VORI_TO_GRAM,
                        'bn' => app()->getLocale() !== 'en',
                        'gold' => (string) old('gold_price_per_vori', $perVori($zakat['gold_price_per_gram'])),
                        'silver' => (string) old('silver_price_per_vori', $perVori($zakat['silver_price_per_gram'])),
                        // Exact per-gram prices (automatic mode) so the preview matches the public calculator to the paisa.
                        'gram' => ['gold' => (float) $zakat['gold_price_per_gram'], 'silver' => (float) $zakat['silver_price_per_gram']],
                        'pct' => (string) old('zakat_sale_percent', $zakat['zakat_sale_percent']),
                        'cur' => (string) old('currency_label', $zakat['currency_label']),
                        'auto' => (bool) old('metal_prices_auto', $zakat['metal_prices_auto']),
                        'table' => $metalTable,
                        'goldKarat' => (string) old('nisab_gold_karat', $zakat['nisab_gold_karat']),
                        'silverKarat' => (string) old('nisab_silver_karat', $zakat['nisab_silver_karat']),
                    ];
                    $karats = \App\Services\Zakat\MetalPriceService::KARATS;
                @endphp
                <form method="POST" action="{{ route('admin.zakat.prices') }}"
                      x-data="{ z: @js($zk),
                          fmt(n, dp = 0) { let s = (Math.round(n * 100) / 100).toLocaleString('en-IN', { minimumFractionDigits: dp, maximumFractionDigits: dp }); if (this.z.bn) s = s.replace(/[0-9]/g, c => '০১২৩৪৫৬৭৮৯'[c]); return s; },
                          tableVori(metal, k) { return Math.round(parseFloat(this.z.table[metal][k]) * this.z.vori); },
                          line(label, metal) {
                              const grams = metal === 'gold' ? this.z.goldGrams : this.z.silverGrams;
                              const perGram = this.z.auto ? this.z.gram[metal] : parseFloat(metal === 'gold' ? this.z.gold : this.z.silver) / this.z.vori;
                              const p = parseFloat(this.z.pct), f = (p >= 1 && p <= 100) ? p / 100 : 1;
                              const vori = Math.round(grams / this.z.vori * 100) / 100;
                              if (!(perGram > 0)) return label + ': ' + this.fmt(vori, 1) + ' ' + @js(__('settings.vori')) + ' — ' + @js(__('settings.price_missing'));
                              return @js(__('zakat.nisab_preview_line', ['metal' => '__M__', 'vori' => '__V__', 'price' => '__P__', 'total' => '__T__']))
                                  .replace('__M__', label).replace('__V__', this.fmt(vori, 1))
                                  .replace('__P__', this.z.cur + ' ' + this.fmt(perGram * f * this.z.vori)).replace('__T__', this.z.cur + ' ' + this.fmt(perGram * f * grams, 2));
                          } }">
                    @csrf @method('PUT')
                    <div class="space-y-4">
                        {{-- Daily prices from BAJUS (MetalPriceService). On: the prices below follow the chosen karat and
                             are read-only. Off: staff type the prices by hand. Shown and typed per ভরি; stored per gram. --}}
                        <div class="rounded-xl border border-line p-4 space-y-3">
                            <label class="flex items-start gap-3 cursor-pointer">
                                <input type="hidden" name="metal_prices_auto" value="0">
                                <input type="checkbox" name="metal_prices_auto" value="1" x-model="z.auto" class="mt-1 w-4 h-4 accent-[var(--color-brand)]" @checked($zk['auto'])>
                                <span>
                                    <span class="block font-semibold text-ink">{{ __('zakat.auto_label') }}</span>
                                    <span class="block text-xs text-muted mt-0.5">{{ __('zakat.auto_hint') }}</span>
                                </span>
                            </label>
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <p class="text-xs text-muted">
                                    @if ($metalSyncedAt)
                                        {{ __('zakat.synced_at', ['when' => $when($metalSyncedAt)]) }}@if ($metalChangedAt) · {{ __('zakat.changed_at', ['when' => $when($metalChangedAt)]) }}@endif
                                    @else
                                        {{ __('zakat.never_synced') }}
                                    @endif
                                </p>
                                <x-ui.button type="submit" form="metal-sync-form" variant="secondary" size="sm">
                                    <x-ui.icon name="refresh" class="w-4 h-4" /> {{ __('zakat.sync_now') }}
                                </x-ui.button>
                            </div>
                            @if ($metalTable)
                                <div class="overflow-x-auto">
                                    <table class="w-full text-sm tabular-nums">
                                        <thead><tr class="text-xs text-muted"><th class="text-start font-semibold py-1">{{ __('zakat.karat') }}</th><th class="ps-3 text-end font-semibold">{{ __('zakat.gold_per_vori') }}</th><th class="ps-3 text-end font-semibold">{{ __('zakat.silver_per_vori') }}</th></tr></thead>
                                        <tbody class="divide-y divide-line">
                                            @foreach ($karats as $k)
                                                <tr><td class="py-1.5 text-ink">{{ __('zakat.karat_'.$k) }}</td><td class="whitespace-nowrap ps-3 text-end">{{ $zakat['currency_label'] }}&nbsp;{{ $bdt($Z::perVori($metalTable['gold'][$k])) }}</td><td class="whitespace-nowrap ps-3 text-end">{{ $zakat['currency_label'] }}&nbsp;{{ $bdt($Z::perVori($metalTable['silver'][$k])) }}</td></tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                            <div class="grid sm:grid-cols-2 gap-3">
                                <x-ui.field :label="__('zakat.nisab_gold_karat')" name="nisab_gold_karat">
                                    <x-ui.select name="nisab_gold_karat" x-model="z.goldKarat" @change="if (z.auto && z.table) { z.gold = tableVori('gold', z.goldKarat); z.gram.gold = parseFloat(z.table.gold[z.goldKarat]); }">
                                        @foreach ($karats as $k)<option value="{{ $k }}" @selected($zk['goldKarat'] === $k)>{{ __('zakat.karat_'.$k) }}</option>@endforeach
                                    </x-ui.select>
                                </x-ui.field>
                                <x-ui.field :label="__('zakat.nisab_silver_karat')" name="nisab_silver_karat">
                                    <x-ui.select name="nisab_silver_karat" x-model="z.silverKarat" @change="if (z.auto && z.table) { z.silver = tableVori('silver', z.silverKarat); z.gram.silver = parseFloat(z.table.silver[z.silverKarat]); }">
                                        @foreach ($karats as $k)<option value="{{ $k }}" @selected($zk['silverKarat'] === $k)>{{ __('zakat.karat_'.$k) }}</option>@endforeach
                                    </x-ui.select>
                                </x-ui.field>
                            </div>
                        </div>
                        <div class="grid sm:grid-cols-2 gap-4">
                            <x-ui.field :label="__('zakat.gold_price_vori')" name="gold_price_per_vori">
                                <x-ui.input type="number" step="1" min="0" name="gold_price_per_vori" x-model="z.gold" ::readonly="z.auto" ::class="z.auto && 'opacity-70'" value="{{ $zk['gold'] }}" />
                            </x-ui.field>
                            <x-ui.field :label="__('zakat.silver_price_vori')" name="silver_price_per_vori">
                                <x-ui.input type="number" step="1" min="0" name="silver_price_per_vori" x-model="z.silver" ::readonly="z.auto" ::class="z.auto && 'opacity-70'" value="{{ $zk['silver'] }}" />
                            </x-ui.field>
                            <x-ui.field :label="__('zakat.sale_percent')" name="zakat_sale_percent" :hint="__('zakat.sale_percent_hint')" class="sm:col-span-2">
                                <x-ui.input type="number" step="0.01" min="1" max="100" name="zakat_sale_percent" x-model="z.pct" value="{{ $zk['pct'] }}" required />
                            </x-ui.field>
                            <x-ui.field :label="__('settings.currency_label')" name="currency_label" :required="true">
                                <x-ui.input name="currency_label" x-model="z.cur" value="{{ old('currency_label', $zakat['currency_label']) }}" required />
                            </x-ui.field>
                        </div>
                        {{-- Live preview: what the public calculator will use as the Nisab, so a typo in a price is obvious before saving. --}}
                        <div class="rounded-xl bg-brand-tint/50 border border-line p-3 text-sm space-y-1.5" aria-live="polite">
                            <p class="text-xs font-semibold text-muted">{{ __('settings.nisab_preview') }}</p>
                            <p class="text-ink tabular-nums" x-text="line(@js(__('settings.basis_silver')), 'silver')"></p>
                            <p class="text-ink tabular-nums" x-text="line(@js(__('settings.basis_gold')), 'gold')"></p>
                        </div>
                    </div>
                    <div class="{{ $footer }}"><x-ui.button type="submit">{{ __('settings.save') }}</x-ui.button></div>
                </form>
                {{-- Separate form (a form cannot nest); the button above submits it via form="…". --}}
                <form id="metal-sync-form" method="POST" action="{{ route('admin.zakat.sync') }}" class="hidden">@csrf</form>
            </section>
            </div>
        </x-ui.card>

        {{-- ── Printed statement ──────────────────────────────────────────── --}}
        <x-ui.card :padded="false" class="p-5 sm:p-7">
            <section class="{{ $section }}">
                <div>
                    <h2 class="font-bold text-ink">{{ __('zakat.admin_print') }}</h2>
                    <p class="text-xs text-muted mt-1 leading-relaxed">{{ __('zakat.admin_print_hint') }}</p>
                </div>
                <form method="POST" action="{{ route('admin.zakat.print') }}" enctype="multipart/form-data" x-data="{ p: @js($print), pick(e) { const f = e.target.files[0]; if (f) { this.p.img = URL.createObjectURL(f); this.p.reset = false; } } }">
                    @csrf @method('PUT')
                    <div class="space-y-4">
                        <label class="flex items-start gap-3 cursor-pointer rounded-xl border border-line p-4 has-[:checked]:border-brand/60 has-[:checked]:bg-brand-tint/40">
                            <input type="hidden" name="zakat_print_name" value="0">
                            <input type="checkbox" name="zakat_print_name" value="1" x-model="p.name" class="mt-1 w-4 h-4 accent-[var(--color-brand)]" @checked($print['name'])>
                            <span>
                                <span class="block font-semibold text-ink">{{ __('zakat.admin_print_name') }}</span>
                                <span class="block text-xs text-muted mt-0.5">{{ __('zakat.admin_print_name_hint') }}</span>
                            </span>
                        </label>

                        <div class="rounded-xl border border-line p-4 space-y-4" :class="p.sign && 'border-brand/60'">
                            <label class="flex items-start gap-3 cursor-pointer">
                                <input type="hidden" name="zakat_print_sign" value="0">
                                <input type="checkbox" name="zakat_print_sign" value="1" x-model="p.sign" class="mt-1 w-4 h-4 accent-[var(--color-brand)]" @checked($print['sign'])>
                                <span>
                                    <span class="block font-semibold text-ink">{{ __('zakat.admin_print_sign') }}</span>
                                    <span class="block text-xs text-muted mt-0.5">{{ __('zakat.admin_print_sign_hint') }}</span>
                                </span>
                            </label>
                            <div x-show="p.sign" x-cloak class="grid grid-cols-[minmax(0,1fr)] gap-4 sm:grid-cols-[minmax(0,1fr)_15rem] items-start">
                                <div class="space-y-4">
                                    <x-ui.field :label="__('zakat.admin_sign_title')" name="zakat_sign_title" :hint="__('zakat.admin_blank_default')">
                                        <x-ui.input name="zakat_sign_title" maxlength="60" x-model="p.title" value="{{ $print['title'] }}" placeholder="{{ $print['titleDefault'] }}" />
                                    </x-ui.field>
                                    <x-ui.field :label="__('zakat.admin_sign_label')" name="zakat_sign_label" :hint="__('zakat.admin_sign_label_hint')">
                                        <x-ui.input name="zakat_sign_label" maxlength="60" x-model="p.label" value="{{ $print['label'] }}" placeholder="{{ $print['labelDefault'] }}" />
                                    </x-ui.field>

                                    {{-- The ustaz's signature image (owner 2026-12-21) --}}
                                    <div class="rounded-xl border border-line p-3.5 space-y-3">
                                        <label class="flex items-start gap-3 cursor-pointer">
                                            <input type="hidden" name="zakat_sign_image_on" value="0">
                                            <input type="checkbox" name="zakat_sign_image_on" value="1" x-model="p.imageOn" class="mt-1 w-4 h-4 accent-[var(--color-brand)]" @checked($print['imageOn'])>
                                            <span>
                                                <span class="block font-semibold text-ink">{{ __('zakat.admin_sign_image') }}</span>
                                                <span class="block text-xs text-muted mt-0.5">{{ __('zakat.admin_sign_image_hint') }}</span>
                                            </span>
                                        </label>
                                        <div x-show="p.imageOn" x-cloak class="flex flex-wrap items-center gap-3">
                                            <span class="grid place-items-center h-16 w-44 rounded-lg border border-line bg-white px-2">
                                                <img :src="p.reset ? @js(asset(\App\Services\Zakat\ZakatSignature::DEFAULT)) : p.img" alt="" class="max-h-14 max-w-full object-contain">
                                            </span>
                                            <div class="min-w-0 max-w-full space-y-1.5">
                                                <input type="file" name="sign_image" aria-label="{{ __('zakat.admin_sign_image') }}" accept="image/png,image/jpeg,image/webp" x-on:change="pick($event)"
                                                       class="block w-full text-sm text-muted file:me-3 file:rounded-lg file:border-0 file:bg-brand-tint file:px-3 file:py-1.5 file:font-semibold file:text-brand-strong">
                                                @error('sign_image')<p class="text-xs text-danger">{{ $message }}</p>@enderror
                                                <p class="text-xs text-muted">{{ __('zakat.admin_sign_upload_hint') }}</p>
                                                @if ($signCustom)
                                                    <label class="inline-flex items-center gap-2 text-xs text-ink cursor-pointer">
                                                        <input type="hidden" name="sign_image_reset" value="0">
                                                        <input type="checkbox" name="sign_image_reset" value="1" x-model="p.reset" class="w-4 h-4 accent-[var(--color-brand)]">
                                                        {{ __('zakat.admin_sign_reset') }}
                                                    </label>
                                                @endif
                                            </div>
                                        </div>
                                    </div>

                                    <label class="flex items-start gap-3 cursor-pointer rounded-xl border border-line p-3.5 has-[:checked]:border-brand/60">
                                        <input type="hidden" name="zakat_sign_seal" value="0">
                                        <input type="checkbox" name="zakat_sign_seal" value="1" x-model="p.seal" class="mt-1 w-4 h-4 accent-[var(--color-brand)]" @checked($print['seal'])>
                                        <span>
                                            <span class="block font-semibold text-ink">{{ __('zakat.admin_sign_seal') }}</span>
                                            <span class="block text-xs text-muted mt-0.5">{{ __('zakat.admin_sign_seal_hint') }}</span>
                                        </span>
                                    </label>
                                </div>
                                {{-- Live preview of the printed box --}}
                                <div aria-hidden="true">
                                    <p class="text-xs font-semibold text-muted mb-1.5">{{ __('zakat.admin_preview') }}</p>
                                    <div class="rounded-lg border border-dashed border-line bg-white p-3 text-[#1F2A26]">
                                        <p class="text-xs font-extrabold text-[#0B573F]" x-text="p.title.trim() || p.titleDefault"></p>
                                        <div class="grid grid-cols-[1.6fr_1fr] gap-4 items-end h-16">
                                            <span class="flex justify-center"><img x-show="p.imageOn" :src="p.reset ? @js(asset(\App\Services\Zakat\ZakatSignature::DEFAULT)) : p.img" alt="" class="max-h-12 max-w-full object-contain -mb-1"></span>
                                            <span class="flex justify-center"><span x-show="p.seal" class="-mb-2">@include('public._zakat_seal', ['sealClass' => 'w-14 h-14', 'sealDay' => bn(now()->day).' '.now()->locale(app()->getLocale())->isoFormat('MMMM'), 'sealYear' => bn(now()->year)])</span></span>
                                        </div>
                                        <div class="grid grid-cols-[1.6fr_1fr] gap-4 text-[11px] font-semibold">
                                            <span class="border-t border-[#3B4842] pt-1" x-text="p.label.trim() || p.labelDefault"></span>
                                            <span class="border-t border-[#3B4842] pt-1">{{ __('zakat.p_sign_date') }}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="{{ $footer }}"><x-ui.button type="submit">{{ __('settings.save') }}</x-ui.button></div>
                </form>
            </section>
        </x-ui.card>

        {{-- ── Zakat day & reminders ──────────────────────────────────────── --}}
        <x-ui.card :padded="false" class="p-5 sm:p-7">
            <section class="{{ $section }}">
                <div>
                    <h2 class="font-bold text-ink">{{ __('zakat.admin_day') }}</h2>
                    <p class="text-xs text-muted mt-1 leading-relaxed">{{ __('zakat.admin_day_hint') }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <span class="inline-flex items-center gap-2 rounded-full px-3 py-1.5 text-sm font-semibold {{ $remindersOn ? 'bg-brand-tint text-brand-strong' : 'bg-surface-raised text-muted' }}">
                        <x-ui.icon name="bell" class="w-4 h-4" /> {{ $remindersOn ? __('zakat.admin_day_on') : __('zakat.admin_day_off') }}
                    </span>
                    <span class="text-sm text-ink">{{ __('zakat.admin_day_count', ['n' => bn($savedDays)]) }}</span>
                    @if (auth()->user()?->hasPermission('features.manage'))
                        <a href="{{ route('admin.features.edit') }}" class="tap text-sm font-semibold text-brand hover:underline">{{ __('zakat.admin_day_switch') }}</a>
                    @endif
                </div>
            </section>
        </x-ui.card>
    </div>
</x-layout.admin>
