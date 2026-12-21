<?php

namespace App\Mail;

use App\Models\CourseEnrollmentRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Course registration mails to the student (owner 2026-12-21), all in the site's mail design:
 *  - received: the form arrived (what was sent, "being checked");
 *  - approved: the receipt — registration complete, payment verified, receipt number, payment + course details;
 *  - scholarship: a scholarship below 100 % was granted — pay the rest from the registration page;
 *  - rejected: not accepted this time (with the reason);
 *  - revoked:  an approval was cancelled by the super admin.
 * Plain text only, always escaped.
 */
class RegistrationMail extends Mailable
{
    use Queueable, SerializesModels;

    public const KINDS = ['received', 'scholarship', 'approved', 'rejected', 'revoked'];

    public function __construct(public CourseEnrollmentRequest $registration, public string $kind) {}

    public function envelope(): Envelope
    {
        $course = $this->registration->course->title;

        return new Envelope(subject: match ($this->kind) {
            'approved' => 'রেজিস্ট্রেশন সম্পন্ন ও পেমেন্ট রসিদ — '.$course,
            'scholarship' => 'বৃত্তি মঞ্জুর — বাকি ফি পরিশোধ করুন — '.$course,
            'rejected' => 'রেজিস্ট্রেশন আবেদন — '.$course,
            'revoked' => 'রেজিস্ট্রেশন বাতিল — '.$course,
            default => 'রেজিস্ট্রেশন আবেদন গ্রহণ করা হয়েছে — '.$course,
        });
    }

