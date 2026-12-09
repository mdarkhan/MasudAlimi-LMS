@php
    $en = app()->getLocale() === 'en';
    $when = fn ($d) => $d ? ($en ? $d->format('j M Y, g:i A') : bn($d->format('d/m/Y H:i'))) : null;

    // One tab per topic. Each card inside posts only its own fields, so saving one never touches another.
    $tabs = [
        'general' => ['icon' => 'settings', 'label' => __('settings.tab_general'), 'fields' => ['site_title', 'site_tagline', 'hero_title_pre_bn', 'hero_title_emphasis_bn', 'hero_subtitle_bn', 'hero_title_pre_en', 'hero_title_emphasis_en', 'hero_subtitle_en']],
        'email' => ['icon' => 'message', 'label' => __('settings.tab_email'), 'fields' => ['ustaz_email', 'contact_email']],
        'about' => ['icon' => 'profile', 'label' => __('settings.about_heading'), 'fields' => ['about_bio', 'about_photo']],
        'social' => ['icon' => 'share', 'label' => __('settings.tab_social'), 'fields' => ['telegram_url', 'whatsapp_url', 'facebook_page_url', 'facebook_group_url', 'dev_name_bn', 'dev_name_en', 'dev_whatsapp_url', 'dev_linkedin_url']],
        'zakat' => ['icon' => 'points', 'label' => __('settings.tab_zakat'), 'fields' => ['gold_price_per_vori', 'silver_price_per_vori', 'zakat_sale_percent', 'nisab_basis', 'currency_label']],
        'search' => ['icon' => 'search', 'label' => __('settings.tab_search'), 'fields' => ['google_site_verification', 'bing_site_verification']],
        'calendar' => ['icon' => 'calendar', 'label' => __('settings.tab_calendar'), 'fields' => ['calendar_latitude', 'calendar_longitude', 'calendar_location_label', 'prayer_fajr_angle', 'prayer_isha_angle', 'prayer_asr_factor', 'calendar_timezone', 'hijri_offset_days']],
    ];
    // After a failed save, open the tab that holds the first invalid field.
    $errorTab = collect($tabs)->search(fn ($t) => collect($t['fields'])->contains(fn ($f) => $errors->has($f)));
@endphp

{{-- A settings section: what it is on the left, the form on the right (stacked on phones). --}}
@php
    $section = 'grid gap-4 lg:grid-cols-[15rem_1fr] lg:gap-8 py-6 first:pt-0 last:pb-0';
    $footer = 'flex justify-end border-t border-line pt-4 mt-5';
@endphp

