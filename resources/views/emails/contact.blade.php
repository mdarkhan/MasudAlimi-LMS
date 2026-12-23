<x-mail::message>
# যোগাযোগ ফর্ম — নতুন মেসেজ

**নাম:** {{ $name }}
**ইমেইল:** {{ $email }}
@if ($mobile)
**মোবাইল:** {{ $mobile }}
@endif
@if ($topic)
**বিষয়:** {{ $topic }}
@endif
**সময়:** {{ $submittedAt }}

---

**মেসেজ:**

{{ $message }}

---

<x-mail::subcopy>
এই মেসেজটি ওয়েবসাইটের "যোগাযোগ" ফর্ম থেকে পাঠানো হয়েছে। উত্তর দিতে সরাসরি Reply করুন — এটি প্রেরকের ইমেইলে পৌঁছাবে।
</x-mail::subcopy>
</x-mail::message>