    public function content(): Content
    {
        $r = $this->registration;
        $course = $r->course;
        $student = $r->student;
        $paid = filled($r->trx_id);

        $headline = match ($this->kind) {
            'approved' => 'আপনার রেজিস্ট্রেশন সম্পন্ন হয়েছে',
            'scholarship' => 'আপনার বৃত্তির আবেদন মঞ্জুর হয়েছে',
            'rejected' => 'রেজিস্ট্রেশন আবেদন গৃহীত হয়নি',
            'revoked' => 'আপনার রেজিস্ট্রেশন বাতিল করা হয়েছে',
            default => 'আপনার রেজিস্ট্রেশন আবেদন আমরা পেয়েছি',
        };

        $lines = match ($this->kind) {
            'approved' => array_values(array_filter([
                '"'.$course->title.'" কোর্সে আপনার রেজিস্ট্রেশন অনুমোদিত হয়েছে।'
                    .($paid ? ' আপনার পাঠানো ফি যাচাই করে সঠিক পাওয়া গেছে — এই ইমেইলটি আপনার পেমেন্টের রসিদ হিসেবে সংরক্ষণ করুন।' : ''),
                $r->scholarship ? 'আপনাকে '.$r->scholarship_granted.'% বৃত্তি দেওয়া হয়েছে।' : null,
                'এখন থেকে কোর্সের দারস, পরীক্ষা ও ঘোষণা আপনার প্যানেলে পাবেন।',
            ])),
            'scholarship' => [
                'আলহামদুলিল্লাহ, "'.$course->title.'" কোর্সে আপনার বৃত্তির আবেদন বিবেচনা করে '.$r->scholarship_granted.'% বৃত্তি মঞ্জুর করা হয়েছে।',
                'রেজিস্ট্রেশন সম্পন্ন করতে বাকি '.self::taka((int) $r->amountDue()).' পরিশোধ করে রেজিস্ট্রেশন পাতায় পেমেন্টের তথ্য দিন। পেমেন্ট যাচাইয়ের পর আপনার রেজিস্ট্রেশন নিশ্চিত করা হবে।',
            ],
            'rejected' => ['"'.$course->title.'" কোর্সে আপনার রেজিস্ট্রেশন আবেদন এবার গ্রহণ করা সম্ভব হয়নি।'
                .' কোনো তথ্য ভুল হয়ে থাকলে সঠিক তথ্য দিয়ে আবার আবেদন করতে পারেন, অথবা আমাদের সাথে যোগাযোগ করুন।'],
            'revoked' => ['"'.$course->title.'" কোর্সে আপনার রেজিস্ট্রেশন বাতিল করা হয়েছে। এ বিষয়ে কোনো প্রশ্ন থাকলে আমাদের সাথে যোগাযোগ করুন।'],
            default => ['"'.$course->title.'" কোর্সে আপনার রেজিস্ট্রেশন আবেদন জমা হয়েছে।'
                .($r->status === CourseEnrollmentRequest::WAITLISTED
                    ? ' সব আসন এখন পূর্ণ, তাই আপনি অপেক্ষমাণ তালিকায় আছেন — আসন খালি হলেই জানানো হবে।'
                    : ' আমরা তথ্য যাচাই করে অনুমোদনের পর আপনাকে নিশ্চিতকরণ ইমেইল ও রসিদ পাঠাব।')],
        };

        $student_rows = array_filter([
            'শিক্ষার্থী' => $student->name,
            'রোল নম্বর' => (string) $student->roll,
            'টেলিগ্রাম / হোয়াটসঅ্যাপ' => $r->phone,
        ], 'filled');

        $payment = [];
        if ($r->course_fee) {
            $payment['কোর্স ফি'] = self::taka($r->course_fee);
        }
        if ($r->scholarship) {
            $payment['বৃত্তি'] = $r->scholarship_granted !== null
                ? $r->scholarship_granted.'% (মঞ্জুর)'
                : ($r->scholarship_percent ?? 100).'% (আবেদন)';
            if ($r->scholarship_granted !== null && $r->amountDue() > 0 && ! $paid) {
                $payment['পরিশোধযোগ্য'] = self::taka((int) $r->amountDue());
            }
        }
        if ($paid) {
            $payment += array_filter([
                'পরিশোধিত অর্থ' => $r->amount ? self::taka($r->amount) : null,
                'পেমেন্টের মাধ্যম' => $r->account?->summary(),
                'যে মাধ্যমে পাঠানো' => __('registration.method_'.$r->payment_method),
                'প্রেরকের নম্বর' => $r->isCash() ? null : $r->payer_number,
                ($r->isCash() ? 'রসিদ নম্বর' : 'ট্রানজেকশন আইডি') => $r->trx_id,
                'পরিশোধের তারিখ' => $r->paid_on?->format('d-m-Y'),
            ], 'filled');
        }

        $courseRows = array_filter([
            'কোর্স' => $course->title,
            'ক্লাস শুরু' => $course->class_starts_on?->format('d-m-Y'),
            'ক্লাস শেষ' => $course->class_ends_on?->format('d-m-Y'),
            'দিন ও সময়' => $course->class_schedule,
            'পদ্ধতি' => $course->class_mode,
        ], 'filled');

        return new Content(markdown: 'emails.registration', with: [
            'headline' => $headline,
            'recipientName' => $student->name,
            'lines' => $lines,
            'receiptNo' => $this->kind === 'approved' ? $r->receiptNo() : null,
            'statusLabel' => match ($this->kind) {
                'approved' => $paid ? 'পরিশোধিত ও যাচাইকৃত' : 'রেজিস্ট্রেশন সম্পন্ন',
                'scholarship' => 'বৃত্তি মঞ্জুর — বাকি ফি পরিশোধের অপেক্ষায়',
                'rejected' => 'গৃহীত হয়নি',
                'revoked' => 'বাতিল',
                default => $r->status === CourseEnrollmentRequest::WAITLISTED ? 'অপেক্ষমাণ তালিকা' : 'যাচাই চলছে',
            },
            'decidedAt' => in_array($this->kind, ['scholarship', 'approved', 'rejected', 'revoked'], true) ? $r->decided_at?->format('d-m-Y, h:i A') : null,
            'submittedAt' => $r->updated_at?->format('d-m-Y, h:i A'),
            'studentRows' => $student_rows,
            'paymentRows' => $payment,
            'courseRows' => $courseRows,
            'note' => $r->decision_note && $this->kind !== 'received' ? $r->decision_note : null,
            'groupLink' => $this->kind === 'approved' ? $course->group_link : null,
            'buttonUrl' => $this->kind === 'approved' ? route('student.courses.index', ['course' => $course->slug]) : route('courses.register', $course),
            'buttonLabel' => match ($this->kind) { 'approved' => 'কোর্সে যান', 'scholarship' => 'বাকি ফি পরিশোধ করুন', default => 'রেজিস্ট্রেশন পাতা দেখুন' },
        ]);
    }

    private static function taka(int $amount): string
    {
        return '৳ '.number_format($amount).' টাকা';
    }
}
