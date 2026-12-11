@php
    $section = 'grid gap-4 lg:grid-cols-[15rem_1fr] lg:gap-8 py-6 first:pt-0 last:pb-0';
    $locale = app()->getLocale() === 'en' ? 'en' : 'bn';
    $chosenDesign = old('ui_design', $design);
    $chosenPalette = old('ui_palette', $palette);
    $chosenPublic = old('ui_palette_public', $publicPalette);
    $swatches = collect($palettes)->map(fn ($p) => $p['swatch'])->all();
@endphp

@include('quran._font')

<x-layout.admin :title="__('appearance.heading')" :heading="__('appearance.heading')">
    {{-- Picking a PANEL palette re-points <html data-palette> at once, so this (panel) page previews it before
         saving. The PUBLIC palette is previewed in a miniature home page instead. Leaving without saving needs no
         undo: the stored choice is what every next page uses. --}}
    <div class="max-w-5xl space-y-6"
         x-data="{ design: @js($chosenDesign), palette: @js($chosenPalette), publicPalette: @js($chosenPublic), swatches: @js($swatches) }"
         x-init="$watch('palette', p => document.documentElement.dataset.palette = p)">
        <p class="text-sm text-muted">{{ __('appearance.intro') }}</p>

        <x-ui.card>
            <form method="POST" action="{{ route('admin.appearance.update') }}" class="divide-y divide-line">
                @csrf @method('PUT')

                {{-- Site logo collection (owner 2026-12-10): every logo in Appearance::LOGOS, each previewed as it stands in
                     the header — light page on the left, dark on the right — plus its app icon. --}}
                <div class="{{ $section }}">
                    <div>
                        <h2 class="font-bold text-ink">{{ __('appearance.logo_heading') }}</h2>
                        <p class="text-sm text-muted mt-1">{{ __('appearance.logo_hint') }}</p>
                        <p class="text-xs text-muted mt-2">{{ __('appearance.logo_count', ['count' => bn(count($logos))]) }}</p>
                    </div>
                    @php $chosenLogo = old('ui_logo', $logo); @endphp
                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach ($logos as $key => $l)
                            <label class="cursor-pointer rounded-2xl border-2 p-3 transition-colors has-[:checked]:border-brand has-[:checked]:bg-brand-tint/40 border-line hover:border-brand/40">
                                <input type="radio" name="ui_logo" value="{{ $key }}" @checked($chosenLogo === $key) class="sr-only">
                                <span class="grid grid-cols-2 overflow-hidden rounded-xl border border-line" aria-hidden="true">
                                    @foreach (['bg-[#f5f7f4] text-[#1f2a26]', 'bg-[#14181f] text-white'] as $face)
                                        <span class="flex flex-col items-center justify-center gap-2 py-4 {{ $face }}">
                                            @if ($l['svg'])
                                                <span class="grid place-items-center w-14 h-14 rounded-2xl bg-gradient-to-br from-[#14805f] to-[#0b3a2c] text-white shadow-sm">
                                                    <x-ui.logo-mark class="w-10 h-10" />
                                                </span>
                                            @else
                                                <img src="{{ asset('images/logos/'.$key.'/mark.webp') }}" alt="" class="h-14 w-auto">
                                            @endif
                                            <span class="text-sm font-black leading-none">মাসউদ আলিমী</span>
                                        </span>
                                    @endforeach
                                </span>
                                <span class="mt-3 flex items-center gap-3">
                                    <img src="{{ asset('images/logos/'.$key.'/icon-192.png') }}" alt="" class="w-10 h-10 rounded-xl shadow-sm ring-1 ring-line shrink-0" title="{{ __('appearance.logo_app_icon') }}">
                                    <span class="min-w-0">
                                        <span class="block text-sm font-semibold text-ink">{{ $l[$locale] }}</span>
                                        @if ($key === $logo)
                                            <span class="block text-[11px] font-semibold text-brand">{{ __('appearance.current') }}</span>
                                        @elseif ($loop->first)
                                            <span class="block text-[11px] text-muted">{{ __('appearance.default') }}</span>
                                        @endif
                                    </span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="{{ $section }}">
                    <div>
                        <h2 class="font-bold text-ink">{{ __('appearance.design_heading') }}</h2>
                        <p class="text-sm text-muted mt-1">{{ __('appearance.design_hint') }}</p>
                        <p class="text-xs text-muted mt-2">{{ __('appearance.preview_note') }}</p>
                    </div>
                    <div class="grid sm:grid-cols-2 gap-4">
                        @foreach ($designs as $key => $names)
                            <label class="group block cursor-pointer rounded-2xl border-2 p-3 transition-colors"
                                   :class="design === @js($key) ? 'border-brand bg-brand-tint/40' : 'border-line hover:border-brand/40'">
                                <input type="radio" name="ui_design" value="{{ $key }}" x-model="design" class="sr-only">

                                {{-- Miniature of the design, drawn in the brand colours so it follows the palette too. --}}
                                <div class="relative h-32 overflow-hidden rounded-xl bg-surface border border-line" aria-hidden="true">
                                    @if ($key === 'glass')
                                        <div class="absolute inset-y-0 left-0 w-16 bg-surface-raised/80 border-r border-line/70 p-2 space-y-1.5">
                                            @foreach (['from-orange-400 to-orange-600', 'from-sky-400 to-blue-600', 'from-amber-400 to-amber-600', 'from-teal-400 to-teal-600'] as $i => $tile)
                                                <div class="flex items-center gap-1 rounded-md {{ $i === 1 ? 'bg-brand-tint' : '' }} p-0.5">
                                                    <span class="size-3 rounded-[4px] bg-gradient-to-br {{ $tile }}"></span>
                                                    <span class="h-1 flex-1 rounded-full {{ $i === 1 ? 'bg-brand/60' : 'bg-ink/15' }}"></span>
                                                </div>
                                            @endforeach
                                        </div>
                                        <div class="absolute left-16 right-0 top-0 h-6 bg-card/70 backdrop-blur border-b border-line/60"></div>
                                        <div class="absolute left-[4.5rem] right-2 top-8 h-12 rounded-[0.9rem] bg-card shadow-[0_6px_18px_-8px_rgb(0_0_0/0.25)] p-2 space-y-1">
                                            <span class="block h-1.5 w-2/3 rounded-full bg-ink/20"></span>
                                            <span class="block h-1.5 w-1/3 rounded-full bg-ink/10"></span>
                                        </div>
                                        <span class="absolute left-[4.5rem] bottom-3 h-5 w-14 rounded-full bg-brand"></span>
                                        <span class="absolute right-3 bottom-2.5 h-6 w-20 rounded-full bg-card/80 border border-line/70 shadow-sm"></span>
                                    @else
                                        <div class="absolute inset-y-0 left-0 w-16 bg-surface-raised border-r border-line p-2 space-y-1.5">
                                            @foreach (range(0, 3) as $i)
                                                <div class="flex items-center gap-1 rounded {{ $i === 1 ? 'bg-brand-tint' : '' }} p-0.5">
                                                    <span class="size-3 rounded-sm border {{ $i === 1 ? 'border-brand' : 'border-ink/30' }}"></span>
                                                    <span class="h-1 flex-1 rounded-full {{ $i === 1 ? 'bg-brand/60' : 'bg-ink/15' }}"></span>
                                                </div>
                                            @endforeach
                                        </div>
                                        <div class="absolute left-16 right-0 top-0 h-6 bg-surface-raised border-b border-line"></div>
                                        <div class="absolute left-[4.5rem] right-2 top-8 h-12 rounded-lg bg-card border border-line p-2 space-y-1">
                                            <span class="block h-1.5 w-2/3 rounded-full bg-ink/20"></span>
                                            <span class="block h-1.5 w-1/3 rounded-full bg-ink/10"></span>
                                        </div>
                                        <span class="absolute left-[4.5rem] bottom-3 h-5 w-14 rounded-md bg-brand"></span>
                                        <span class="absolute right-2 bottom-2 h-6 w-24 rounded-lg bg-panel"></span>
                                    @endif
                                </div>

                                <div class="mt-3 flex items-center gap-2">
                                    <span class="grid size-5 place-items-center rounded-full border-2 transition-colors"
                                          :class="design === @js($key) ? 'border-brand bg-brand' : 'border-line'">
                                        <span class="size-1.5 rounded-full bg-white" x-show="design === @js($key)"></span>
                                    </span>
                                    <span class="font-bold text-ink">{{ $names[$locale] }}</span>
                                    @if ($key === $design)
                                        <x-ui.badge color="success">{{ __('appearance.current') }}</x-ui.badge>
                                    @elseif ($loop->first)
                                        <span class="text-xs text-muted">{{ __('appearance.default') }}</span>
                                    @endif
                                </div>
                                <p class="mt-1 text-xs text-muted leading-relaxed">{{ __('appearance.designs.'.$key) }}</p>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="{{ $section }}">
                    <div>
                        <h2 class="font-bold text-ink">{{ __('appearance.palette_heading') }}</h2>
                        <p class="text-sm text-muted mt-1">{{ __('appearance.palette_hint') }}</p>
                    </div>
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                        @foreach ($palettes as $key => $p)
                            <label class="cursor-pointer rounded-2xl border-2 p-2.5 text-center transition-colors"
                                   :class="palette === @js($key) ? 'border-ink/70' : 'border-line hover:border-ink/30'">
                                <input type="radio" name="ui_palette" value="{{ $key }}" x-model="palette" class="sr-only">
                                <span class="flex h-12 overflow-hidden rounded-xl" aria-hidden="true">
                                    <span class="flex-[3]" style="background: {{ $p['swatch'][0] }}"></span>
                                    <span class="flex-[2]" style="background: {{ $p['swatch'][1] }}"></span>
                                    <span class="flex-1" style="background: {{ $p['swatch'][2] }}"></span>
                                </span>
                                <span class="mt-2 block text-sm font-semibold text-ink">{{ $p[$locale] }}</span>
                                @if ($key === $palette)
                                    <span class="mt-0.5 block text-[11px] font-semibold text-brand">{{ __('appearance.current') }}</span>
                                @elseif ($loop->first)
                                    <span class="mt-0.5 block text-[11px] text-muted">{{ __('appearance.default') }}</span>
                                @endif
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="{{ $section }}">
                    <div>
                        <h2 class="font-bold text-ink">{{ __('appearance.public_palette_heading') }}</h2>
                        <p class="text-sm text-muted mt-1">{{ __('appearance.public_palette_hint') }}</p>

                        {{-- Miniature public home page in the chosen public colours (inline: this page wears the panel palette). --}}
                        <div class="mt-4 overflow-hidden rounded-xl border border-line bg-surface" aria-hidden="true">
                            <div class="flex items-center gap-1.5 border-b border-line bg-surface-raised px-2 py-1.5">
                                <span class="size-3.5 rounded" :style="`background: linear-gradient(135deg, ${swatches[publicPalette][0]}, ${swatches[publicPalette][1]})`"></span>
                                <span class="h-1.5 w-10 rounded-full bg-ink/20"></span>
                                <span class="ml-auto h-3 w-8 rounded-full" :style="`background: ${swatches[publicPalette][0]}`"></span>
                            </div>
                            <div class="p-2 space-y-1.5">
                                <div class="rounded-lg p-2 space-y-1" :style="`background: linear-gradient(135deg, ${swatches[publicPalette][1]}, ${swatches[publicPalette][0]})`">
                                    <span class="block h-1.5 w-1/2 rounded-full bg-white/80"></span>
                                    <span class="block h-1.5 w-1/3 rounded-full bg-white/50"></span>
                                </div>
                                <div class="flex gap-1.5">
                                    <span class="h-3 w-12 rounded-full" :style="`background: ${swatches[publicPalette][0]}`"></span>
                                    <span class="h-3 w-12 rounded-full border" :style="`border-color: ${swatches[publicPalette][0]}`"></span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 content-start">
                        @foreach ($palettes as $key => $p)
                            <label class="cursor-pointer rounded-2xl border-2 p-2.5 text-center transition-colors"
                                   :class="publicPalette === @js($key) ? 'border-ink/70' : 'border-line hover:border-ink/30'">
                                <input type="radio" name="ui_palette_public" value="{{ $key }}" x-model="publicPalette" class="sr-only">
                                <span class="flex h-12 overflow-hidden rounded-xl" aria-hidden="true">
                                    <span class="flex-[3]" style="background: {{ $p['swatch'][0] }}"></span>
                                    <span class="flex-[2]" style="background: {{ $p['swatch'][1] }}"></span>
                                    <span class="flex-1" style="background: {{ $p['swatch'][2] }}"></span>
                                </span>
                                <span class="mt-2 block text-sm font-semibold text-ink">{{ $p[$locale] }}</span>
                                @if ($key === $publicPalette)
                                    <span class="mt-0.5 block text-[11px] font-semibold text-brand">{{ __('appearance.current') }}</span>
                                @elseif ($loop->first)
                                    <span class="mt-0.5 block text-[11px] text-muted">{{ __('appearance.default') }}</span>
                                @endif
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="{{ $section }}">
                    <div>
                        <h2 class="font-bold text-ink">{{ __('appearance.quran_heading') }}</h2>
                        <p class="text-sm text-muted mt-1">{{ __('appearance.quran_hint') }}</p>
                    </div>
                    @php $chosenQuran = old('quran_accent', $quranAccent); @endphp
                    <div class="grid gap-3 sm:grid-cols-3">
                        @foreach ($quranAccents as $key => $a)
                            {{-- preview: the heading in light (left) and dark (right) as it would look --}}
                            @php $light = $key === 'gold' ? '#9a6b1c' : '#0f6b4f'; $dark = $key === 'green' ? '#34c08e' : '#e4ac5b'; @endphp
                            <label class="cursor-pointer rounded-2xl border-2 p-2.5 text-center transition-colors has-[:checked]:border-ink/70 border-line hover:border-ink/30">
                                <input type="radio" name="quran_accent" value="{{ $key }}" @checked($chosenQuran === $key) class="sr-only">
                                <span class="grid grid-cols-2 overflow-hidden rounded-xl border border-line" aria-hidden="true">
                                    <span class="py-2 bg-white text-2xl" style="font-family: 'Amiri Quran', 'Amiri', serif; color: {{ $light }}">ٱلْقُرْءَان</span>
                                    <span class="py-2 bg-[#14181f] text-2xl" style="font-family: 'Amiri Quran', 'Amiri', serif; color: {{ $dark }}">ٱلْقُرْءَان</span>
                                </span>
                                <span class="mt-2 block text-sm font-semibold text-ink">{{ $a[$locale] }}</span>
                                @if ($key === $quranAccent)
                                    <span class="mt-0.5 block text-[11px] font-semibold text-brand">{{ __('appearance.current') }}</span>
                                @elseif ($loop->first)
                                    <span class="mt-0.5 block text-[11px] text-muted">{{ __('appearance.default') }}</span>
                                @endif
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="{{ $section }}">
                    <div>
                        <h2 class="font-bold text-ink">{{ __('appearance.ayah_mark_heading') }}</h2>
                        <p class="text-sm text-muted mt-1">{{ __('appearance.ayah_mark_hint') }}</p>
                    </div>
                    @php $chosenMark = old('quran_ayah_mark', $ayahMark); @endphp
                    @include('quran._symbols')
                    @include('quran._marks')
                    <div class="grid gap-3 grid-cols-2 sm:grid-cols-3">
                        @foreach ($ayahMarks as $key => $m)
                            <label class="cursor-pointer rounded-2xl border-2 p-2.5 text-center transition-colors has-[:checked]:border-ink/70 border-line hover:border-ink/30">
                                <input type="radio" name="quran_ayah_mark" value="{{ $key }}" @checked($chosenMark === $key) class="sr-only">
                                {{-- a short verse as it would look, light and dark --}}
                                <span class="grid grid-cols-2 overflow-hidden rounded-xl border border-line" aria-hidden="true">
                                    <span class="grid place-items-center py-3 bg-white text-[#1f2a26] text-[26px]" style="font-family: 'Amiri Quran', 'Amiri', serif; line-height: 2" dir="rtl">@include('quran._mark', ['style' => $key, 'n' => 7])</span>
                                    <span class="dark grid place-items-center py-3 bg-[#14181f] text-[#e8ece9] text-[26px]" style="font-family: 'Amiri Quran', 'Amiri', serif; line-height: 2" dir="rtl">@include('quran._mark', ['style' => $key, 'n' => 286])</span>
                                </span>
                                <span class="mt-2 block text-sm font-semibold text-ink">{{ $m[$locale] }}</span>
                                @if ($key === $ayahMark)
                                    <span class="mt-0.5 block text-[11px] font-semibold text-brand">{{ __('appearance.current') }}</span>
                                @elseif ($loop->first)
                                    <span class="mt-0.5 block text-[11px] text-muted">{{ __('appearance.default') }}</span>
                                @endif
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="{{ $section }}">
                    <div>
                        <h2 class="font-bold text-ink">{{ __('appearance.hadith_dome_heading') }}</h2>
                        <p class="text-sm text-muted mt-1">{{ __('appearance.hadith_dome_hint') }}</p>
                    </div>
                    @php $chosenDome = old('hadith_dome', $hadithDome); @endphp
                    <div class="grid gap-3 grid-cols-2 sm:grid-cols-3">
                        @foreach ($hadithDomes as $key => $d)
                            @include('hadith._dome', ['dome' => $key, 'id' => 'hd-preview-'.$key])
                            <label class="cursor-pointer rounded-2xl border-2 p-2.5 text-center transition-colors has-[:checked]:border-ink/70 border-line hover:border-ink/30">
                                <input type="radio" name="hadith_dome" value="{{ $key }}" @checked($chosenDome === $key) class="sr-only">
                                {{-- a collection number (light) and a hadith number (dark), as on the pages --}}
                                <span class="grid grid-cols-2 overflow-hidden rounded-xl border border-line hd-{{ $key }}" aria-hidden="true">
                                    <span class="grid place-items-center py-3 bg-white">
                                        <span class="hadith-dome"><svg><use href="#hd-preview-{{ $key }}" width="100%" height="100%"/></svg><span>{{ bn(7) }}</span></span>
                                    </span>
                                    <span class="grid place-items-center py-3 bg-[#14181f]">
                                        <span class="hadith-dome"><svg><use href="#hd-preview-{{ $key }}" width="100%" height="100%"/></svg><span class="is-4">{{ bn(1161) }}</span></span>
                                    </span>
                                </span>
                                <span class="mt-2 block text-sm font-semibold text-ink">{{ $d[$locale] }}</span>
                                @if ($key === $hadithDome)
                                    <span class="mt-0.5 block text-[11px] font-semibold text-brand">{{ __('appearance.current') }}</span>
                                @elseif ($loop->first)
                                    <span class="mt-0.5 block text-[11px] text-muted">{{ __('appearance.default') }}</span>
                                @endif
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="pt-6 flex justify-end">
                    <x-ui.button type="submit">{{ __('appearance.save') }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    </div>
</x-layout.admin>
