@php($signup = in_array($purpose, [\App\Models\EmailCode::SIGNUP, \App\Models\EmailCode::VERIFY], true))
<x-mail::message>
# {{ $text['headline'] }}

<p class="greeting">আসসালামু আলাইকুম {{ $recipientName }},</p>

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

<x-mail::panel>
কাউকে এই কোড বা লিংক জানাবেন না। মাসউদ আলিমী-র কেউ কখনো আপনার কাছে কোড চাইবে না।
</x-mail::panel>

<x-mail::subcopy>
{{ $text['footnote'] }}
@if ($link)
বোতাম কাজ না করলে এই ঠিকানাটি ব্রাউজারে খুলুন: <span class="link-fallback">{{ $link }}</span>
@endif
</x-mail::subcopy>
</x-mail::message>
