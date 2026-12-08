@php($signup = in_array($purpose, [\App\Models\EmailCode::SIGNUP, \App\Models\EmailCode::VERIFY], true))
<x-mail::message>
# {{ $signup ? 'আপনার ইমেইল যাচাই করুন' : 'পাসওয়ার্ড রিসেট করুন' }}

<p class="greeting">আসসালামু আলাইকুম {{ $recipientName }},</p>

@if ($purpose === \App\Models\EmailCode::VERIFY)
আপনার মাসউদ আলিমী অ্যাকাউন্টে এই ইমেইল ঠিকানা যোগ করতে নিচের কোডটি সাইটে লিখুন। এরপর পরীক্ষা, ফলাফল ও ঘোষণার খবর এই ঠিকানায় পাবেন।
@elseif ($signup)
মাসউদ আলিমী-তে অ্যাকাউন্ট খোলার শেষ ধাপ — নিচের কোডটি সাইটের যাচাই পেজে লিখুন।
@else
আপনার অ্যাকাউন্টের পাসওয়ার্ড রিসেটের অনুরোধ পেয়েছি। নিচের বোতামে চাপ দিলেই সরাসরি নতুন পাসওয়ার্ড দেওয়ার পেজ খুলবে।
@endif

@if ($link)
<x-mail::button :url="$link">
নতুন পাসওয়ার্ড দিন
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
আপনি এই অনুরোধ না করে থাকলে ইমেইলটি উপেক্ষা করুন — আপনার অ্যাকাউন্টে কোনো পরিবর্তন হবে না।
@if ($link)
বোতাম কাজ না করলে এই ঠিকানাটি ব্রাউজারে খুলুন: <span class="link-fallback">{{ $link }}</span>
@endif
</x-mail::subcopy>
</x-mail::message>
