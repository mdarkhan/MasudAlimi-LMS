{{-- The printed A4 statement (owner 2026-12-09). Teleported to <body> and shown ONLY when printing (Print button or
     Ctrl/⌘+P), so the paper gets a clean one-page statement instead of the web page. It reads the same Alpine state as the
     live result, so the figures are exactly what the visitor sees. Paper is always light: fixed colours, not theme tokens.
     Nothing here is sent or stored. --}}
@php
    $calendar = app(\App\Services\Calendar\CalendarService::class);
    $h = $calendar->hijri();
    $today = now();
    $printDate = $en ? $today->format('j F Y') : bn($today->locale('bn')->isoFormat('D MMMM YYYY'));
    $printHijri = $en ? $h['day'].' '.$h['month_name_en'].' '.$h['year'].' AH' : bn($h['day']).' '.$h['month_name'].' '.bn($h['year']).' হিজরি';
    $sellVori = [];
    foreach (['gold', 'silver'] as $m) {
        $sellVori[$m] = $marketPerGram[$m] > 0 ? $money(round($marketPerGram[$m] * $factor * $vori), 0) : null;
    }
@endphp

@push('head')
    <style>
        #zakat-sheet { display: none; }
        @media print {
            @page { size: A4 portrait; margin: 0; }
            html, body { background: #fff !important; margin: 0 !important; padding: 0 !important; min-height: 0 !important; height: auto !important; }
            body > :not(#zakat-sheet) { display: none !important; }
            #zakat-sheet { display: block !important; }
        }
        #zakat-sheet { width: 210mm; min-height: 296.5mm; box-sizing: border-box; position: relative; color: #1F2A26; background: #fff;
            font-size: 10pt; line-height: 1.45; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        #zakat-sheet .zp-band { position: relative; height: 40mm; overflow: hidden; color: #fff;
            background: linear-gradient(120deg, #0B573F 0%, #0F6B4F 55%, #13805E 100%); }
        #zakat-sheet .zp-band > svg.zp-pattern { position: absolute; inset: 0; width: 100%; height: 100%; }
        #zakat-sheet .zp-band-in { position: relative; display: flex; align-items: center; gap: 6mm; height: 100%; padding: 0 14mm; }
        #zakat-sheet .zp-badge { width: 17mm; height: 17mm; flex: none; border-radius: 4.5mm; display: grid; place-items: center;
            background: rgba(255,255,255,.14); border: .3mm solid rgba(255,255,255,.35); }
        #zakat-sheet .zp-site { font-size: 9pt; letter-spacing: .02em; opacity: .9; font-weight: 600; }
        #zakat-sheet .zp-title { font-size: 21pt; font-weight: 900; line-height: 1.15; margin: .6mm 0 1.4mm; }
        #zakat-sheet .zp-ayah { font-family: 'Amiri Quran', 'Scheherazade New', 'Geeza Pro', 'Traditional Arabic', serif; font-size: 13pt; line-height: 1.5; direction: rtl; color: #F6E3A8; }
        #zakat-sheet .zp-ayah-m { font-size: 8.2pt; opacity: .88; }
        #zakat-sheet .zp-art { margin-inline-start: auto; width: 38mm; height: 36mm; flex: none; }
        #zakat-sheet .zp-gild { height: 1.4mm; background: linear-gradient(90deg, #9A6B12, #E7BE4F 30%, #FFF0B8 50%, #E7BE4F 70%, #9A6B12); }
        #zakat-sheet .zp-body { padding: 5mm 14mm calc(19mm / var(--zp-zoom, 1)); box-sizing: border-box; display: flex; flex-direction: column; }
        /* fitSheet() (zakat.blade.php) zooms the body so it fills the page: a short statement grows (up to 125%), a very
           long one shrinks; any space left goes above the warning, which then sits just over the footer. */
        #zakat-sheet .zp-body.zp-fit { zoom: var(--zp-zoom, 1); width: calc(210mm / var(--zp-zoom, 1)); }
        #zakat-sheet .zp-name { display: flex; align-items: baseline; gap: 2.5mm; margin-bottom: 2.5mm; padding: 1.4mm 3mm;
            border-radius: 2.5mm; background: #F4F8F5; border: .25mm solid #DCE3DE; border-inline-start: 1.4mm solid #B98B2E; }
        #zakat-sheet .zp-name .k { font-size: 8.4pt; color: #3B4842; font-weight: 700; white-space: nowrap; }
        #zakat-sheet .zp-name .n { font-size: 11.5pt; font-weight: 900; color: #0B573F; line-height: 1.25; overflow-wrap: anywhere; }
        /* Four equal cells (owner): the text wraps inside its own cell, nothing sizes to its content. */
        #zakat-sheet .zp-meta { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); border: .25mm solid #DCE3DE; border-radius: 2.5mm; overflow: hidden; }
        #zakat-sheet .zp-meta { --zp-mx: calc(2mm / max(1, var(--zp-zoom, 1))); }
        #zakat-sheet .zp-meta > div { padding: 2.2mm var(--zp-mx) 2.4mm; border-inline-start: .25mm solid #DCE3DE; line-height: 1.4; }
        #zakat-sheet .zp-meta > div:first-child { border-inline-start: 0; }
        /* Each cell's heading is a tinted strip, so the four headings read as headings. Weights and sizes match the
           asset group headings and lines below (owner 2026-12-21: the cells looked heavy and crowded). */
        #zakat-sheet .zp-meta .zp-k { margin: -2.2mm calc(-1 * var(--zp-mx)) 1.5mm; padding: 1.1mm var(--zp-mx); background: #EEF5F1; color: #0B573F;
            font-weight: 700; font-size: calc(8.9pt / max(1, var(--zp-zoom, 1))); border-bottom: .25mm solid #DCE3DE; white-space: nowrap; }
        /* When the body is zoomed UP to fill the page, these stay at their own size, so the Nisab cell keeps to three lines. */
        #zakat-sheet .zp-meta .zp-v { font-size: calc(9.8pt / max(1, var(--zp-zoom, 1))); font-weight: 700; }
        #zakat-sheet .zp-meta .zp-s { font-size: calc(8.8pt / max(1, var(--zp-zoom, 1))); font-weight: 400; margin-top: .4mm; }
        #zakat-sheet .zp-meta .zp-pr { display: flex; justify-content: space-between; gap: 2mm; font-size: calc(9.3pt / max(1, var(--zp-zoom, 1))); }
        #zakat-sheet .zp-meta .zp-pr + .zp-pr { margin-top: .5mm; }
        #zakat-sheet .zp-meta .zp-pr b { font-weight: 700; white-space: nowrap; font-variant-numeric: tabular-nums; }
        #zakat-sheet .zp-k { display: block; font-size: 8pt; color: #3B4842; font-weight: 600; }
        #zakat-sheet .zp-v { display: block; font-weight: 800; font-size: 10pt; color: #1F2A26; }
        /* Second lines under a value (Hijri date, rate, Nisab measure): dark ink so they print clearly. */
        #zakat-sheet .zp-s { display: block; font-size: 8.4pt; color: #1F2A26; font-weight: 600; }
        /* Debts | summary on the first row; signature box | payable box on the second, so those two always share one
           height and line up top and bottom. Without the signature box the payable box spans the row. */
        #zakat-sheet .zp-cols { display: grid; grid-template-columns: 1fr 1fr; column-gap: 6mm; row-gap: 4mm; margin-top: 5mm; align-items: stretch; }
        #zakat-sheet .zp-wide { grid-column: 1 / -1; }
        #zakat-sheet .zp-assets { margin-top: 5mm; }
        /* Assets and debts each sit in a light frame, like the summary (owner 2026-12-21), so each section reads as one. */
        #zakat-sheet .zp-box { border: .25mm solid #DCE3DE; border-radius: 2.5mm; padding: 2.5mm 3.2mm 3mm; }
        #zakat-sheet .zp-flow { column-count: 2; column-gap: 6mm; }
        #zakat-sheet .zp-g { break-inside: avoid; margin-bottom: 2mm; }
        #zakat-sheet .zp-g .h { display: flex; justify-content: space-between; gap: 2mm; background: #EEF5F1; color: #0B573F; font-weight: 800; font-size: 8.9pt; padding: 1mm 2mm; border-radius: 1.2mm; }
        #zakat-sheet .zp-g .i { display: flex; justify-content: space-between; align-items: baseline; gap: 3mm; padding: .8mm 2mm; border-bottom: .2mm solid #E6ECE8; font-size: 9.3pt; line-height: 1.38; }
        #zakat-sheet .zp-g .i b, #zakat-sheet .zp-g .h span:last-child { white-space: nowrap; font-variant-numeric: tabular-nums; }
        #zakat-sheet .zp-g .i b { font-weight: 600; }
        #zakat-sheet .zp-grand { display: flex; justify-content: space-between; border-top: .45mm solid #0F6B4F; margin-top: 1mm; padding: 1.6mm 2mm 0; font-weight: 800; }
        #zakat-sheet h3 { font-size: 11.2pt; font-weight: 800; color: #0B573F; margin: 0 0 1.8mm; display: flex; align-items: center; gap: 2mm; }
        #zakat-sheet h3 .zp-num { width: 5.4mm; height: 5.4mm; border-radius: 50%; background: #0F6B4F; color: #fff; display: grid; place-items: center; font-size: 8pt; flex: none; }
        #zakat-sheet .zp-empty { color: #3B4842; font-style: italic; padding: 2mm; border: .25mm dashed #DCE3DE; border-radius: 2mm; }
        #zakat-sheet .zp-sum { border: .25mm solid #DCE3DE; border-radius: 2.5mm; padding: 2.5mm 3.2mm; }
        #zakat-sheet .zp-sum div.r { display: flex; justify-content: space-between; gap: 3mm; padding: .9mm 0; }
        #zakat-sheet .zp-sum div.r b { font-variant-numeric: tabular-nums; white-space: nowrap; }
        #zakat-sheet .zp-sum div.net { border-top: .3mm solid #DCE3DE; margin-top: .8mm; padding-top: 1.6mm; font-weight: 800; }
        #zakat-sheet .zp-ok { color: #0F6B4F; font-weight: 800; }
        #zakat-sheet .zp-no { color: #3B4842; font-weight: 800; }
        #zakat-sheet .zp-rule { font-size: 8.4pt; color: #1F2A26; font-weight: 600; margin-top: .8mm; }
        #zakat-sheet .zp-due { border-radius: 3mm; padding: 3.6mm 3mm; text-align: center; color: #fff; display: flex; flex-direction: column; justify-content: center;
            background: linear-gradient(135deg, #0B573F, #13805E); position: relative; overflow: hidden; }
        #zakat-sheet .zp-due::after { content: ''; position: absolute; inset: 1.2mm; border: .3mm solid rgba(246,227,168,.55); border-radius: 2.2mm; pointer-events: none; }
        #zakat-sheet .zp-due .l { font-size: 9.6pt; font-weight: 700; color: #F6E3A8; }
        #zakat-sheet .zp-due .a { font-size: 22pt; font-weight: 900; line-height: 1.25; font-variant-numeric: tabular-nums; }
        #zakat-sheet .zp-due .s { font-size: 8.4pt; font-weight: 600; }
        /* The signature box (owner 2026-12-20; admin → যাকাত turns it on/off and sets its wording). It takes the payable
           box's height — the signature space grows to fill it, so it never adds height of its own. */
        #zakat-sheet .zp-sign { border: .3mm dashed #A9B8AF; border-radius: 3mm; padding: 2.4mm 3.6mm 2.6mm; display: flex; flex-direction: column; }
        #zakat-sheet .zp-sign .t { font-size: 9pt; font-weight: 800; color: #0B573F; }
        /* The space holds the ustaz's signature (over the label line) and the round date seal (over the date line,
           slightly tilted and overlapping it, like a real stamp) — owner 2026-12-21. */
        #zakat-sheet .zp-sign .space { flex: 1; min-height: 17mm; display: grid; grid-template-columns: 1.6fr 1fr; gap: 6mm; align-items: end; }
        #zakat-sheet .zp-sig { display: flex; justify-content: center; align-items: flex-end; height: 100%; min-height: 15mm; }
        #zakat-sheet .zp-sig img { display: block; max-width: 92%; max-height: 16mm; object-fit: contain; margin-bottom: -2.2mm; mix-blend-mode: multiply; }
        #zakat-sheet .zp-stamp { display: flex; justify-content: center; align-items: flex-end; }
        #zakat-sheet .zp-stamp svg { display: block; width: 21mm; height: 21mm; margin-bottom: -4.5mm; transform: rotate(-9deg); opacity: .9; position: relative; z-index: 1; }
        #zakat-sheet .zp-sign .lines { display: grid; grid-template-columns: 1.6fr 1fr; gap: 6mm; }
        #zakat-sheet .zp-sign .lines span { display: block; border-top: .3mm solid #3B4842; padding-top: 1mm; font-size: 8.4pt; color: #1F2A26; font-weight: 600; }
        #zakat-sheet .zp-tail { margin-top: auto; padding-top: 5mm; }
        #zakat-sheet .zp-warn { border: .3mm solid #F3A6B4; border-inline-start: 1.6mm solid #E11D48; background: #FFF1F3; border-radius: 2.5mm; padding: 2.6mm 3.4mm; }
        #zakat-sheet .zp-warn b { color: #BE123C; font-size: 10pt; }
        #zakat-sheet .zp-warn p { margin: .6mm 0 0; font-size: 8.6pt; color: #4C0519; line-height: 1.5; }
        #zakat-sheet .zp-foot { position: absolute; left: 0; right: 0; bottom: 0; padding: 0 14mm 7mm; }
        #zakat-sheet .zp-foot .line { height: .5mm; background: linear-gradient(90deg, #0F6B4F, #E7BE4F 50%, #0F6B4F); margin-bottom: 2.6mm; }
        #zakat-sheet .zp-foot .row { display: flex; align-items: center; justify-content: space-between; gap: 4mm; font-size: 8.4pt; color: #3B4842; }
        #zakat-sheet .zp-foot .brand { display: flex; align-items: center; gap: 2mm; color: #0B573F; font-weight: 800; font-size: 10.5pt; }
        #zakat-sheet .zp-foot .brand svg { width: 6.5mm; height: 6.5mm; }
        #zakat-sheet .zp-foot .brand img { height: 7.5mm; width: auto; }
    </style>
@endpush

<template x-teleport="body">
    <div id="zakat-sheet" aria-hidden="true">
        <div class="zp-band">
            <svg class="zp-pattern" aria-hidden="true">
                <defs>
                    <pattern id="zp-stars" width="56" height="56" patternUnits="userSpaceOnUse">
                        <g fill="none" stroke="#fff" stroke-opacity=".09" stroke-width="1.1">
                            <rect x="16" y="16" width="24" height="24"/>
                            <rect x="16" y="16" width="24" height="24" transform="rotate(45 28 28)"/>
                            <circle cx="28" cy="28" r="5"/>
                            <path d="M0 0l12 12M56 0L44 12M0 56l12-12M56 56L44 44"/>
                        </g>
                    </pattern>
                    <radialGradient id="zp-glow" cx="85%" cy="40%" r="55%"><stop offset="0" stop-color="#E7BE4F" stop-opacity=".28"/><stop offset="1" stop-color="#E7BE4F" stop-opacity="0"/></radialGradient>
                </defs>
                <rect width="100%" height="100%" fill="url(#zp-stars)"/>
                <rect width="100%" height="100%" fill="url(#zp-glow)"/>
            </svg>
            <div class="zp-band-in">
                <span class="zp-badge">
                    <svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="#fff" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="4.5" y="2.5" width="15" height="19" rx="2.6"/>
                        <rect x="7.3" y="5.3" width="9.4" height="4" rx="1" fill="#fff" fill-opacity=".22"/>
                        <g fill="#fff" stroke="none">
                            <circle cx="8.6" cy="12.9" r="1"/><circle cx="12" cy="12.9" r="1"/><circle cx="15.4" cy="12.9" r="1"/>
                            <circle cx="8.6" cy="16.1" r="1"/><circle cx="12" cy="16.1" r="1"/>
                            <circle cx="8.6" cy="19.1" r=".95"/><circle cx="12" cy="19.1" r=".95"/>
                            <rect x="14.45" y="15.1" width="1.9" height="5" rx=".95"/>
                        </g>
                    </svg>
                </span>
                <div style="min-width:0">
                    <div class="zp-site">মাসউদ আলিমী · {{ __('zakat.heading') }}</div>
                    <div class="zp-title">{{ __('zakat.p_title') }}</div>
                    <div class="zp-ayah" lang="ar">وَأَقِيمُوا الصَّلَاةَ وَآتُوا الزَّكَاةَ</div>
                    <div class="zp-ayah-m">{{ __('zakat.p_verse_meaning') }}</div>
                </div>
                {{-- Artwork: crescent and star over a stack of gold coins --}}
                <svg class="zp-art" viewBox="0 0 120 112" aria-hidden="true">
                    <defs>
                        <linearGradient id="zp-g-side" x1="0" x2="1"><stop offset="0" stop-color="#8A5D0C"/><stop offset=".5" stop-color="#D9A93A"/><stop offset="1" stop-color="#7A520A"/></linearGradient>
                        <radialGradient id="zp-g-top" cx="40%" cy="35%" r="70%"><stop offset="0" stop-color="#FFF4C2"/><stop offset=".55" stop-color="#E7BE4F"/><stop offset="1" stop-color="#A9771A"/></radialGradient>
                        <linearGradient id="zp-moon" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FFF4C2"/><stop offset="1" stop-color="#E7BE4F"/></linearGradient>
                    </defs>
                    <path d="M44 6a24 24 0 1 0 20 38A20 20 0 1 1 44 6z" fill="url(#zp-moon)" opacity=".95"/>
                    <path d="M70 12l2.2 5 5.3.6-4 3.6 1.1 5.2-4.6-2.7-4.6 2.7 1.1-5.2-4-3.6 5.3-.6z" fill="#FFF4C2"/>
                    <g>
                        @foreach ([[78, 96], [78, 87], [78, 78], [78, 69], [44, 98], [44, 89]] as [$cx, $cy])
                            <ellipse cx="{{ $cx }}" cy="{{ $cy + 3.5 }}" rx="22" ry="7" fill="url(#zp-g-side)"/>
                            <rect x="{{ $cx - 22 }}" y="{{ $cy }}" width="44" height="3.5" fill="url(#zp-g-side)"/>
                            <ellipse cx="{{ $cx }}" cy="{{ $cy }}" rx="22" ry="7" fill="url(#zp-g-top)" stroke="#9A6B12" stroke-width=".6"/>
                        @endforeach
                        <ellipse cx="78" cy="69" rx="14" ry="4.2" fill="none" stroke="#9A6B12" stroke-opacity=".5" stroke-dasharray="1.5 1.8"/>
                        <ellipse cx="44" cy="89" rx="14" ry="4.2" fill="none" stroke="#9A6B12" stroke-opacity=".5" stroke-dasharray="1.5 1.8"/>
                    </g>
                </svg>
            </div>
        </div>
        <div class="zp-gild"></div>

        <div class="zp-body zp-fit">
            @if ($printOpts['name'])
            <template x-if="printName.trim() !== ''">
                <div class="zp-name"><span class="k">{{ __('zakat.p_name') }}</span><span class="n" x-text="printName.trim()"></span></div>
            </template>
            @endif
            <div class="zp-meta">
                <div><span class="zp-k">{{ __('zakat.p_date') }}</span><span class="zp-v">{{ $printDate }}</span><span class="zp-s">{{ $printHijri }}</span></div>
                {{-- The Zakat day from the card on the page (Hijri day + month, every year); "Hijri year" when none is picked. --}}
                <div><span class="zp-k" x-text="printDay ? @js(__('zakat.p_zakat_day')) : @js(__('zakat.p_year'))"></span>
                    <span class="zp-v" x-text="printDay ? printDay.day : @js(__('zakat.p_year_hijri'))"></span>
                    <span class="zp-s" x-show="printDay" x-text="printDay ? @js(__('zakat.p_zakat_day_next')) + ' ' + printDay.next.replace(/ (হিজরি|AH)$/, '') : ''"></span>
                    <span class="zp-s">{{ __('zakat.p_rate') }}</span></div>
                <div><span class="zp-k">{{ __('zakat.p_nisab_basis') }}</span><span class="zp-v" x-text="printOption()"></span><span class="zp-s" x-text="nisabLabel().replace(/^(নিসাব|Nisab):\s*/, '')"></span></div>
                <div><span class="zp-k">{{ __('zakat.p_prices') }}</span>
                    @foreach (['gold', 'silver'] as $m)
                        @if ($sellVori[$m])<span class="zp-pr"><span>{{ $metalName[$m] }}</span><b>{{ $sellVori[$m] }}</b></span>@endif
                    @endforeach
                    @if (! $sellVori['gold'] && ! $sellVori['silver'])<span class="zp-v">—</span>@endif
                </div>
            </div>

            {{-- Assets: full width in two flowing columns (fits one A4 page even with every line filled); each
                 group heading carries its own subtotal. --}}
            <section class="zp-assets zp-box">
                <h3><span class="zp-num">{{ bn(1) }}</span>{{ __('zakat.p_assets') }}</h3>
                <template x-if="printGroups().length === 0"><div class="zp-empty">{{ __('zakat.p_no_assets') }}</div></template>
                <template x-if="printGroups().length > 0">
                    <div>
                        <div class="zp-flow">
                            <template x-for="g in printGroups()" :key="g.key">
                                <div class="zp-g">
                                    <div class="h"><span x-text="g.label"></span><span x-text="cur(g.total)"></span></div>
                                    <template x-for="r in g.rows" :key="r.key">
                                        <div class="i"><span x-text="r.label"></span><b x-text="cur(r.amount)"></b></div>
                                    </template>
                                </div>
                            </template>
                        </div>
                        <div class="zp-grand"><span>{{ __('zakat.total_assets') }}</span><span x-text="cur(gross)"></span></div>
                    </div>
                </template>
            </section>

            <div class="zp-cols">
                <section class="zp-box">
                    <h3><span class="zp-num">{{ bn(2) }}</span>{{ __('zakat.p_debts') }}</h3>
                    <template x-if="printDebts().length === 0"><div class="zp-empty">{{ __('zakat.p_no_debts') }}</div></template>
                    <template x-if="printDebts().length > 0">
                        <div class="zp-g" style="margin:0">
                            <template x-for="r in printDebts()" :key="r.key">
                                <div class="i"><span x-text="r.label"></span><b x-text="cur(r.amount)"></b></div>
                            </template>
                            <div class="zp-grand"><span>{{ __('zakat.deductible') }}</span><span x-text="cur(deductible)"></span></div>
                        </div>
                    </template>
                </section>

                <div class="zp-sum">
                    <h3 style="margin-bottom:1mm"><span class="zp-num">{{ bn(3) }}</span>{{ __('zakat.p_summary') }}</h3>
                    <div class="r"><span>{{ __('zakat.total_assets') }}</span><b x-text="cur(gross)"></b></div>
                    <div class="r"><span>{{ __('zakat.deductible') }}</span><b x-text="'− ' + cur(deductible)"></b></div>
                    <div class="r net"><span>{{ __('zakat.net') }}</span><b x-text="cur(net)"></b></div>
                    <div class="r"><span x-text="nisabLabel()"></span><b x-text="nisab === null ? '—' : cur(nisab, 0)"></b></div>
                    <div class="r"><span>{{ __('zakat.p_status') }}</span><span :class="reached() ? 'zp-ok' : 'zp-no'" x-text="reached() ? @js(__('zakat.reached')) : @js(__('zakat.below'))"></span></div>
                    <template x-if="advance > 0">
                        <div>
                            <div class="r"><span>{{ __('zakat.zakat_amount') }}</span><b x-text="cur(zakat)"></b></div>
                            <div class="r"><span>{{ __('zakat.advance_used') }}</span><b x-text="'− ' + cur(advanceUsed)"></b></div>
                        </div>
                    </template>
                    <div class="zp-rule" x-show="gross > 0" x-text="ruleText()"></div>
                </div>

                @if ($printOpts['sign'])
                    <div class="zp-sign">
                        <div class="t">{{ $printOpts['signTitle'] }}</div>
                        <div class="space">
                            <div class="zp-sig">@if ($printOpts['signImage'])<img src="{{ $printOpts['signImage'] }}" alt="">@endif</div>
                            <div class="zp-stamp">@if ($printOpts['seal'])@include('public._zakat_seal', ['alpine' => true, 'sealDay' => '', 'sealYear' => ''])@endif</div>
                        </div>
                        <div class="lines"><span>{{ $printOpts['signLabel'] }}</span><span>{{ __('zakat.p_sign_date') }}</span></div>
                    </div>
                @endif

                <div class="zp-due{{ $printOpts['sign'] ? '' : ' zp-wide' }}">
                    <div class="l">{{ __('zakat.p_due') }}</div>
                    <div class="a" x-text="cur(due)"></div>
                    <div class="s" x-text="rateLine()"></div>
                    <div class="s" x-show="advanceLeft > 0" x-text="advanceLeftText()" style="margin-top:.8mm"></div>
                </div>
            </div>

            <div class="zp-tail">
                <div class="zp-warn">
                    <b>⚠ {{ __('zakat.warning_title') }}</b>
                    <p>{{ __('zakat.warning_body') }}</p>
                </div>
            </div>
        </div>

        <div class="zp-foot">
            <div class="line"></div>
            <div class="row">
                <span class="brand"><x-ui.site-logo /> মাসউদ আলিমী</span>
                <span>{{ preg_replace('#^https?://#', '', route('zakat.index')) }}</span>
                <span>{{ __('zakat.p_printed') }}: <span x-text="printedAt"></span></span>
            </div>
        </div>
    </div>
</template>
