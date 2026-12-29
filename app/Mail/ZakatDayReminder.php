<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Zakat day reminder (owner 2026-12-10). Carries only the date and a link to the calculator — never an amount. */
class ZakatDayReminder extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $headline,
        public string $line,
        public string $url,
        public string $recipientName,
        public ?string $mailSubject = null,
        public ?string $buttonLabel = null,
        public ?string $footnote = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject ?: $this->headline);
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.zakat-day-reminder', with: ['look' => \App\Support\MailLook::for('zakat')]);
    }
}
