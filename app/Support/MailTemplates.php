<?php

namespace App\Support;

use App\Models\MailTemplate;

/**
 * The editable mails (owner 2026-12-21) and their built-in wording. The super admin may override the subject,
 * headline, body and button of each (admin → ইমেইল টেমপ্লেট, stored in mail_templates); the tables (student,
 * payment, course details), the receipt box and the links are always filled in by the site.
 *
 * Body: plain text; a blank line starts a new paragraph; {placeholders} are replaced when the mail is sent, and a
 * paragraph that ends up empty is dropped (so an optional placeholder like {payment_note} can stand on its own line).
 */
final class MailTemplates
{
    /** @return array<string, array{group: string, label: string, when: string, placeholders: list<string>, subject: string, headline: string, body: string, button: string, footnote: string}> */
    public static function all(): array
    {
        return [
            'registration.received' => [
                'group' => 'course',
                'label' => 'রেজিস্ট্রেশন আবেদন পাওয়া গেছে',
                'when' => 'শিক্ষার্থী রেজিস্ট্রেশন ফর্ম বা বাকি ফির তথ্য জমা দিলে',
                'placeholders' => ['name', 'course', 'roll', 'status_note'],
                'subject' => 'রেজিস্ট্রেশন আবেদন গ্রহণ করা হয়েছে — {course}',
                'headline' => 'আপনার রেজিস্ট্রেশন আবেদন আমরা পেয়েছি',
                'body' => "\"{course}\" কোর্সে আপনার রেজিস্ট্রেশন আবেদন জমা হয়েছে। {status_note}",
                'button' => 'রেজিস্ট্রেশন পাতা দেখুন', 'footnote' => 'কোনো তথ্য ভুল মনে হলে ওয়েবসাইটের মেসেজ অংশে উস্তাযকে জানান।',
            ],
            'registration.scholarship' => [
                'group' => 'course',
                'label' => 'স্কলারশিপ মঞ্জুর — বাকি ফি পরিশোধ',
                'when' => 'উস্তায ১০০%-এর কম স্কলারশিপ মঞ্জুর করলে',
                'placeholders' => ['name', 'course', 'roll', 'percent', 'amount_due'],
                'subject' => 'স্কলারশিপ মঞ্জুর — বাকি ফি পরিশোধ করুন — {course}',
                'headline' => 'আপনার স্কলারশিপের আবেদন মঞ্জুর হয়েছে',
                'body' => "আলহামদুলিল্লাহ, \"{course}\" কোর্সে আপনার স্কলারশিপের আবেদন বিবেচনা করে {percent}% স্কলারশিপ মঞ্জুর করা হয়েছে।\n\nরেজিস্ট্রেশন সম্পন্ন করতে বাকি {amount_due} পরিশোধ করে রেজিস্ট্রেশন পাতায় পেমেন্টের তথ্য দিন। পেমেন্ট যাচাইয়ের পর আপনার রেজিস্ট্রেশন নিশ্চিত করা হবে।",
                'button' => 'বাকি ফি পরিশোধ করুন', 'footnote' => 'কোনো তথ্য ভুল মনে হলে ওয়েবসাইটের মেসেজ অংশে উস্তাযকে জানান।',
            ],
            'registration.approved' => [
                'group' => 'course',
                'label' => 'রেজিস্ট্রেশন সম্পন্ন — পেমেন্ট রসিদ',
                'when' => 'উস্তায রেজিস্ট্রেশন অনুমোদন করলে (১০০% স্কলারশিপেও)',
                'placeholders' => ['name', 'course', 'roll', 'receipt_no', 'payment_note', 'scholarship_note'],
                'subject' => 'অভিনন্দন! রেজিস্ট্রেশন সম্পন্ন — {course}',
                'headline' => 'অভিনন্দন! আপনার রেজিস্ট্রেশন সম্পন্ন হয়েছে',
                'body' => "\"{course}\" কোর্সে আপনার রেজিস্ট্রেশন অনুমোদিত হয়েছে। {scholarship_note} এখন থেকে কোর্সের দারস, পরীক্ষা ও ঘোষণা আপনার প্যানেলে পাবেন।\n\nআল্লাহ তাআলা আপনার ইলম বৃদ্ধি করুন এবং আপনাকে উপকারী ইলম দান করুন। আমিন।",
                'button' => 'কোর্সে যান', 'footnote' => '{payment_note} কোনো তথ্য ভুল মনে হলে ওয়েবসাইটের মেসেজ অংশে উস্তাযকে জানান।',
            ],
            'registration.rejected' => [
                'group' => 'course',
                'label' => 'রেজিস্ট্রেশন গৃহীত হয়নি',
                'when' => 'উস্তায রেজিস্ট্রেশন বাতিল করলে (কারণ মন্তব্যে যায়)',
                'placeholders' => ['name', 'course', 'roll'],
                'subject' => 'রেজিস্ট্রেশন আবেদন — {course}',
                'headline' => 'রেজিস্ট্রেশন আবেদন গৃহীত হয়নি',
                'body' => "\"{course}\" কোর্সে আপনার রেজিস্ট্রেশন আবেদন এবার গ্রহণ করা সম্ভব হয়নি। কোনো তথ্য ভুল হয়ে থাকলে সঠিক তথ্য দিয়ে আবার আবেদন করতে পারেন, অথবা আমাদের সাথে যোগাযোগ করুন।",
                'button' => 'রেজিস্ট্রেশন পাতা দেখুন', 'footnote' => 'কোনো তথ্য ভুল মনে হলে ওয়েবসাইটের মেসেজ অংশে উস্তাযকে জানান।',
            ],
            'registration.revoked' => [
                'group' => 'course',
                'label' => 'অনুমোদন বাতিল',
                'when' => 'সুপার অ্যাডমিন আগের অনুমোদন বাতিল করলে',
                'placeholders' => ['name', 'course', 'roll'],
                'subject' => 'রেজিস্ট্রেশন বাতিল — {course}',
                'headline' => 'আপনার রেজিস্ট্রেশন বাতিল করা হয়েছে',
                'body' => "\"{course}\" কোর্সে আপনার রেজিস্ট্রেশন বাতিল করা হয়েছে। এ বিষয়ে কোনো প্রশ্ন থাকলে আমাদের সাথে যোগাযোগ করুন।",
                'button' => 'রেজিস্ট্রেশন পাতা দেখুন', 'footnote' => 'কোনো তথ্য ভুল মনে হলে ওয়েবসাইটের মেসেজ অংশে উস্তাযকে জানান।',
            ],

            // Course (ordinary courses, apply / approve)
            'enrollment.approved' => [
                'group' => 'course', 'label' => 'ভর্তি অনুমোদিত (সাধারণ কোর্স)',
                'when' => 'রেজিস্ট্রেশন ছাড়া কোর্সে ভর্তির আবেদন অনুমোদন করলে',
                'placeholders' => ['name', 'course', 'note_line', 'group_line'],
                'subject' => 'ভর্তি অনুমোদিত — {course}',
                'headline' => 'অভিনন্দন! আপনার ভর্তি অনুমোদিত হয়েছে',
                'body' => "\"{course}\" কোর্সে আপনাকে ভর্তি করা হয়েছে। এখন থেকে এই কোর্সের পাঠ দেখতে ও পরীক্ষায় অংশ নিতে পারবেন।\n\nআল্লাহ তাআলা আপনার ইলম বৃদ্ধি করুন এবং আপনাকে উপকারী ইলম দান করুন। আমিন।\n\n{note_line}\n\n{group_line}",
                'button' => 'কোর্স শুরু করুন', 'footnote' => '',
            ],
            'enrollment.rejected' => [
                'group' => 'course', 'label' => 'ভর্তির আবেদন গৃহীত হয়নি (সাধারণ কোর্স)',
                'when' => 'রেজিস্ট্রেশন ছাড়া কোর্সে ভর্তির আবেদন বাতিল করলে',
                'placeholders' => ['name', 'course', 'note_line'],
                'subject' => 'ভর্তির আবেদন — {course}',
                'headline' => 'ভর্তির আবেদন গ্রহণ করা হয়নি',
                'body' => "\"{course}\" কোর্সে আপনার ভর্তির আবেদন এবার গ্রহণ করা হয়নি। প্রয়োজনে উস্তাযের সাথে মেসেজে যোগাযোগ করুন।\n\n{note_line}",
                'button' => 'কোর্স পেজ দেখুন', 'footnote' => '',
            ],

            'certificate.issued' => [
                'group' => 'course', 'label' => 'কোর্স সম্পন্ন — সার্টিফিকেট',
                'when' => 'শিক্ষার্থী সার্টিফিকেট পেলে (নিজে থেকে বা উস্তায দিলে)',
                'placeholders' => ['name', 'course'],
                'subject' => 'অভিনন্দন! আপনার সার্টিফিকেট — {course}',
                'headline' => 'অভিনন্দন! আপনি কোর্সটি সম্পন্ন করেছেন',
                'body' => "আলহামদুলিল্লাহ, \"{course}\" কোর্সটি আপনি সফলভাবে সম্পন্ন করেছেন। আপনার সার্টিফিকেট প্রস্তুত, নিচের বাটন থেকে দেখুন ও ডাউনলোড করুন।\n\nআল্লাহ তাআলা আপনার ইলম বৃদ্ধি করুন এবং আপনাকে উপকারী ইলম দান করুন। আমিন।",
                'button' => 'সার্টিফিকেট ডাউনলোড করুন', 'footnote' => 'সার্টিফিকেটটি আপনার প্যানেলের “আমার সার্টিফিকেট” পাতাতেও সব সময় পাবেন।',
            ],

            // Account & security
            'account.signup_code' => [
                'group' => 'account', 'label' => 'অ্যাকাউন্ট খোলার যাচাই কোড',
                'when' => 'নতুন অ্যাকাউন্ট খোলার সময় ইমেইল যাচাইয়ের কোড',
                'placeholders' => ['name', 'code', 'minutes'],
                'subject' => '{code} — ইমেইল যাচাইয়ের কোড · মাসউদ আলিমী',
                'headline' => 'আপনার ইমেইল যাচাই করুন',
                'body' => 'মাসউদ আলিমী-তে অ্যাকাউন্ট খোলার শেষ ধাপ — নিচের কোডটি সাইটের যাচাই পেজে লিখুন।',
                'button' => '', 'footnote' => 'আপনি এই অনুরোধ না করে থাকলে ইমেইলটি উপেক্ষা করুন — আপনার অ্যাকাউন্টে কোনো পরিবর্তন হবে না।',
            ],
            'account.verify_code' => [
                'group' => 'account', 'label' => 'ইমেইল যোগ / পরিবর্তনের কোড',
                'when' => 'প্রোফাইলে নতুন ইমেইল বা স্টাফের রিকভারি ইমেইল যোগ করার সময়',
                'placeholders' => ['name', 'code', 'minutes'],
                'subject' => '{code} — ইমেইল যাচাইয়ের কোড · মাসউদ আলিমী',
                'headline' => 'আপনার ইমেইল যাচাই করুন',
                'body' => 'আপনার মাসউদ আলিমী অ্যাকাউন্টে এই ইমেইল ঠিকানা যোগ করতে নিচের কোডটি সাইটে লিখুন। এরপর পরীক্ষা, ফলাফল ও ঘোষণার খবর এই ঠিকানায় পাবেন।',
                'button' => '', 'footnote' => 'আপনি এই অনুরোধ না করে থাকলে ইমেইলটি উপেক্ষা করুন — আপনার অ্যাকাউন্টে কোনো পরিবর্তন হবে না।',
            ],
            'account.reset_code' => [
                'group' => 'account', 'label' => 'পাসওয়ার্ড রিসেটের কোড',
                'when' => '“পাসওয়ার্ড ভুলে গেছেন?” থেকে অনুরোধ করলে',
                'placeholders' => ['name', 'code', 'minutes'],
                'subject' => '{code} — পাসওয়ার্ড রিসেটের কোড · মাসউদ আলিমী',
                'headline' => 'পাসওয়ার্ড রিসেট করুন',
                'body' => 'আপনার অ্যাকাউন্টের পাসওয়ার্ড রিসেটের অনুরোধ পেয়েছি। নিচের বাটনে চাপ দিলেই সরাসরি নতুন পাসওয়ার্ড দেওয়ার পেজ খুলবে।',
                'button' => 'নতুন পাসওয়ার্ড দিন', 'footnote' => 'আপনি এই অনুরোধ না করে থাকলে ইমেইলটি উপেক্ষা করুন — আপনার অ্যাকাউন্টে কোনো পরিবর্তন হবে না।',
            ],
            'account.welcome' => [
                'group' => 'account', 'label' => 'স্বাগতম — অ্যাকাউন্ট তৈরি',
                'when' => 'শিক্ষার্থী নিজে অ্যাকাউন্ট খোলা শেষ করলে',
                'placeholders' => ['name', 'roll', 'email'],
                'subject' => 'স্বাগতম — আপনার অ্যাকাউন্ট তৈরি হয়েছে · মাসউদ আলিমী',
                'headline' => 'আপনার অ্যাকাউন্ট তৈরি হয়েছে',
                'body' => "মাসউদ আলিমী-তে আপনাকে স্বাগতম। আপনি রোল নম্বর অথবা এই ইমেইল দিয়ে লগইন করতে পারবেন।\n\n\"কোর্স\" পেজ থেকে ফ্রি কোর্সে সরাসরি যুক্ত হতে পারবেন — সব ক্লাস সঙ্গে সঙ্গে খুলে যাবে। পেইড কোর্সে রেজিস্ট্রেশন করলে অনুমোদনের পর কোর্সটি খুলবে।",
                'button' => 'কোর্স দেখুন',
                'footnote' => 'পাসওয়ার্ড ভুলে গেলে লগইন পেজের "পাসওয়ার্ড ভুলে গেছেন?" থেকে এই ইমেইলে কোড নিয়ে নতুন পাসওয়ার্ড দিতে পারবেন।',
            ],
            'account.exists' => [
                'group' => 'account', 'label' => 'এই ইমেইলে আগে থেকেই অ্যাকাউন্ট আছে',
                'when' => 'কেউ পুরোনো ইমেইল দিয়ে আবার অ্যাকাউন্ট খোলার চেষ্টা করলে',
                'placeholders' => ['name'],
                'subject' => 'এই ইমেইলে আগে থেকেই অ্যাকাউন্ট আছে · মাসউদ আলিমী',
                'headline' => 'আপনার অ্যাকাউন্ট আগে থেকেই আছে',
                'body' => "কেউ (সম্ভবত আপনি) এই ইমেইল দিয়ে নতুন অ্যাকাউন্ট খোলার চেষ্টা করেছেন। কিন্তু এই ইমেইলে মাসউদ আলিমী-তে আগে থেকেই একটি অ্যাকাউন্ট আছে, তাই নতুন অ্যাকাউন্ট খোলা হয়নি।\n\nরোল নম্বর বা এই ইমেইল দিয়ে লগইন করুন। পাসওয়ার্ড মনে না থাকলে লগইন পেজের \"পাসওয়ার্ড ভুলে গেছেন?\" ব্যবহার করুন।",
                'button' => 'লগইন করুন',
                'footnote' => 'আপনি এই চেষ্টা না করে থাকলে কিছু করার দরকার নেই; আপনার অ্যাকাউন্ট নিরাপদ আছে।',
            ],
            'account.temp_password' => [
                'group' => 'account', 'label' => 'অ্যাডমিনের দেওয়া অস্থায়ী পাসওয়ার্ড',
                'when' => 'অ্যাডমিন শিক্ষার্থীর পাসওয়ার্ড রিসেট করলে',
                'placeholders' => ['name', 'roll', 'next_step'],
                'subject' => 'আপনার নতুন অস্থায়ী পাসওয়ার্ড · মাসউদ আলিমী',
                'headline' => 'আপনার পাসওয়ার্ড রিসেট করা হয়েছে',
                'body' => 'মাসউদ আলিমী-র অ্যাডমিন আপনার অ্যাকাউন্টের পাসওয়ার্ড রিসেট করেছেন। {next_step}',
                'button' => 'নতুন পাসওয়ার্ড দিন',
                'footnote' => 'আপনি রিসেট চাননি মনে হলে অ্যাডমিনকে জানান।',
            ],

            // Live classes: when they go is set by staff (LiveReminderSchedule)
            'live.reminder' => [
                'group' => 'live', 'label' => 'ক্লাসের আগের রিমাইন্ডার',
                'when' => 'লাইভ ক্লাস → ইমেইল রিমাইন্ডার পাতায় ঠিক করা প্রতিটি সময়ে',
                'placeholders' => ['name', 'class', 'time_left', 'start', 'course_note'],
                'subject' => 'লাইভ ক্লাস {time_left} পর: {class}',
                'headline' => '{time_left} পর লাইভ ক্লাস',
                'body' => "\"{class}\" শুরু হবে {start}। {course_note}\n\nশুরুর ১০ মিনিট আগে থেকে নিচের বাটন দিয়ে যোগ দিতে পারবেন।",
                'button' => 'ক্লাসের পাতায় যান',
                'footnote' => 'এই ইমেইল আপনার প্রোফাইলে দেওয়া ঠিকানায় পাঠানো হয়েছে। ইমেইল বন্ধ করতে সাইটে লগইন করে প্রোফাইল থেকে "ইমেইল নোটিফিকেশন" বন্ধ করুন।',
            ],
            'live.started' => [
                'group' => 'live', 'label' => 'ক্লাস শুরুর ইমেইল',
                'when' => 'ক্লাসে যোগ দেওয়া শুরু হলে (ইমেইল রিমাইন্ডার পাতায় চালু থাকলে)',
                'placeholders' => ['name', 'class', 'start', 'course_note'],
                'subject' => 'লাইভ ক্লাস শুরু হচ্ছে: {class}',
                'headline' => 'লাইভ ক্লাস শুরু হচ্ছে',
                'body' => "\"{class}\" ক্লাসে এখন যোগ দেওয়া যাচ্ছে। {course_note}",
                'button' => 'ক্লাসে যোগ দিন',
                'footnote' => 'এই ইমেইল আপনার প্রোফাইলে দেওয়া ঠিকানায় পাঠানো হয়েছে। ইমেইল বন্ধ করতে সাইটে লগইন করে প্রোফাইল থেকে "ইমেইল নোটিফিকেশন" বন্ধ করুন।',
            ],

            // Exams
            'exam.soon' => [
                'group' => 'exam', 'label' => 'পরীক্ষা শীঘ্রই শুরু',
                'when' => 'পরীক্ষা শুরুর ২৪ ঘণ্টার মধ্যে',
                'placeholders' => ['name', 'exam', 'start', 'duration_note'],
                'subject' => 'পরীক্ষার রিমাইন্ডার: {exam}',
                'headline' => 'পরীক্ষা শীঘ্রই শুরু হচ্ছে',
                'body' => '"{exam}" পরীক্ষা শুরু হবে {start}-এ। {duration_note} প্রস্তুত থাকুন।',
                'button' => 'পরীক্ষার তালিকা দেখুন',
                'footnote' => 'এই ইমেইল আপনার প্রোফাইলে দেওয়া ঠিকানায় পাঠানো হয়েছে। ইমেইল বন্ধ করতে সাইটে লগইন করে প্রোফাইল থেকে "ইমেইল নোটিফিকেশন" বন্ধ করুন।',
            ],
            'exam.closing' => [
                'group' => 'exam', 'label' => 'পরীক্ষার সময় প্রায় শেষ',
                'when' => 'পরীক্ষা শেষ হওয়ার ৩ ঘণ্টা আগে, যারা এখনো শুরু করেননি',
                'placeholders' => ['name', 'exam', 'end'],
                'subject' => 'পরীক্ষার সময় শেষ হয়ে আসছে: {exam}',
                'headline' => 'পরীক্ষার সময় প্রায় শেষ',
                'body' => '"{exam}" পরীক্ষা শেষ হবে {end}-এ, আপনি এখনো শুরু করেননি।',
                'button' => 'এখনই পরীক্ষা দিন',
                'footnote' => 'এই ইমেইল আপনার প্রোফাইলে দেওয়া ঠিকানায় পাঠানো হয়েছে। ইমেইল বন্ধ করতে সাইটে লগইন করে প্রোফাইল থেকে "ইমেইল নোটিফিকেশন" বন্ধ করুন।',
            ],
            'exam.results' => [
                'group' => 'exam', 'label' => 'ফলাফল প্রকাশিত',
                'when' => 'পরীক্ষার ফলাফল প্রকাশ হলে, যারা অংশ নিয়েছেন',
                'placeholders' => ['name', 'exam'],
                'subject' => 'ফলাফল প্রকাশিত: {exam}',
                'headline' => 'ফলাফল প্রকাশিত হয়েছে',
                'body' => '"{exam}" পরীক্ষার ফলাফল এখন দেখা যাচ্ছে। লগইন করে আপনার ফলাফল ও উত্তরপত্র দেখুন।',
                'button' => 'ফলাফল দেখুন',
                'footnote' => 'এই ইমেইল আপনার প্রোফাইলে দেওয়া ঠিকানায় পাঠানো হয়েছে। ইমেইল বন্ধ করতে সাইটে লগইন করে প্রোফাইল থেকে "ইমেইল নোটিফিকেশন" বন্ধ করুন।',
            ],

            // Zakat
            'zakat.reminder' => [
                'group' => 'zakat', 'label' => 'যাকাত দিবসের রিমাইন্ডার',
                'when' => 'যে যাকাত দিবস ঠিক করেছেন, তার আগে বেছে নেওয়া দিনে',
                'placeholders' => ['name', 'title', 'when_line'],
                'subject' => '{title}',
                'headline' => '{title}',
                'body' => "{when_line} সেদিন আপনার মালিকানায় থাকা সম্পদ ও দেনার ভিত্তিতে যাকাতের হিসাব হবে। অনুগ্রহ করে সেদিনের হিসাব লিখে যাকাত ক্যালকুলেটরে যাকাতের পরিমাণ নির্ণয় করে নিন।\n\nআল্লাহ তাআলা আপনার যাকাত কবুল করুন এবং সম্পদে বরকত দান করুন।",
                'button' => 'যাকাত হিসাব করুন',
                'footnote' => 'আপনি মাসউদ আলিমী ওয়েবসাইটে যাকাত দিবসের রিমাইন্ডার চালু করেছেন বলে এই ইমেইল পাঠানো হয়েছে। রিমাইন্ডার বদলাতে বা বন্ধ করতে যাকাত ক্যালকুলেটর পাতার “আপনার যাকাত দিবস” অংশে যান।',
            ],

            // Staff
            'staff.new_signup' => [
                'group' => 'staff', 'label' => 'স্টাফকে: নতুন শিক্ষার্থী রেজিস্ট্রেশন',
                'when' => 'কেউ নিজে অ্যাকাউন্ট খুললে (ইমেইল সেটআপের স্টাফ ঠিকানায়)',
                'placeholders' => ['name', 'roll'],
                'subject' => 'নতুন শিক্ষার্থী রেজিস্ট্রেশন — রোল {roll}',
                'headline' => 'নতুন শিক্ষার্থী রেজিস্ট্রেশন করেছেন',
                'body' => 'একজন শিক্ষার্থী নিজে অ্যাকাউন্ট খুলেছেন। কোনো পেইড কোর্সে রেজিস্ট্রেশন করলে আলাদা মেইল আসবে।',
                'button' => 'শিক্ষার্থীর প্রোফাইল দেখুন', 'footnote' => '',
            ],
            'staff.new_device' => [
                'group' => 'staff', 'label' => 'স্টাফকে: নতুন ডিভাইস থেকে লগইন',
                'when' => 'স্টাফ অ্যাকাউন্টে নতুন কোনো ব্রাউজার থেকে লগইন হলে (রিকভারি ইমেইলে)',
                'placeholders' => ['name'],
                'subject' => 'নতুন ডিভাইস থেকে আপনার অ্যাকাউন্টে লগইন',
                'headline' => 'নতুন ডিভাইস থেকে লগইন হয়েছে',
                'body' => "আপনার মাসউদ আলিমী অ্যাডমিন অ্যাকাউন্টে এমন একটি ব্রাউজার থেকে লগইন হয়েছে, যেটি থেকে আগে কখনো হয়নি।\n\nএটি আপনি হলে কিছু করতে হবে না। আপনি না হলে এখনই পাসওয়ার্ড বদলান এবং ডেভেলপারকে জানান।",
                'button' => 'পাসওয়ার্ড বদলান', 'footnote' => '',
            ],
        ];
    }

