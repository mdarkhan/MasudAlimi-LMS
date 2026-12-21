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
 * Mail templates (owner 2026-12-21, super admin only — routes in the role:super_admin group, menu under Email setup):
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

        return view('admin.mail-templates.index', ['items' => $items, 'placeholders' => MailTemplates::PLACEHOLDERS]);
    }

    public function update(Request $request, string $key): RedirectResponse
    {
        abort_unless(array_key_exists($key, MailTemplates::all()), 404);
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:200'],
            'headline' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
            'button' => ['nullable', 'string', 'max:60'],
        ]);

        $before = MailTemplate::query()->where('key', $key)->first()?->only(['subject', 'headline', 'body', 'button']);
        $row = MailTemplate::query()->updateOrCreate(['key' => $key], array_map(fn ($v) => is_string($v) ? trim($v) : $v, $data) + [
            'updated_by' => $request->user()->getKey(),
        ]);
        $this->audit->log('mail_template.updated', $row, $before, $row->only(['subject', 'headline', 'body', 'button']), $request->user());

        return redirect()->to(route('admin.mail-templates.index').'#'.str_replace('.', '-', $key))->with('success', __('admin.mt_saved'));
    }

    public function reset(Request $request, string $key): RedirectResponse
    {
        abort_unless(array_key_exists($key, MailTemplates::all()), 404);
        $row = MailTemplate::query()->where('key', $key)->first();
        if ($row) {
            $before = $row->only(['subject', 'headline', 'body', 'button']);
            $row->delete();
            $this->audit->log('mail_template.reset', $row, $before, null, $request->user());
        }

        return redirect()->to(route('admin.mail-templates.index').'#'.str_replace('.', '-', $key))->with('success', __('admin.mt_reset_done'));
    }

    /** The mail as it would look now, filled with sample data (nothing is saved or sent). */
    private function preview(string $key): string
    {
        $kind = substr($key, strlen('registration.'));
        $course = (new Course)->forceFill([
            'id' => 0, 'slug' => 'sample-course', 'title' => 'সূরা নূর থেকে নূর অর্জন', 'fee' => 700,
            'class_starts_on' => now()->addDays(10), 'class_ends_on' => now()->addMonths(3),
            'class_schedule' => 'প্রতি শনি ও মঙ্গলবার, বাদ এশা', 'class_mode' => 'অফলাইন',
            'group_link' => 'https://chat.whatsapp.com/example',
        ]);
        $student = (new User)->forceFill(['id' => 0, 'name' => 'নমুনা শিক্ষার্থী', 'roll' => '123']);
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

        try {
            return (new RegistrationMail($r, $kind))->render();
        } catch (\Throwable $e) {
            report($e);

            return '<p style="font-family:sans-serif;color:#b91c1c;padding:1rem">'.e(__('admin.mt_preview_failed')).'</p>';
        }
    }
}
