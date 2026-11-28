<?php

namespace App\Services\Feedback;

use App\Models\FeedbackTemplate;
use Illuminate\Support\Collection;

/**
 * Ready-made question sets for the "new form" gallery, plus the admin's own saved templates.
 * Built-ins are code (Bengali content, never localised); saved ones are feedback_templates rows.
 * A template only pre-fills the builder — nothing is created until the admin saves the form.
 */
class FeedbackTemplates
{
    /**
     * @return array<string, array{title: string, description: string, icon: string, questions: list<array<string, mixed>>}>
     */
    public static function builtIn(): array
    {
        $q = fn (string $type, string $body, array $options = [], bool $required = true, bool $other = false, ?string $help = null) => [
            'type' => $type, 'body' => $body, 'help_text' => $help, 'is_required' => $required, 'allow_other' => $other, 'options' => $options,
        ];

        return [
            'course_end' => [
                'title' => 'কোর্স শেষের মূল্যায়ন',
                'description' => 'কোর্সটি কেমন লাগল, কী ভালো ছিল আর কোথায় উন্নতি দরকার — আপনার সৎ মতামত পরবর্তী ব্যাচকে আরও ভালো করতে সাহায্য করবে।',
                'icon' => 'courses',
                'questions' => [
                    $q('rating', 'সামগ্রিকভাবে কোর্সটিকে কত তারা দেবেন?'),
                    $q('single', 'কোর্সের বিষয়বস্তু আপনার জন্য কতটা উপকারী ছিল?', ['খুবই উপকারী', 'উপকারী', 'মোটামুটি', 'তেমন উপকারী নয়']),
                    $q('single', 'পড়ানোর গতি কেমন ছিল?', ['খুব দ্রুত', 'ঠিকঠাক', 'খুব ধীর']),
                    $q('multiple', 'কোন অংশগুলো সবচেয়ে ভালো লেগেছে?', ['ভিডিও দরস', 'লিখিত নোট', 'সাপ্তাহিক পরীক্ষা', 'প্রশ্নোত্তর পর্ব'], false, true),
                    $q('scale', 'বন্ধু বা পরিবারকে এই কোর্সে ভর্তি হতে কতটা সুপারিশ করবেন?', [], true, false, '১ = একদম না, ১০ = অবশ্যই'),
                    $q('yes_no', 'পরবর্তী কোর্সেও ভর্তি হতে চান?'),
                    $q('paragraph', 'কোর্সের সবচেয়ে ভালো দিক কোনটি?', [], false),
                    $q('paragraph', 'কোথায় উন্নতি করা দরকার বলে মনে করেন?', [], false),
                ],
            ],
            'class_review' => [
                'title' => 'আজকের দরস নিয়ে মতামত',
                'description' => 'আজকের ক্লাসটি কেমন লাগল — ছোট্ট কয়েকটি প্রশ্ন, এক মিনিটের বেশি লাগবে না।',
                'icon' => 'lessons',
                'questions' => [
                    $q('rating', 'আজকের দরস কেমন লেগেছে?'),
                    $q('single', 'আলোচনা কতটা বুঝতে পেরেছেন?', ['পুরোটা', 'বেশিরভাগ', 'কিছুটা', 'তেমন না']),
                    $q('yes_no', 'অডিও/ভিডিও ঠিকমতো শোনা ও দেখা গেছে?'),
                    $q('short_text', 'কোনো অংশ আবার বুঝিয়ে বলা দরকার?', [], false),
                ],
            ],
            'teaching' => [
                'title' => 'উস্তাযের পাঠদান মূল্যায়ন',
                'description' => 'উস্তাযের পড়ানোর ধরন নিয়ে আপনার মতামত। উত্তর নাম গোপন রেখে নেওয়াই ভালো।',
                'icon' => 'profile',
                'questions' => [
                    $q('rating', 'উস্তাযের বোঝানোর ধরন কেমন?'),
                    $q('single', 'প্রশ্ন করলে কতটা সন্তোষজনক উত্তর পান?', ['সবসময়', 'বেশিরভাগ সময়', 'মাঝে মাঝে', 'খুব কম']),
                    $q('single', 'ক্লাস কি সময়মতো শুরু ও শেষ হয়?', ['সবসময়', 'বেশিরভাগ সময়', 'প্রায়ই দেরি হয়']),
                    $q('multiple', 'কোনগুলো আরও বাড়ালে ভালো হয়?', ['উদাহরণ', 'প্রশ্নোত্তর', 'পুনরালোচনা', 'বাড়ির কাজ'], false, true),
                    $q('paragraph', 'উস্তাযের জন্য আপনার কোনো পরামর্শ বা দুআ', [], false),
                ],
            ],
            'exam' => [
                'title' => 'পরীক্ষা নিয়ে মতামত',
                'description' => 'সাম্প্রতিক পরীক্ষাটি কেমন ছিল — প্রশ্নের মান, সময় আর অনলাইন অভিজ্ঞতা।',
                'icon' => 'exam',
                'questions' => [
                    $q('single', 'প্রশ্ন কেমন কঠিন ছিল?', ['খুব সহজ', 'সহজ', 'মাঝারি', 'কঠিন', 'খুব কঠিন']),
                    $q('single', 'পরীক্ষার সময় যথেষ্ট ছিল?', ['যথেষ্ট ছিল', 'একটু কম ছিল', 'অনেক কম ছিল']),
                    $q('yes_no', 'প্রশ্নগুলো কি দরসে পড়ানো বিষয় থেকেই এসেছে?'),
                    $q('yes_no', 'অনলাইনে পরীক্ষা দিতে কোনো সমস্যা হয়েছে?'),
                    $q('paragraph', 'সমস্যা হয়ে থাকলে বা কোনো পরামর্শ থাকলে লিখুন', [], false),
                ],
            ],
            'website' => [
                'title' => 'ওয়েবসাইট ব্যবহারের অভিজ্ঞতা',
                'description' => 'ওয়েবসাইটটি ব্যবহার করতে কেমন লাগছে — যাতে আমরা এটি আরও সহজ করতে পারি।',
                'icon' => 'settings',
                'questions' => [
                    $q('rating', 'ওয়েবসাইট ব্যবহার করা কতটা সহজ?'),
                    $q('single', 'সাধারণত কী দিয়ে ব্যবহার করেন?', ['মোবাইল', 'কম্পিউটার/ল্যাপটপ', 'ট্যাব'], true, true),
                    $q('multiple', 'কোন অংশগুলো বেশি ব্যবহার করেন?', ['ক্লাস', 'পরীক্ষা', 'অনুশীলন', 'মেধাতালিকা', 'আমলনামা', 'মেসেজ'], false),
                    $q('yes_no', 'কোনো পাতা খুলতে বা কাজ করতে সমস্যা হয়েছে?'),
                    $q('paragraph', 'নতুন কী যোগ হলে ভালো হয়?', [], false),
                ],
            ],
            'event' => [
                'title' => 'অনুষ্ঠান / মাহফিল নিয়ে মতামত',
                'description' => 'অনুষ্ঠানটি কেমন লেগেছে — আয়োজন, সময় আর আলোচনার বিষয় নিয়ে আপনার মতামত।',
                'icon' => 'calendar',
                'questions' => [
                    $q('rating', 'সামগ্রিকভাবে অনুষ্ঠানটি কেমন লেগেছে?'),
                    $q('single', 'অনুষ্ঠানের সময় ও দৈর্ঘ্য কেমন ছিল?', ['ঠিকঠাক', 'খুব লম্বা', 'খুব ছোট']),
                    $q('yes_no', 'ভবিষ্যতে এমন অনুষ্ঠানে আবার আসতে চান?'),
                    $q('short_text', 'পরের অনুষ্ঠানে কোন বিষয়ে আলোচনা শুনতে চান?', [], false),
                ],
            ],
        ];
    }

    /**
     * What the builder should start from: a built-in key, "saved-{id}", or null for a blank form.
     *
     * @return array{title: string, description: string|null, questions: list<array<string, mixed>>}|null
     */
    public static function resolve(?string $key): ?array
    {
        if ($key === null || $key === '') {
            return null;
        }
        if (str_starts_with($key, 'saved-')) {
            $t = FeedbackTemplate::query()->find((int) substr($key, 6));

            return $t ? ['title' => $t->title, 'description' => $t->description, 'questions' => $t->questions] : null;
        }

        $t = self::builtIn()[$key] ?? null;

        return $t ? ['title' => $t['title'], 'description' => $t['description'], 'questions' => $t['questions']] : null;
    }

    /** @return Collection<int, FeedbackTemplate> */
    public static function saved(): Collection
    {
        return FeedbackTemplate::query()->latest()->get();
    }
}
