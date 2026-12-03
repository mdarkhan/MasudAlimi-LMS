<x-mail::message>
# {{ $purpose === \App\Models\EmailCode::SIGNUP ? 'আপনার ইমেইল যাচাই করুন' : 'পাসওয়ার্ড রিসেটের কোড' }}

আসসালামু আলাইকুম {{ $recipientName }},

@if ($purpose === \App\Models\EmailCode::SIGNUP)
মাসউদ আলিমী-তে অ্যাকাউন্ট খোলার জন্য নিচের কোডটি সাইটের পেজে লিখুন।
@else
আপনার অ্যাকাউন্টের পাসওয়ার্ড রিসেটের অনুরোধ পাওয়া গেছে। নিচের কোডটি সাইটের পেজে লিখে নতুন পাসওয়ার্ড নির্ধারণ করুন।
@endif

<x-mail::panel>
<div style="text-align:center;font-size:32px;font-weight:700;letter-spacing:10px;font-family:'Courier New',monospace;color:#0F6B4F;">{{ $code }}</div>
</x-mail::panel>

কোডটি {{ bn($minutes) }} মিনিট কার্যকর থাকবে এবং একবারই ব্যবহার করা যাবে। কাউকে এই কোড জানাবেন না — মাসউদ আলিমী-র কেউ কখনো আপনার কাছে কোড চাইবে না।

<x-mail::subcopy>
আপনি এই অনুরোধ না করে থাকলে ইমেইলটি উপেক্ষা করুন; আপনার অ্যাকাউন্টে কোনো পরিবর্তন হবে না।
</x-mail::subcopy>
</x-mail::message>