<x-layout.admin :title="__('settings.heading')" :heading="__('settings.heading')">
    <div x-data="{
            tab: @js($errorTab ?: null) || (() => { try { return sessionStorage.getItem('settings-tab') } catch (e) { return null } })() || 'general',
            go(t) { this.tab = t; try { sessionStorage.setItem('settings-tab', t) } catch (e) {} },
         }"
         x-init="if (! @js(array_keys($tabs)).includes(tab)) tab = 'general'"
         class="max-w-5xl">

        {{-- Tabs --}}
        <nav class="-mx-4 px-4 sm:mx-0 sm:px-0 overflow-x-auto mb-6" aria-label="{{ __('settings.heading') }}">
            <div class="inline-flex gap-1 rounded-2xl border border-line bg-card p-1 shadow-(--shadow-soft)" role="tablist">
                @foreach ($tabs as $key => $t)
                    <button type="button" role="tab" @click="go('{{ $key }}')" :aria-selected="tab === '{{ $key }}'"
                            :class="tab === '{{ $key }}' ? 'bg-brand text-brand-ink shadow-sm' : 'text-muted hover:text-ink hover:bg-surface-raised'"
                            class="inline-flex items-center gap-2 whitespace-nowrap rounded-xl px-3.5 py-2 text-sm font-semibold transition-colors">
                        <x-ui.icon :name="$t['icon']" class="w-4 h-4" />
                        {{ $t['label'] }}
                    </button>
                @endforeach
            </div>
        </nav>

        <x-ui.card :padded="false" class="p-5 sm:p-7">

            {{-- ── General ─────────────────────────────────────────────────────── --}}
            <div x-show="tab === 'general'" x-cloak role="tabpanel" class="divide-y divide-line">
                <section class="{{ $section }}">
                    <div>
                        <h2 class="font-bold text-ink">{{ __('settings.site_info') }}</h2>
                        <p class="text-xs text-muted mt-1 leading-relaxed">{{ __('settings.site_info_hint') }}</p>
                    </div>
                    <form method="POST" action="{{ route('admin.settings.general') }}">
                        @csrf @method('PUT')
                        <div class="space-y-4">
                            <x-ui.field :label="__('settings.site_title')" name="site_title" :required="true">
                                <x-ui.input name="site_title" value="{{ old('site_title', $general['site_title']) }}" required />
                            </x-ui.field>
                            <x-ui.field :label="__('settings.site_tagline')" name="site_tagline">
                                <x-ui.input name="site_tagline" value="{{ old('site_tagline', $general['site_tagline']) }}" />
                            </x-ui.field>
                        </div>
                        <div class="{{ $footer }}"><x-ui.button type="submit">{{ __('settings.save') }}</x-ui.button></div>
                    </form>
                </section>
            </div>

            {{-- ── General: homepage heading (shown in the same tab) ────────────── --}}
            <div x-show="tab === 'general'" x-cloak class="divide-y divide-line border-t border-line">
                <section class="{{ $section }}">
                    <div>
                        <h2 class="font-bold text-ink">{{ __('settings.hero_heading') }}</h2>
                        <p class="text-xs text-muted mt-1 leading-relaxed">{{ __('settings.hero_hint') }}</p>
                    </div>
                    <form method="POST" action="{{ route('admin.settings.general') }}">
                        @csrf @method('PUT')
                        <div class="space-y-5">
                            @foreach (['bn' => 'বাংলা', 'en' => 'English'] as $lc => $lcName)
                                <div class="rounded-2xl border border-line p-4 space-y-3">
                                    <p class="text-sm font-bold text-ink">{{ $lcName }}</p>
                                    <div class="grid gap-3 sm:grid-cols-2">
                                        <x-ui.field :label="__('settings.hero_title_pre')" name="hero_title_pre_{{ $lc }}">
                                            <x-ui.input name="hero_title_pre_{{ $lc }}" value="{{ old('hero_title_pre_'.$lc, $general['hero_title_pre_'.$lc] ?? '') }}" placeholder="{{ trans('public.hero_title_pre', [], $lc) }}" />
                                        </x-ui.field>
                                        <x-ui.field :label="__('settings.hero_title_emphasis')" name="hero_title_emphasis_{{ $lc }}">
                                            <x-ui.input name="hero_title_emphasis_{{ $lc }}" value="{{ old('hero_title_emphasis_'.$lc, $general['hero_title_emphasis_'.$lc] ?? '') }}" placeholder="{{ trans('public.hero_title_emphasis', [], $lc) }}" />
                                        </x-ui.field>
                                    </div>
                                    <x-ui.field :label="__('settings.hero_subtitle')" name="hero_subtitle_{{ $lc }}">
                                        <x-ui.input name="hero_subtitle_{{ $lc }}" value="{{ old('hero_subtitle_'.$lc, $general['hero_subtitle_'.$lc] ?? '') }}" placeholder="{{ trans('public.hero_subtitle', [], $lc) }}" />
                                    </x-ui.field>
                                </div>
                            @endforeach
                        </div>
                        <div class="{{ $footer }}"><x-ui.button type="submit">{{ __('settings.save') }}</x-ui.button></div>
                    </form>
                </section>
            </div>

            {{-- ── Email ───────────────────────────────────────────────────────── --}}
            <div x-show="tab === 'email'" x-cloak role="tabpanel" class="divide-y divide-line">
                <section class="{{ $section }}">
                    <div>
                        <h2 class="font-bold text-ink">{{ __('settings.recipients') }}</h2>
                        <p class="text-xs text-muted mt-1 leading-relaxed">{{ __('settings.recipients_hint') }}</p>
                    </div>
                    <form method="POST" action="{{ route('admin.settings.general') }}">
                        @csrf @method('PUT')
                        <div class="space-y-4">
                            <x-ui.field :label="__('settings.ustaz_email')" name="ustaz_email" :hint="__('settings.ustaz_email_hint')">
                                <x-ui.input type="email" name="ustaz_email" value="{{ old('ustaz_email', $general['ustaz_email']) }}" placeholder="ustaz@example.com" dir="ltr" />
                            </x-ui.field>
                            <x-ui.field :label="__('settings.contact_email')" name="contact_email" :hint="__('settings.contact_email_hint')">
                                <x-ui.input type="email" name="contact_email" value="{{ old('contact_email', $general['contact_email']) }}" placeholder="contact@example.com" dir="ltr" />
                            </x-ui.field>
                        </div>
                        <div class="{{ $footer }}"><x-ui.button type="submit">{{ __('settings.save') }}</x-ui.button></div>
                    </form>
                </section>

                {{-- Mail diagnostic (never reveals secrets) --}}
                <section class="{{ $section }}">
                    <div>
                        <h2 class="font-bold text-ink">{{ __('settings.mail') }}</h2>
                        <p class="text-xs text-muted mt-1 leading-relaxed">{{ __('settings.mail_note') }}</p>
                    </div>
                    <dl class="rounded-xl border border-line divide-y divide-line text-sm">
                        @foreach ([
                            [__('settings.mail_status'), $mail['configured'], __('settings.mail_configured'), __('settings.mail_incomplete')],
                            [__('settings.mail_from'), $mail['from'], __('settings.set'), __('settings.missing')],
                            [__('settings.ustaz_recipient'), $mail['ustaz'], __('settings.set'), __('settings.missing')],
                            [__('settings.contact_recipient'), $mail['contact'], __('settings.set'), __('settings.missing')],
                        ] as [$label, $ok, $yes, $no])
                            <div class="flex items-center justify-between gap-3 px-4 py-3">
                                <dt class="text-muted">{{ $label }}</dt>
                                <dd><x-ui.badge :color="$ok ? 'success' : 'warning'">{{ $ok ? $yes : $no }}</x-ui.badge></dd>
                            </div>
                        @endforeach
                    </dl>
                    @if (auth()->user()?->hasRole(\App\Models\Role::SUPER_ADMIN))
                        <div class="lg:col-start-2 -mt-2">
                            <x-ui.button :href="route('admin.mail-settings.edit')" variant="secondary" size="sm">
                                <x-ui.icon name="mail" class="w-4 h-4" /> {{ __('settings.mail_open_setup') }}
                            </x-ui.button>
                        </div>
                    @endif
                </section>
            </div>

            {{-- ── About the ustaz ─────────────────────────────────────────────── --}}
            <div x-show="tab === 'about'" x-cloak role="tabpanel" class="divide-y divide-line">
                <section class="{{ $section }}">
                    <div>
                        <h2 class="font-bold text-ink">{{ __('settings.about_heading') }}</h2>
                        <p class="text-xs text-muted mt-1 leading-relaxed">{{ __('settings.about_hint') }}</p>
                    </div>
                    <form method="POST" action="{{ route('admin.settings.about') }}" enctype="multipart/form-data">
                        @csrf @method('PUT')
                        <div class="space-y-5">
                            <div class="flex items-center gap-4">
                                @if ($about['about_photo'])
                                    <img src="{{ \Illuminate\Support\Facades\Storage::disk(config('filesystems.uploads_disk'))->url($about['about_photo']) }}" alt="{{ __('settings.current_photo') }}"
                                         class="size-20 rounded-2xl object-cover border border-line shrink-0">
                                @else
                                    <span class="size-20 rounded-2xl border border-dashed border-line grid place-items-center text-muted shrink-0"><x-ui.icon name="profile" class="w-7 h-7" /></span>
                                @endif
                                <x-ui.field :label="__('settings.about_photo')" name="about_photo" class="flex-1 min-w-0">
                                    <input type="file" name="about_photo" accept="image/png,image/jpeg,image/webp"
                                           class="w-full text-sm text-ink file:me-3 file:rounded-lg file:border-0 file:bg-brand-tint file:text-brand-strong file:px-3 file:py-1.5 file:text-sm file:font-semibold">
                                </x-ui.field>
                            </div>
                            <x-ui.field :label="__('settings.about_bio')" name="about_bio" :hint="__('settings.about_bio_hint')">
                                <x-ui.rich-editor name="about_bio" :label="__('settings.about_bio')"
                                                  :value="\App\Support\RichText::toHtml(old('about_bio', $about['about_bio']))"
                                                  :placeholder="__('settings.about_bio_placeholder')" />
                            </x-ui.field>
                        </div>
                        <div class="{{ $footer }}"><x-ui.button type="submit">{{ __('settings.save') }}</x-ui.button></div>
                    </form>
                </section>
            </div>

            {{-- ── Social links + developer credit ─────────────────────────────── --}}
            <div x-show="tab === 'social'" x-cloak role="tabpanel" class="divide-y divide-line">
                <section class="{{ $section }}">
                    <div>
                        <h2 class="font-bold text-ink">{{ __('settings.social_links') }}</h2>
                        <p class="text-xs text-muted mt-1 leading-relaxed">{{ __('settings.social_links_hint') }}</p>
                    </div>
                    <form method="POST" action="{{ route('admin.settings.general') }}">
                        @csrf @method('PUT')
                        <div class="grid sm:grid-cols-2 gap-4">
                            <x-ui.field :label="__('settings.facebook_page_url')" name="facebook_page_url">
                                <x-ui.input name="facebook_page_url" value="{{ old('facebook_page_url', $general['facebook_page_url']) }}" placeholder="https://facebook.com/…" dir="ltr" />
                            </x-ui.field>
                            <x-ui.field :label="__('settings.facebook_group_url')" name="facebook_group_url">
                                <x-ui.input name="facebook_group_url" value="{{ old('facebook_group_url', $general['facebook_group_url']) }}" placeholder="https://facebook.com/groups/…" dir="ltr" />
                            </x-ui.field>
                            <x-ui.field :label="__('settings.telegram_url')" name="telegram_url">
                                <x-ui.input name="telegram_url" value="{{ old('telegram_url', $general['telegram_url']) }}" placeholder="https://t.me/…" dir="ltr" />
                            </x-ui.field>
                            <x-ui.field :label="__('settings.whatsapp_url')" name="whatsapp_url">
                                <x-ui.input name="whatsapp_url" value="{{ old('whatsapp_url', $general['whatsapp_url']) }}" placeholder="https://wa.me/8801XXXXXXXXX" dir="ltr" />
                            </x-ui.field>
                        </div>
                        <div class="{{ $footer }}"><x-ui.button type="submit">{{ __('settings.save') }}</x-ui.button></div>
                    </form>
                </section>

                <section class="{{ $section }}">
                    <div>
                        <h2 class="font-bold text-ink">{{ __('settings.dev_credit') }}</h2>
                        <p class="text-xs text-muted mt-1 leading-relaxed">{{ __('settings.dev_credit_hint') }}</p>
                    </div>
                    <form method="POST" action="{{ route('admin.settings.general') }}">
                        @csrf @method('PUT')
                        <div class="grid sm:grid-cols-2 gap-4">
                            <x-ui.field :label="__('settings.dev_name_bn')" name="dev_name_bn">
                                <x-ui.input name="dev_name_bn" value="{{ old('dev_name_bn', $general['dev_name_bn']) }}" maxlength="100" />
                            </x-ui.field>
                            <x-ui.field :label="__('settings.dev_name_en')" name="dev_name_en">
                                <x-ui.input name="dev_name_en" value="{{ old('dev_name_en', $general['dev_name_en']) }}" maxlength="100" dir="ltr" />
                            </x-ui.field>
                            <x-ui.field :label="__('settings.dev_whatsapp_url')" name="dev_whatsapp_url">
                                <x-ui.input name="dev_whatsapp_url" value="{{ old('dev_whatsapp_url', $general['dev_whatsapp_url']) }}" placeholder="https://wa.me/8801XXXXXXXXX" dir="ltr" />
                            </x-ui.field>
                            <x-ui.field :label="__('settings.dev_linkedin_url')" name="dev_linkedin_url">
                                <x-ui.input name="dev_linkedin_url" value="{{ old('dev_linkedin_url', $general['dev_linkedin_url']) }}" placeholder="https://www.linkedin.com/in/…" dir="ltr" />
                            </x-ui.field>
                        </div>
                        <div class="{{ $footer }}"><x-ui.button type="submit">{{ __('settings.save') }}</x-ui.button></div>
                    </form>
                </section>
            </div>

            {{-- ── Zakat ───────────────────────────────────────────────────────── --}}
            <div x-show="tab === 'zakat'" x-cloak role="tabpanel" class="divide-y divide-line">
                <section class="{{ $section }}">
                    <div>
                        <h2 class="font-bold text-ink">{{ __('settings.zakat') }}</h2>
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
                    <form method="POST" action="{{ route('admin.settings.zakat') }}"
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
                                            <thead><tr class="text-xs text-muted"><th class="text-start font-semibold py-1">{{ __('zakat.karat') }}</th><th class="text-end font-semibold">{{ __('zakat.gold_per_vori') }}</th><th class="text-end font-semibold">{{ __('zakat.silver_per_vori') }}</th></tr></thead>
                                            <tbody class="divide-y divide-line">
                                                @foreach ($karats as $k)
                                                    <tr><td class="py-1.5 text-ink">{{ __('zakat.karat_'.$k) }}</td><td class="text-end">{{ $zakat['currency_label'] }} {{ $bdt($Z::perVori($metalTable['gold'][$k])) }}</td><td class="text-end">{{ $zakat['currency_label'] }} {{ $bdt($Z::perVori($metalTable['silver'][$k])) }}</td></tr>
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
                                <x-ui.field :label="__('settings.nisab_basis')" name="nisab_basis">
                                    <x-ui.select name="nisab_basis">
                                        <option value="silver" @selected($zakat['nisab_basis'] === 'silver')>{{ __('settings.basis_silver') }}</option>
                                        <option value="gold" @selected($zakat['nisab_basis'] === 'gold')>{{ __('settings.basis_gold') }}</option>
                                    </x-ui.select>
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
                    <form id="metal-sync-form" method="POST" action="{{ route('admin.settings.zakat.sync') }}" class="hidden">@csrf</form>
                </section>
            </div>

            {{-- ── Calendar & prayer times ─────────────────────────────────────── --}}
            {{-- ── Search engines ──────────────────────────────────────────────── --}}
            <div x-show="tab === 'search'" x-cloak role="tabpanel" class="divide-y divide-line">
                <section class="{{ $section }}">
                    <div>
                        <h2 class="font-bold text-ink">{{ __('settings.search_heading') }}</h2>
                        <p class="text-xs text-muted mt-1 leading-relaxed">{{ __('settings.search_hint') }}</p>
                    </div>
                    <form method="POST" action="{{ route('admin.settings.general') }}">
                        @csrf @method('PUT')
                        <div class="space-y-4">
                            <x-ui.field :label="__('settings.google_verification')" name="google_site_verification" :hint="__('settings.google_verification_hint')">
                                <x-ui.input name="google_site_verification" value="{{ old('google_site_verification', $general['google_site_verification']) }}" dir="ltr" placeholder="AbC123…" />
                            </x-ui.field>
                            <x-ui.field :label="__('settings.bing_verification')" name="bing_site_verification" :hint="__('settings.bing_verification_hint')">
                                <x-ui.input name="bing_site_verification" value="{{ old('bing_site_verification', $general['bing_site_verification']) }}" dir="ltr" />
                            </x-ui.field>
                            <p class="text-xs text-muted">{{ __('settings.sitemap_line') }} <code dir="ltr" class="text-ink">{{ route('sitemap') }}</code></p>
                        </div>
                        <div class="{{ $footer }}"><x-ui.button type="submit">{{ __('settings.save') }}</x-ui.button></div>
                    </form>
                </section>
            </div>

            <div x-show="tab === 'calendar'" x-cloak role="tabpanel" class="divide-y divide-line">
                <section class="{{ $section }}">
                    <div>
                        <h2 class="font-bold text-ink">{{ __('settings.tab_calendar') }}</h2>
                        <p class="text-xs text-muted mt-1 leading-relaxed">{{ __('settings.location_hint') }}</p>
                    </div>
                    <form method="POST" action="{{ route('admin.settings.calendar') }}">
                        @csrf @method('PUT')
                        <div class="space-y-5">
                            <fieldset class="space-y-4">
                                <legend class="text-sm font-semibold text-ink mb-3">{{ __('settings.location') }}</legend>
                                <div class="grid sm:grid-cols-2 gap-4">
                                    <x-ui.field :label="__('settings.latitude')" name="calendar_latitude" :required="true">
                                        <x-ui.input type="number" step="0.0001" name="calendar_latitude" value="{{ old('calendar_latitude', $calendar['calendar_latitude']) }}" required />
                                    </x-ui.field>
                                    <x-ui.field :label="__('settings.longitude')" name="calendar_longitude" :required="true">
                                        <x-ui.input type="number" step="0.0001" name="calendar_longitude" value="{{ old('calendar_longitude', $calendar['calendar_longitude']) }}" required />
                                    </x-ui.field>
                                    <x-ui.field :label="__('settings.location_label')" name="calendar_location_label" :hint="__('settings.location_label_hint')">
                                        <x-ui.input name="calendar_location_label" value="{{ old('calendar_location_label', $calendar['calendar_location_label'] ?? '') }}" maxlength="100" />
                                    </x-ui.field>
                                    <x-ui.field :label="__('settings.timezone')" name="calendar_timezone" :required="true">
                                        <x-ui.input name="calendar_timezone" value="{{ old('calendar_timezone', $calendar['calendar_timezone']) }}" required dir="ltr" />
                                    </x-ui.field>
                                </div>
                            </fieldset>

                            <fieldset class="space-y-4 border-t border-line pt-5">
                                <legend class="sr-only">{{ __('settings.prayer_times') }}</legend>
                                <p class="text-sm font-semibold text-ink">{{ __('settings.prayer_times') }}</p>
                                <div class="grid sm:grid-cols-3 gap-4">
                                    <x-ui.field :label="__('settings.fajr_angle')" name="prayer_fajr_angle" :required="true">
                                        <x-ui.input type="number" step="0.1" name="prayer_fajr_angle" value="{{ old('prayer_fajr_angle', $calendar['prayer_fajr_angle']) }}" required />
                                    </x-ui.field>
                                    <x-ui.field :label="__('settings.isha_angle')" name="prayer_isha_angle" :required="true">
                                        <x-ui.input type="number" step="0.1" name="prayer_isha_angle" value="{{ old('prayer_isha_angle', $calendar['prayer_isha_angle']) }}" required />
                                    </x-ui.field>
                                    <x-ui.field :label="__('settings.asr_method')" name="prayer_asr_factor" :required="true">
                                        <x-ui.select name="prayer_asr_factor">
                                            <option value="2" @selected((int) old('prayer_asr_factor', $calendar['prayer_asr_factor']) === 2)>{{ __('settings.asr_hanafi') }}</option>
                                            <option value="1" @selected((int) old('prayer_asr_factor', $calendar['prayer_asr_factor']) === 1)>{{ __('settings.asr_shafii') }}</option>
                                        </x-ui.select>
                                    </x-ui.field>
                                </div>
                                <p class="text-xs text-muted">{{ __('settings.prayer_hint') }}</p>
                            </fieldset>

                            <fieldset class="border-t border-line pt-5">
                                <legend class="sr-only">{{ __('settings.hijri_offset') }}</legend>
                                <x-ui.field :label="__('settings.hijri_offset')" name="hijri_offset_days" :hint="__('settings.hijri_offset_hint')" :required="true" class="max-w-xs">
                                    <x-ui.select name="hijri_offset_days">
                                        @foreach (['-1' => '−১', '0' => '০', '1' => '+১'] as $v => $label)
                                            <option value="{{ $v }}" @selected((string) old('hijri_offset_days', $calendar['hijri_offset_days']) === (string) $v)>{{ $en ? strtr($label, ['১' => '1', '০' => '0']) : $label }}</option>
                                        @endforeach
                                    </x-ui.select>
                                </x-ui.field>
                            </fieldset>
                        </div>
                        <div class="{{ $footer }}"><x-ui.button type="submit">{{ __('settings.save') }}</x-ui.button></div>
                    </form>
                </section>
            </div>
        </x-ui.card>
    </div>
</x-layout.admin>
