<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The temporary password a staff member issued with "reset password", sent to the student's own
 * address on file (owner decision 2026-12-04). Sent synchronously, never queued — a queued copy
 * would write the plaintext into the jobs table. The password is never logged; it still forces a
 * change at the next login.
 */
class TemporaryPasswordMail extends Mailable
{
    use Queueable;

    public function __construct(
        public string $recipientName,
        public string $roll,
        public string $password,
        public ?string $link = null,   // signed "set a new password" link (PasswordResetController::tempLinkFor)
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->wording()['subject']);
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.temporary-password', with: ['look' => \App\Support\MailLook::for('account.temp_password'), 'text' => $this->wording()]);
    }

    /** Wording from admin → ইমেইল টেমপ্লেট; the roll / password table and the warning stay fixed. */
    private function wording(): array
    {
        return \App\Support\MailTemplates::compose('account.temp_password', [
            'name' => $this->recipientName, 'roll' => bn($this->roll),
            'next_step' => $this->link
                ? 'নিচের বাটনে চাপ দিলেই সরাসরি নিজের নতুন পাসওয়ার্ড দেওয়ার পেজ খুলবে।'
                : 'নিচের অস্থায়ী পাসওয়ার্ড দিয়ে লগইন করুন — লগইনের পরপরই নিজের একটি নতুন পাসওয়ার্ড ঠিক করতে বলা হবে।',
        ]);
    }
}
