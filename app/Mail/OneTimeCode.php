<?php

namespace App\Mail;

use App\Models\EmailCode;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** A 6-digit one-time code (sign-up verification or password reset). The code is the only secret in it. */
class OneTimeCode extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $purpose,
        public string $recipientName,
        public string $code,
        public int $minutes,
        public ?string $link = null,   // reset only: opens the new-password form with the code filled in
    ) {}

    /** Wording from admin → ইমেইল টেমপ্লেট (App\Support\MailTemplates); the code box and warning stay fixed. */
    private function wording(): array
    {
        $key = match ($this->purpose) {
            EmailCode::SIGNUP => 'account.signup_code',
            EmailCode::VERIFY => 'account.verify_code',
            default => 'account.reset_code',
        };

        return \App\Support\MailTemplates::compose($key, [
            'name' => $this->recipientName, 'code' => $this->code, 'minutes' => bn($this->minutes),
        ]);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->wording()['subject']);
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.one-time-code', with: ['look' => \App\Support\MailLook::for('account'), 'text' => $this->wording()]);
    }
}
