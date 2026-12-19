@php($site = rtrim(config('app.url'), '/'))
@php($tagline = rescue(fn () => app(\App\Services\Settings\SettingService::class)->get('site_tagline'), null, false))
<x-mail::layout>
{{-- Header: the site mark (PNG — SVG is blocked by most mail clients) and the name --}}
<x-slot:header>
<x-mail::header :url="$site">
<img src="{{ $site }}/images/logos/{{ app(\App\Services\Settings\Appearance::class)->logo() }}/mail.png" width="56" height="56" alt="" style="display:block;margin:0 auto 10px;border-radius:14px;width:56px;height:56px;">
<span class="brand-name" style="display:block;">মাসউদ আলিমী</span>
@if (filled($tagline))
<span class="brand-tag" style="display:block;margin-top:4px;">{{ $tagline }}</span>
@endif
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
এই ইমেইলটি স্বয়ংক্রিয়ভাবে পাঠানো হয়েছে, উত্তর দেওয়ার প্রয়োজন নেই।

[{{ preg_replace('#^https?://#', '', $site) }}]({{ $site }}) · [গোপনীয়তা নীতি]({{ route('privacy') }})

© {{ bn(date('Y')) }} মাসউদ আলিমী
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
