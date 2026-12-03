<x-mail::message>
# আপনার পাসওয়ার্ড রিসেট করা হয়েছে

<p class="greeting">আসসালামু আলাইকুম {{ $recipientName }},</p>

মাসউদ আলিমী-র অ্যাডমিন আপনার অ্যাকাউন্টের পাসওয়ার্ড রিসেট করেছেন। নিচের অস্থায়ী পাসওয়ার্ড দিয়ে লগইন করুন — লগইনের পরপরই নিজের একটি নতুন পাসওয়ার্ড ঠিক করতে বলা হবে।

<x-mail::table>
| | |
|:--|:--|
| রোল নম্বর | **{{ bn($roll) }}** |
| অস্থায়ী পাসওয়ার্ড | <span style="font-family:'SFMono-Regular',Menlo,Consolas,'Courier New',monospace;font-size:19px;font-weight:bold;letter-spacing:1px;color:#0F6B4F;">{{ $password }}</span> |
</x-mail::table>

<x-mail::button :url="route('login')">
লগইন করুন
</x-mail::button>

<x-mail::panel>
পাসওয়ার্ডটি হুবহু লিখুন (বড়-ছোট অক্ষর আলাদা)। কাউকে জানাবেন না।
</x-mail::panel>

<x-mail::subcopy>
আপনি রিসেট চাননি মনে হলে অ্যাডমিনকে জানান।
</x-mail::subcopy>
</x-mail::message>
