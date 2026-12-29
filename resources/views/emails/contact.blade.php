<x-mail::message headline="যোগাযোগ ফর্ম — নতুন মেসেজ" :tone="$look['tone']" :icon="$look['icon']">
<x-mail::details :sections="['' => array_filter(['নাম' => $name, 'ইমেইল' => $email, 'মোবাইল' => $mobile, 'বিষয়' => $topic, 'সময়' => $submittedAt], 'filled')]" />

**মেসেজ:**

{{ $message }}


<x-mail::subcopy>
এই মেসেজটি ওয়েবসাইটের "যোগাযোগ" ফর্ম থেকে পাঠানো হয়েছে। উত্তর দিতে সরাসরি Reply করুন — এটি প্রেরকের ইমেইলে পৌঁছাবে।
</x-mail::subcopy>
</x-mail::message>
