<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\RegistrationMail;
use App\Models\Course;
use App\Models\CourseEnrollmentRequest;
use App\Models\MailTemplate;
use App\Models\PaymentAccount;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\MailTemplates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Mail templates (owner 2026-12-21, super admin only — routes in the role:super_admin group, menu under Email setup),
 * grouped by area (course, account, live, exam, zakat, staff):
 * every editable mail with when it is sent, its placeholders, a live preview filled with sample data, an editor for
 * the subject / headline / body / button, and "back to the default". Saved wording is used by the next mail sent.
 */
class MailTemplateController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): View
    {
        $items = [];
        foreach (MailTemplates::all() as $key => $default) {
            $items[$key] = [
                'default' => $default,
                'current' => MailTemplates::get($key),
                'preview' => $this->preview($key),
            ];
        }

        return view('admin.mail-templates.index', ['items' => $items, 'placeholders' => MailTemplates::PLACEHOLDERS, 'groups' => MailTemplates::GROUPS]);
    }

    public function update(Request $request, string $key): RedirectResponse
    {
        abort_unless(array_key_exists($key, MailTemplates::all()), 404);
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:200'],
            'headline' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
            'button' => ['nullable', 'string', 'max:60'],
            'footnote' => ['nullable', 'string', 'max:1000'],
        ]);

        $before = MailTemplate::query()->where('key', $key)->first()?->only(['subject', 'headline', 'body', 'button', 'footnote']);
        $row = MailTemplate::query()->updateOrCreate(['key' => $key], array_map(fn ($v) => is_string($v) ? trim($v) : $v, $data) + [
            'updated_by' => $request->user()->getKey(),
        ]);
        $this->audit->log('mail_template.updated', $row, $before, $row->only(['subject', 'headline', 'body', 'button', 'footnote']), $request->user());

        return redirect()->to(route('admin.mail-templates.index').'#'.str_replace('.', '-', $key))->with('success', __('admin.mt_saved'));
    }

    public function reset(Request $request, string $key): RedirectResponse
    {
        abort_unless(array_key_exists($key, MailTemplates::all()), 404);
        $row = MailTemplate::query()->where('key', $key)->first();
        if ($row) {
            $before = $row->only(['subject', 'headline', 'body', 'button', 'footnote']);
            $row->delete();
            $this->audit->log('mail_template.reset', $row, $before, null, $request->user());
        }

        return redirect()->to(route('admin.mail-templates.index').'#'.str_replace('.', '-', $key))->with('success', __('admin.mt_reset_done'));
    }

    /** The mail as it would look now, filled with sample data (nothing is saved or sent). */
    private function preview(string $key): string
    {
        try {
            return str_starts_with($key, 'registration.') ? $this->registrationPreview($key) : $this->otherPreview($key)->render();
        } catch (\Throwable $e) {
            report($e);

            return '<p style="font-family:sans-serif;color:#b91c1c;padding:1rem">'.e(__('admin.mt_preview_failed')).'</p>';
        }
    }

    /** Sample versions of the account, course, exam, zakat and staff mails. */
    private function otherPreview(string $key): \Illuminate\Mail\Mailable
    {
        $name = 'নমুনা শিক্ষার্থী';
        $link = route('login');
        $vars = [
            'name' => $name, 'roll' => '123', 'email' => 'student@example.com', 'course' => 'সূরা নূর থেকে নূর অর্জন',
            'note_line' => 'মন্তব্য: নমুনা মন্তব্য।', 'group_line' => 'কোর্সের গ্রুপে যোগ দিন: https://chat.whatsapp.com/example',
            'class' => 'সূরা নূর — ক্লাস ৫', 'time_left' => '১ ঘণ্টা', 'course_note' => 'কোর্স: সূরা নূর থেকে নূর অর্জন।',
            'exam' => 'সীরাত-৩৭', 'start' => '২৫/১২/২০২৬, ২০:০০', 'end' => '২৬/১২/২০২৬, ২২:০০', 'duration_note' => 'সময়: ২০ মিনিট।', 'end_note' => 'শেষ হবে ২৬/১২/২০২৬, ২২:০০।',
            'title' => 'আপনার যাকাত দিবস ৭ দিন পর', 'when_line' => '১০ রমজান ১৪৪৮ আপনার যাকাত দিবস।',
        ];
        $account = fn (array $facts = []) => (function () use ($key, $vars, $name, $link, $facts) {
            $t = MailTemplates::compose($key, $vars);

            return new \App\Mail\AccountMail($t['subject'], $t['headline'], $name, $t['lines'], $link, $t['button'], $facts, $t['footnote'], $key);
        })();

        return match ($key) {
            'account.signup_code' => new \App\Mail\OneTimeCode(\App\Models\EmailCode::SIGNUP, $name, '123456', 10),
            'account.verify_code' => new \App\Mail\OneTimeCode(\App\Models\EmailCode::VERIFY, $name, '123456', 10),
            'account.reset_code' => new \App\Mail\OneTimeCode(\App\Models\EmailCode::RESET, $name, '123456', 10, $link),
            'account.temp_password' => new \App\Mail\TemporaryPasswordMail($name, '123', 'Ab3xY9kQ', $link),
            'account.welcome' => $account(['রোল নম্বর' => '123', 'ইমেইল' => 'student@example.com']),
            'certificate.issued' => $account(['কোর্স' => $vars['course'], 'প্রদানের তারিখ' => now()->format('d-m-Y'), 'ক্রমিক নং' => 'MA-2026-00042', 'যাচাই কোড' => 'AB23CD45EF']),
            'staff.new_device' => $account(['সময়' => now()->format('d/m/Y, h:i A'), 'ডিভাইস' => 'Chrome · Windows', 'আইপি ঠিকানা' => '203.0.113.7']),
            'staff.new_signup' => $account(['রোল' => '123', 'নাম' => $name.' / Sample Student', 'ইমেইল' => 'student@example.com']),
            'live.reminder', 'live.started', 'exam.soon', 'exam.hour', 'exam.closing', 'exam.results' => (function () use ($key, $vars, $name, $link) {
                $t = MailTemplates::compose($key, $vars);

                return new \App\Mail\ExamNotification($t['subject'], $t['headline'], implode("\n\n", $t['lines']), $link, $t['button'], $name, $t['footnote'], $key);
            })(),
            'zakat.reminder' => (function () use ($vars, $name, $link) {
                $t = MailTemplates::compose('zakat.reminder', $vars);

                return new \App\Mail\ZakatDayReminder($t['headline'], implode("\n\n", $t['lines']), $link, $name, $t['subject'], $t['button'], $t['footnote']);
            })(),
            default => $account(),
        };
    }

    private function registrationPreview(string $key): string
    {
        $kind = substr($key, strlen('registration.'));
        $course = (new Course)->forceFill([
            'id' => 0, 'slug' => Course::query()->where('is_published', true)->orderByRaw("registration = 'none'")->orderBy('sort_order')->value('slug') ?? 'sample-course', 'title' => 'সূরা নূর থেকে নূর অর্জন', 'fee' => 700,
            'class_starts_on' => now()->addDays(10), 'class_ends_on' => now()->addMonths(3),
            'class_schedule' => 'প্রতি শনি ও মঙ্গলবার, বাদ এশা', 'class_mode' => 'অফলাইন',
            'group_link' => 'https://chat.whatsapp.com/example',
        ]);
        $student = (new User)->forceFill(['id' => 0, 'name' => 'নমুনা শিক্ষার্থী', 'guardian_name' => 'নমুনা অভিভাবক', 'roll' => '123']);
        $account = (new PaymentAccount)->forceFill(['kind' => 'bkash', 'label' => 'বিকাশ (সেন্ড মানি)', 'number' => '01XXXXXXXXX']);
        $scholarship = $kind === 'scholarship';

        $r = (new CourseEnrollmentRequest)->forceFill([
            'id' => 42, 'status' => match ($kind) {
                'scholarship' => CourseEnrollmentRequest::PAYMENT_DUE,
                'received' => CourseEnrollmentRequest::PENDING,
                'rejected', 'revoked' => CourseEnrollmentRequest::REJECTED,
                default => CourseEnrollmentRequest::APPROVED,
            },
            'phone' => '01XXXXXXXXX', 'course_fee' => 700,
            'scholarship' => $scholarship, 'scholarship_percent' => $scholarship ? 90 : null, 'scholarship_granted' => $scholarship ? 80 : null,
            'payment_method' => $scholarship ? null : 'bkash', 'payer_number' => $scholarship ? null : '01XXXXXXXXX',
            'trx_id' => $scholarship ? null : 'ABC123XYZ', 'amount' => $scholarship ? null : 700, 'paid_on' => $scholarship ? null : now()->subDay(),
            'decided_at' => in_array($kind, ['received'], true) ? null : now(),
            'decision_note' => $kind === 'rejected' ? 'ট্রানজেকশন আইডিটি মেলেনি।' : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $r->setRelation('course', $course)->setRelation('student', $student)->setRelation('account', $scholarship ? null : $account);

        return (new RegistrationMail($r, $kind))->render();
    }
}
