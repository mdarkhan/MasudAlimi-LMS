@php($signup = in_array($purpose, [\App\Models\EmailCode::SIGNUP, \App\Models\EmailCode::VERIFY], true))
<x-mail::message :headline="$text['headline']" :tone="$look['tone']" :icon="$look['icon']">
<x-mail::greeting :name="$recipientName" />

@foreach ($text['lines'] as $line)
{{ $line }}

@endforeach

@if ($link)
<x-mail::button :url="$link">
{{ $text['button'] ?: 'নতুন পাসওয়ার্ড দিন' }}
</x-mail::button>

<p class="or-line">অথবা সাইটের পেজে এই কোডটি লিখুন</p>
@endif

<div class="code-box">
<div class="code-label">{{ $signup ? 'যাচাইয়ের কোড' : 'রিসেট কোড' }}</div>
<div class="code-digits">{{ $code }}</div>
<div class="code-meta">{{ bn($minutes) }} মিনিট কার্যকর · একবারই ব্যবহার করা যাবে</div>
</div>

<x-mail::subcopy>
**কোডটি কাউকে জানাবেন না।** {{ $text['footnote'] }}
@if ($link)
বাটন কাজ না করলে এই ঠিকানা খুলুন: <span class="link-fallback">{{ $link }}</span>
@endif
</x-mail::subcopy>
</x-mail::message>
