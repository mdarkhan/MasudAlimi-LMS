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

    /** The wording comes from admin → ইমেইল টেমপ্লেট (App\Support\MailTemplates): the saved version, else the default. */
    private function template(): array
    {
        return \App\Support\MailTemplates::get('registration.'.$this->kind);
    }

    /** The {placeholders} the wording may use. */
    private function vars(): array
    {
        $r = $this->registration;
        $paid = filled($r->trx_id);

        return [
            'name' => $r->student?->name,
            'course' => $r->course?->title,
            'roll' => (string) $r->student?->roll,
            'receipt_no' => $r->receiptNo(),
            'percent' => (string) $r->scholarship_granted,
            'amount_due' => self::taka((int) $r->amountDue()),
            'status_note' => $r->status === CourseEnrollmentRequest::WAITLISTED
                ? 'সব আসন এখন পূর্ণ, তাই আপনি ওয়েটিং লিস্টে আছেন — আসন খালি হলেই জানানো হবে।'
                : 'যাচাইয়ের পর ইমেইলে রসিদ পাবেন।',
            'payment_note' => $paid ? 'এই ইমেইলটি আপনার পেমেন্টের রসিদ হিসেবে সেভ করুন।' : '',
            'scholarship_note' => $r->scholarship && $r->scholarship_granted !== null ? 'আপনাকে '.$r->scholarship_granted.'% স্কলারশিপ দেওয়া হয়েছে।' : '',
        ];
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: \App\Support\MailTemplates::fill($this->template()['subject'], $this->vars()));
    }

    public function content(): Content
    {
        $r = $this->registration;
        $course = $r->course;
        $student = $r->student;
        $paid = filled($r->trx_id);
        $tpl = $this->template();
        $vars = $this->vars();

        $headline = \App\Support\MailTemplates::fill($tpl['headline'], $vars);
        $lines = \App\Support\MailTemplates::paragraphs($tpl['body'], $vars);

        $student_rows = array_filter([
            'শিক্ষার্থী' => $student->name,
            'অভিভাবক' => $student->guardian_name,
            'রোল নম্বর' => (string) $student->roll,
            'টেলিগ্রাম / হোয়াটসঅ্যাপ' => $r->phone,
        ], 'filled');

        $payment = [];
        if ($r->course_fee) {
            $payment['কোর্স ফি'] = self::taka($r->course_fee);
        }
        if ($r->scholarship) {
            $payment['স্কলারশিপ'] = $r->scholarship_granted !== null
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
                // Same brand as the account (bKash → bKash): not repeated.
                'যে মাধ্যমে পাঠানো' => $r->sameChannel() ? null : $r->methodLabel(),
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
            $r->attendance_granted ? 'আপনি ক্লাস করবেন' : 'ক্লাস করতে চেয়েছেন' => $r->attendanceMode()
                ? __('registration.attendance_'.$r->attendanceMode(), [], 'bn').($r->onlineRefused() ? ' (অনলাইনের আবেদন মঞ্জুর হয়নি)' : '') : null,
        ], 'filled');

        // Only the approval (the receipt) carries every detail; the others name just what that step needs (owner 2026-12-29: short mails).
        $approved = $this->kind === 'approved';
        $sections = $approved
            ? ['রসিদ' => array_filter(['রসিদ নং' => $r->receiptNo(), 'অনুমোদনের তারিখ' => $r->decided_at?->format('d-m-Y')], 'filled') + $payment,
                'কোর্স' => $courseRows, 'শিক্ষার্থী' => $student_rows]
            : ['' => array_filter(['কোর্স' => $course->title, 'রোল নম্বর' => (string) $student->roll], 'filled')
                + (in_array($this->kind, ['received', 'scholarship'], true) ? $payment : [])];

        return new Content(markdown: 'emails.registration', with: [
            'headline' => $headline,
            'recipientName' => $student->name,
            'lines' => $lines,
            'statusLabel' => match ($this->kind) {
                'approved' => $paid ? 'পরিশোধিত ও যাচাইকৃত' : 'রেজিস্ট্রেশন সম্পন্ন',
                'scholarship' => 'স্কলারশিপ মঞ্জুর — বাকি ফি পরিশোধের অপেক্ষায়',
                'rejected' => 'গৃহীত হয়নি',
                'revoked' => 'বাতিল',
                default => $r->status === CourseEnrollmentRequest::WAITLISTED ? 'ওয়েটিং লিস্ট' : 'যাচাই চলছে',
            },
            'sections' => $sections,
            'look' => \App\Support\MailLook::for('registration.'.$this->kind),
            'note' => $r->decision_note && $this->kind !== 'received' ? $r->decision_note : null,
            'groupLink' => $this->kind === 'approved' ? $course->group_link : null,
            'buttonUrl' => $this->kind === 'approved' ? $this->courseUrl() : route('courses.register', $course),
            'buttonLabel' => \App\Support\MailTemplates::fill($tpl['button'], $vars),
            'footnote' => \App\Support\MailTemplates::fill($tpl['footnote'], $vars),
        ]);
    }

    /** "Go to the course": its classes in the student panel; until the first class is there, the course page itself. */
    private function courseUrl(): string
    {
        $course = $this->registration->course;

        return $course->publishedLessons()->isNotEmpty()
            ? route('student.courses.index', ['course' => $course->slug])
            : route('courses.show', $course);
    }

    private static function taka(int $amount): string
    {
        return '৳ '.number_format($amount).' টাকা';
    }
}
