<x-mail::message headline="উস্তাযকে জিজ্ঞাসা — নতুন প্রশ্ন" :tone="$look['tone']" :icon="$look['icon']">
<x-mail::details :sections="['' => array_filter(['নাম' => $name, 'ইমেইল' => $email, 'মোবাইল' => $mobile, 'বিষয়' => $topic, 'সময়' => $submittedAt], 'filled')]" />

**প্রশ্ন:**

{{ $question }}


<x-mail::subcopy>
এই প্রশ্নটি ওয়েবসাইটের “উস্তাযকে জিজ্ঞাসা” ফর্ম থেকে পাঠানো হয়েছে। উত্তর দিতে সরাসরি Reply করুন — এটি প্রশ্নকারীর ইমেইলে পৌঁছাবে।
</x-mail::subcopy>
</x-mail::message>
