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
    /** @return array<string, array{label: string, when: string, placeholders: list<string>, subject: string, headline: string, body: string, button: string}> */
    public static function all(): array
    {
        return [
            'registration.received' => [
                'label' => 'রেজিস্ট্রেশন আবেদন পাওয়া গেছে',
                'when' => 'শিক্ষার্থী রেজিস্ট্রেশন ফর্ম বা বাকি ফির তথ্য জমা দিলে',
                'placeholders' => ['name', 'course', 'roll', 'status_note'],
                'subject' => 'রেজিস্ট্রেশন আবেদন গ্রহণ করা হয়েছে — {course}',
                'headline' => 'আপনার রেজিস্ট্রেশন আবেদন আমরা পেয়েছি',
                'body' => "\"{course}\" কোর্সে আপনার রেজিস্ট্রেশন আবেদন জমা হয়েছে। {status_note}",
                'button' => 'রেজিস্ট্রেশন পাতা দেখুন',
            ],
            'registration.scholarship' => [
                'label' => 'বৃত্তি মঞ্জুর — বাকি ফি পরিশোধ',
                'when' => 'উস্তায ১০০%-এর কম বৃত্তি মঞ্জুর করলে',
                'placeholders' => ['name', 'course', 'roll', 'percent', 'amount_due'],
                'subject' => 'বৃত্তি মঞ্জুর — বাকি ফি পরিশোধ করুন — {course}',
                'headline' => 'আপনার বৃত্তির আবেদন মঞ্জুর হয়েছে',
                'body' => "আলহামদুলিল্লাহ, \"{course}\" কোর্সে আপনার বৃত্তির আবেদন বিবেচনা করে {percent}% বৃত্তি মঞ্জুর করা হয়েছে।\n\nরেজিস্ট্রেশন সম্পন্ন করতে বাকি {amount_due} পরিশোধ করে রেজিস্ট্রেশন পাতায় পেমেন্টের তথ্য দিন। পেমেন্ট যাচাইয়ের পর আপনার রেজিস্ট্রেশন নিশ্চিত করা হবে।",
                'button' => 'বাকি ফি পরিশোধ করুন',
            ],
            'registration.approved' => [
                'label' => 'রেজিস্ট্রেশন সম্পন্ন — পেমেন্ট রসিদ',
                'when' => 'উস্তায রেজিস্ট্রেশন অনুমোদন করলে (১০০% বৃত্তিতেও)',
                'placeholders' => ['name', 'course', 'roll', 'receipt_no', 'payment_note', 'scholarship_note'],
                'subject' => 'রেজিস্ট্রেশন সম্পন্ন ও পেমেন্ট রসিদ — {course}',
                'headline' => 'আপনার রেজিস্ট্রেশন সম্পন্ন হয়েছে',
                'body' => "\"{course}\" কোর্সে আপনার রেজিস্ট্রেশন অনুমোদিত হয়েছে। {payment_note}\n\n{scholarship_note}\n\nএখন থেকে কোর্সের দারস, পরীক্ষা ও ঘোষণা আপনার প্যানেলে পাবেন।",
                'button' => 'কোর্সে যান',
            ],
            'registration.rejected' => [
                'label' => 'রেজিস্ট্রেশন গৃহীত হয়নি',
                'when' => 'উস্তায রেজিস্ট্রেশন বাতিল করলে (কারণ মন্তব্যে যায়)',
                'placeholders' => ['name', 'course', 'roll'],
                'subject' => 'রেজিস্ট্রেশন আবেদন — {course}',
                'headline' => 'রেজিস্ট্রেশন আবেদন গৃহীত হয়নি',
                'body' => "\"{course}\" কোর্সে আপনার রেজিস্ট্রেশন আবেদন এবার গ্রহণ করা সম্ভব হয়নি। কোনো তথ্য ভুল হয়ে থাকলে সঠিক তথ্য দিয়ে আবার আবেদন করতে পারেন, অথবা আমাদের সাথে যোগাযোগ করুন।",
                'button' => 'রেজিস্ট্রেশন পাতা দেখুন',
            ],
            'registration.revoked' => [
                'label' => 'অনুমোদন বাতিল',
                'when' => 'সুপার অ্যাডমিন আগের অনুমোদন বাতিল করলে',
                'placeholders' => ['name', 'course', 'roll'],
                'subject' => 'রেজিস্ট্রেশন বাতিল — {course}',
                'headline' => 'আপনার রেজিস্ট্রেশন বাতিল করা হয়েছে',
                'body' => "\"{course}\" কোর্সে আপনার রেজিস্ট্রেশন বাতিল করা হয়েছে। এ বিষয়ে কোনো প্রশ্ন থাকলে আমাদের সাথে যোগাযোগ করুন।",
                'button' => 'রেজিস্ট্রেশন পাতা দেখুন',
            ],
        ];
    }

    /** What each placeholder means, for the editor. */
    public const PLACEHOLDERS = [
        'name' => 'শিক্ষার্থীর নাম',
        'course' => 'কোর্সের নাম',
        'roll' => 'রোল নম্বর',
        'receipt_no' => 'রসিদ নম্বর',
        'percent' => 'মঞ্জুরকৃত বৃত্তির শতাংশ',
        'amount_due' => 'বাকি পরিশোধযোগ্য টাকা',
        'status_note' => 'যাচাই চলছে / অপেক্ষমাণ তালিকার লাইন (নিজে থেকে বসে)',
        'payment_note' => 'ফি যাচাই হয়েছে — রসিদ হিসেবে রাখুন (টাকা পাঠালে নিজে থেকে বসে)',
        'scholarship_note' => '“আপনাকে …% বৃত্তি দেওয়া হয়েছে” (বৃত্তি থাকলে নিজে থেকে বসে)',
    ];

    /**
     * The wording in use for a mail: the saved override, else the default.
     *
     * @return array{subject: string, headline: string, body: string, button: string, custom: bool}
     */
    public static function get(string $key): array
    {
        $default = self::all()[$key] ?? throw new \InvalidArgumentException("Unknown mail template {$key}");
        $row = MailTemplate::query()->where('key', $key)->first();

        return [
            'subject' => $row?->subject ?: $default['subject'],
            'headline' => $row?->headline ?: $default['headline'],
            'body' => $row?->body ?: $default['body'],
            'button' => $row?->button ?: $default['button'],
            'custom' => $row !== null,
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