    /** What each placeholder means, for the editor. */
    public const PLACEHOLDERS = [
        'name' => 'শিক্ষার্থীর নাম',
        'course' => 'কোর্সের নাম',
        'roll' => 'রোল নম্বর',
        'receipt_no' => 'রসিদ নম্বর',
        'percent' => 'মঞ্জুরকৃত স্কলারশিপের শতাংশ',
        'amount_due' => 'বাকি পরিশোধযোগ্য টাকা',
        'status_note' => 'যাচাই চলছে / ওয়েটিং লিস্টের লাইন (নিজে থেকে বসে)',
        'payment_note' => '“এই ইমেইলটি রসিদ হিসেবে সেভ করুন” (টাকা পাঠালে নিজে থেকে বসে)',
        'scholarship_note' => '“আপনাকে …% স্কলারশিপ দেওয়া হয়েছে” (স্কলারশিপ থাকলে নিজে থেকে বসে)',
        'note_line' => 'উস্তাযের মন্তব্য (থাকলে নিজে থেকে বসে)',
        'group_line' => 'কোর্সের গ্রুপের লিংক (থাকলে নিজে থেকে বসে)',
        'code' => '৬ অঙ্কের কোড',
        'minutes' => 'কোড কত মিনিট কার্যকর',
        'email' => 'ইমেইল ঠিকানা',
        'next_step' => 'বাটন / অস্থায়ী পাসওয়ার্ড দিয়ে লগইনের লাইন (নিজে থেকে বসে)',
        'class' => 'লাইভ ক্লাসের নাম',
        'time_left' => 'ক্লাস শুরু হতে কত সময় বাকি (যেমন ১ দিন, ১ ঘণ্টা)',
        'course_note' => '“কোর্স: …” (কোর্সের ক্লাস হলে নিজে থেকে বসে)',
        'exam' => 'পরীক্ষার নাম',
        'start' => 'শুরুর তারিখ ও সময়',
        'end' => 'শেষের তারিখ ও সময়',
        'duration_note' => '“সময়: … মিনিট।” (থাকলে নিজে থেকে বসে)',
        'title' => 'আজ / … দিন পর আপনার যাকাত দিবস',
        'when_line' => 'যাকাত দিবসের হিজরি তারিখের লাইন',
    ];

