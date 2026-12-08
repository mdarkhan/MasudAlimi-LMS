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

    public function envelope(): Envelope
    {
        return new Envelope(subject: in_array($this->purpose, [EmailCode::SIGNUP, EmailCode::VERIFY], true)
            ? "{$this->code} — ইমেইল যাচাইয়ের কোড · মাসউদ আলিমী"
            : "{$this->code} — পাসওয়ার্ড রিসেটের কোড · মাসউদ আলিমী");
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.one-time-code');
    }
}
