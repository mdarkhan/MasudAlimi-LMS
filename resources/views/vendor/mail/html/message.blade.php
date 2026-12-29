@props(['headline' => null, 'tone' => 'green', 'icon' => null])
@php($site = rtrim(config('app.url'), '/'))
@php($tagline = rescue(fn () => app(\App\Services\Settings\SettingService::class)->get('site_tagline'), null, false))
<x-mail::layout :tone="$tone">
{{-- Header: the site mark (PNG — SVG is blocked by most mail clients) and the name --}}
<x-slot:header>
<x-mail::header :url="$site">
<table align="center" cellpadding="0" cellspacing="0" role="presentation"><tr>
<td style="padding-right:10px;"><img src="{{ $site }}/images/logos/{{ app(\App\Services\Settings\Appearance::class)->logo() }}/mail.png" width="40" height="40" alt="" style="display:block;border-radius:10px;width:40px;height:40px;"></td>
<td align="left"><span class="brand-name" style="display:block;">মাসউদ আলিমী</span>
@if (filled($tagline))
<span class="brand-tag" style="display:block;">{{ $tagline }}</span>
@endif
</td></tr></table>
</x-mail::header>
</x-slot:header>

{{-- The coloured top --}}
@if (filled($headline))
<x-slot:hero>
@if ($icon)
<div class="hero-badge">{{ $icon }}</div>
@endif
{!! Illuminate\Mail\Markdown::parse('# '.e(new Illuminate\Support\EncodedHtmlString(preg_replace('/\s+/u', ' ', $headline)))) !!}
</x-slot:hero>
@endif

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
স্বয়ংক্রিয় ইমেইল, উত্তর দেওয়ার প্রয়োজন নেই।

[{{ preg_replace('#^https?://#', '', $site) }}]({{ $site }}) · [গোপনীয়তা নীতি]({{ route('privacy') }}) · © {{ bn(date('Y')) }} মাসউদ আলিমী
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