    /** Groups for the editor page, in order. */
    public const GROUPS = [
        'course' => 'কোর্স ও রেজিস্ট্রেশন',
        'account' => 'অ্যাকাউন্ট ও নিরাপত্তা',
        'live' => 'লাইভ ক্লাস',
        'exam' => 'পরীক্ষা',
        'zakat' => 'যাকাত',
        'staff' => 'স্টাফের কাছে যায়',
    ];

    /**
     * The wording in use for a mail: the saved override, else the default.
     *
     * @return array{subject: string, headline: string, body: string, button: string, footnote: string, custom: bool}
     */
    public static function get(string $key): array
    {
        $default = self::all()[$key] ?? throw new \InvalidArgumentException("Unknown mail template {$key}");
        $row = MailTemplate::query()->where('key', $key)->first();

        return [
            'subject' => $row?->subject ?: $default['subject'],
            'headline' => $row?->headline ?: $default['headline'],
            'body' => $row?->body ?: $default['body'],
            'button' => $row?->button ?: ($default['button'] ?? ''),
            'footnote' => $row !== null ? (string) $row->footnote : ($default['footnote'] ?? ''),
            'custom' => $row !== null,
        ];
    }

    /**
     * Everything a mail needs, filled in: subject, headline, body paragraphs, button text and footnote.
     *
     * @return array{subject: string, headline: string, lines: list<string>, button: string, footnote: ?string}
     */
    public static function compose(string $key, array $vars): array
    {
        $t = self::get($key);

        return [
            'subject' => self::fill($t['subject'], $vars),
            'headline' => self::fill($t['headline'], $vars),
            'lines' => self::paragraphs($t['body'], $vars),
            'button' => self::fill($t['button'], $vars),
            'footnote' => ($f = self::fill($t['footnote'], $vars)) === '' ? null : $f,
        ];
    }

    /** Replace {placeholders}; unknown ones are left as typed so a mistake is visible in the preview. */
    public static function fill(string $text, array $vars): string
    {
        return trim(preg_replace_callback('/\{([a-z_]+)\}/', fn ($m) => array_key_exists($m[1], $vars) ? (string) $vars[$m[1]] : $m[0], $text));
    }

    /** The body as paragraphs (blank line = new paragraph), empty ones dropped. @return list<string> */
    public static function paragraphs(string $body, array $vars): array
    {
        $parts = preg_split('/\R\s*\R/u', str_replace("\r\n", "\n", $body)) ?: [];

        return array_values(array_filter(array_map(fn ($p) => trim(preg_replace('/[ \t]+/', ' ', self::fill($p, $vars))), $parts), 'strlen'));
    }
}
