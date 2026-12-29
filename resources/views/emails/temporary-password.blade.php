<x-mail::message :headline="$text['headline']" :tone="$look['tone']" :icon="$look['icon']">
<x-mail::greeting :name="$recipientName" />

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
| অস্থায়ী পাসওয়ার্ড | <span style="font-family:'SFMono-Regular',Menlo,Consolas,'Courier New',monospace;font-size:19px;font-weight:bold;letter-spacing:1px;color:#1F57A6;">{{ $password }}</span> |
</x-mail::table>

@if (! $link)
<x-mail::button :url="route('login')">
লগইন করুন
</x-mail::button>
@endif

<x-mail::subcopy>
**পাসওয়ার্ড বা লিংক কাউকে জানাবেন না।** বড়-ছোট অক্ষর হুবহু লিখুন। {{ $text['footnote'] }}
@if ($link)
বাটন {{ bn(\App\Http\Controllers\Auth\PasswordResetController::TEMP_LINK_HOURS) }} ঘণ্টা কার্যকর, একবারই ব্যবহার করা যাবে।
@endif
</x-mail::subcopy>
</x-mail::message>
