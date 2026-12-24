{{-- Share dialog (owner 2026-12-08, modelled on quran.com): hadith, the verse link, social apps, and the verse as an
     image for social media — drawn in the browser by resources/js/quran-card.js, nothing stored. Lives inside quranReader. --}}
@php
    $apps = [
        'facebook' => ['Facebook', 'bg-[#1877F2]', '<path d="M14 8.5V6.8c0-.8.5-1.3 1.3-1.3H17V2.3h-2.6C11.6 2.3 10.5 4 10.5 6.5v2H8v3.3h2.5V22H14V11.8h2.7l.4-3.3Z"/>'],
        'x' => ['X', 'bg-black dark:bg-white dark:text-black', '<path d="M17.8 3h3l-6.6 7.6L22 21h-6.1l-4.8-6.2L5.6 21h-3l7.1-8.1L2.3 3h6.2l4.3 5.7Zm-1.1 16.2h1.7L7.4 4.7H5.6Z"/>'],
        'whatsapp' => ['WhatsApp', 'bg-[#25D366]', '<path d="M12 2.2a9.7 9.7 0 0 0-8.3 14.8L2.4 21.8l4.9-1.3A9.7 9.7 0 1 0 12 2.2Zm0 17.7a8 8 0 0 1-4.1-1.1l-.3-.2-2.9.8.8-2.8-.2-.3A8 8 0 1 1 12 19.9Zm4.4-6c-.2-.1-1.4-.7-1.7-.8-.2-.1-.4-.1-.5.1l-.8 1c-.1.2-.3.2-.5.1a6.5 6.5 0 0 1-3.2-2.8c-.2-.4.2-.4.7-1.3.1-.1 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.5-.4h-.5a.9.9 0 0 0-.7.3 2.8 2.8 0 0 0-.9 2.1 4.9 4.9 0 0 0 1 2.6 11.2 11.2 0 0 0 4.3 3.8c1.6.7 2.2.7 3 .6a2.6 2.6 0 0 0 1.7-1.2 2.1 2.1 0 0 0 .2-1.2c-.1-.1-.3-.2-.5-.3Z"/>'],
        'telegram' => ['Telegram', 'bg-[#229ED9]', '<path d="M21.5 4.3 18.3 19.4c-.2 1-.9 1.3-1.7.8l-4.8-3.6-2.3 2.2c-.3.3-.5.5-1 .5l.3-4.9 8.9-8c.4-.3-.1-.5-.6-.2L6.1 13.1 1.4 11.6c-1-.3-1-1 .2-1.5L20 3c.9-.3 1.6.2 1.5 1.3Z"/>'],
    ];
