@props(['sub' => true, 'compact' => false])
{{-- compact: the mark only (the phone app header, the collapsed sidebar rail) --}}
{{-- The mark follows the super admin's logo choice (Appearance::LOGOS): the full-colour emblem stands on its own;
     the original line drawing (x-ui.logo-mark) sits on its green tile as before. --}}
<a href="{{ url('/') }}" {{ $attributes->merge(['class' => 'flex items-center gap-2.5']) }} aria-label="মাসউদ আলিমী">
    @if (app(\App\Services\Settings\Appearance::class)->logoIsSvg())
        <span class="grid place-items-center w-10 h-10 rounded-xl bg-gradient-to-br from-panel-2 to-panel text-white shadow-sm shrink-0" aria-hidden="true">
            <x-ui.logo-mark class="w-7 h-7" />
        </span>
    @else
        {{-- Dark mode shows a copy whose green is the site's bright green (scripts/logo-dark.php); print is always light. --}}
        <x-ui.site-logo class="site-logo-mark h-11 w-auto shrink-0 dark:hidden" />
        @php $darkLogo = logo_asset('mark-dark.webp'); $darkSet = cdn_srcset($darkLogo, [80, 160, 240]); @endphp
        <img src="{{ $darkSet ? cdn_image($darkLogo, 160) : $darkLogo }}" @if ($darkSet) srcset="{{ $darkSet }}" sizes="72px" onerror="this.removeAttribute('srcset'); this.onerror = null; this.src = '{{ $darkLogo }}'" @endif alt="" width="1162" height="962" loading="lazy" decoding="async" class="site-logo-mark hidden h-11 w-auto shrink-0 object-contain dark:block">
    @endif
    @unless ($compact)<span class="brand-name font-black text-ink text-lg leading-none whitespace-nowrap">মাসউদ আলিমী</span>@endunless
</a>
