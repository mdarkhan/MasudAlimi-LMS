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

<p class="or-line">অথবা এই অস্থায়ী পাসওয়ার্ড দিয়ে লগইন করুন</p>
@endif

<x-mail::table>
| | |
|:--|:--|
| রোল নম্বর | **{{ bn($roll) }}** |
| অস্থায়ী পাসওয়ার্ড | <span style="font-family:'SFMono-Regular',Menlo,Consolas,'Courier New',monospace;font-size:19px;font-weight:bold;letter-spacing:1px;color:#0F6B4F;">{{ $password }}</span> |
</x-mail::table>

@if (! $link)
<x-mail::button :url="route('login')">
লগইন করুন
</x-mail::button>
@endif

<x-mail::panel>
পাসওয়ার্ডটি হুবহু লিখুন (বড়-ছোট অক্ষর আলাদা)। এই মেইলের পাসওয়ার্ড বা লিংক কাউকে জানাবেন না।
</x-mail::panel>

<x-mail::subcopy>
{{ $text['footnote'] }}
@if ($link)
বোতামটি {{ bn(\App\Http\Controllers\Auth\PasswordResetController::TEMP_LINK_HOURS) }} ঘণ্টা কার্যকর এবং একবারই ব্যবহার করা যাবে; এরপর অস্থায়ী পাসওয়ার্ড দিয়ে [লগইন করুন]({{ route('login') }})।
@endif
</x-mail::subcopy>
</x-mail::message>