@endphp
<div x-show="shareAyah" x-cloak class="fixed inset-0 z-50 grid place-items-center p-3 sm:p-4" @keydown.escape.window="closeShare()" role="dialog" aria-modal="true" aria-label="{{ __('quran.share_title') }}">
    <div class="absolute inset-0 bg-black/45 backdrop-blur-[2px]" @click="closeShare()" x-show="shareAyah" x-transition.opacity></div>
    <div x-show="shareAyah" x-transition:enter="menu-enter" x-transition:enter-start="menu-from" x-transition:enter-end="menu-to"
         class="glass-panel relative w-full max-w-md max-h-[92dvh] overflow-y-auto rounded-[1.75rem] p-5 sm:p-6 [--menu-origin:center]">
        <button type="button" @click="closeShare()" class="absolute top-3 end-3 grid place-items-center size-9 rounded-full text-muted hover:bg-ink/5 hover:text-ink" aria-label="{{ __('ui.close') }}"><x-ui.icon name="close" class="w-5 h-5" /></button>

        <div class="text-center px-6">
            <h2 class="text-xl font-black text-ink">{{ __('quran.share_title') }}</h2>
            <p class="mt-2 text-sm text-ink leading-relaxed">{{ __('quran.share_hadith') }}</p>
            <p class="text-xs text-muted mt-0.5">{{ __('quran.share_hadith_ref') }}</p>
        </div>

        {{-- link --}}
        <label for="quran-share-link" class="block mt-5 text-xs font-semibold text-muted">{{ __('quran.share_link') }}</label>
        <div class="mt-1.5 flex items-center gap-2 rounded-full border border-line bg-surface-raised p-1 ps-4">
            <input type="text" id="quran-share-link" readonly :value="shareAyah ? verseLink(shareAyah) : ''" @focus="$event.target.select()" class="min-w-0 flex-1 bg-transparent text-sm text-ink outline-none" dir="ltr">
            <button type="button" @click="copyShareLink()" class="press shrink-0 rounded-full bg-brand text-brand-ink px-4 py-1.5 text-sm font-bold">{{ __('quran.copy_link') }}</button>
        </div>

        {{-- apps --}}
        <div class="mt-4 grid grid-cols-4 gap-2 text-center">
            @foreach ($apps as $key => [$name, $tone, $path])
                <a :href="socialUrl('{{ $key }}')" @click="shared('{{ $key }}')" target="_blank" rel="noopener" class="press group flex flex-col items-center gap-1.5 rounded-xl py-2 hover:bg-ink/5">
                    <span class="grid place-items-center size-11 rounded-full text-white {{ $tone }} shadow-sm"><svg class="w-5 h-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">{!! $path !!}</svg></span>
                    <span class="text-xs font-semibold text-muted group-hover:text-ink">{{ $name }}</span>
                </a>
            @endforeach
        </div>

        {{-- the verse as an image --}}
        <div class="mt-5 rounded-2xl border border-line bg-card p-3">
            <div class="flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-sm font-bold text-ink">{{ __('quran.share_image') }}</p>
                    <p class="text-xs text-muted">{{ __('quran.share_image_hint') }}</p>
                </div>
                <div class="segmented shrink-0">
                    <button type="button" @click="setShareFormat('square')" class="segmented-item px-2.5!" :aria-current="shareFormat === 'square' ? 'true' : 'false'">{{ __('quran.format_square') }}</button>
                    <button type="button" @click="setShareFormat('story')" class="segmented-item px-2.5!" :aria-current="shareFormat === 'story' ? 'true' : 'false'">{{ __('quran.format_story') }}</button>
                </div>
            </div>
            {{-- fixed-height box: the whole image always shows, a tall story as a slim preview --}}
            <div class="mt-3 h-80 flex items-center justify-center rounded-xl bg-surface p-2 overflow-hidden">
                <img x-show="shareImg && !shareBusy" :src="shareImg" alt="" class="max-h-full max-w-full w-auto h-auto rounded-lg shadow-md">
                <p x-show="shareBusy || !shareImg" class="text-sm text-muted">{{ __('quran.making_image') }}</p>
            </div>
            <div class="mt-3 grid gap-2" :class="canCopyImage ? 'grid-cols-2' : 'grid-cols-1'">
                <button type="button" @click="downloadShareImage()" :disabled="!shareImg || shareBusy" class="press inline-flex items-center justify-center gap-1.5 rounded-full bg-brand text-brand-ink px-4 py-2 text-sm font-bold disabled:opacity-50">
                    <x-ui.icon name="download" class="w-4 h-4" /> {{ __('quran.download_image') }}
                </button>
                <button type="button" x-show="canCopyImage" @click="copyShareImage()" :disabled="!shareImg || shareBusy" class="press inline-flex items-center justify-center gap-1.5 rounded-full border border-line bg-card text-ink px-4 py-2 text-sm font-bold disabled:opacity-50">
                    <x-ui.icon name="copy" class="w-4 h-4" /> {{ __('quran.copy_image') }}
                </button>
            </div>
            <button type="button" x-show="canNativeShare" @click="nativeShare()" class="press mt-2 w-full inline-flex items-center justify-center gap-1.5 rounded-full border border-line px-4 py-2 text-sm font-semibold text-ink hover:border-brand/40">
                <x-ui.icon name="share" class="w-4 h-4" /> {{ __('quran.share_more') }}
            </button>
        </div>

        <p x-show="shareFlash" x-cloak x-transition.opacity x-text="shareFlash" class="mt-3 text-center text-sm font-semibold text-emerald-700 dark:text-emerald-400" role="status"></p>
    </div>
</div>
