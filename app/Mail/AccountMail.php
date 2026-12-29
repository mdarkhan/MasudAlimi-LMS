<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * A short account / enrolment message: welcome, "you already have an account", new sign-up and
 * enrolment-request notices to staff, and the enrolment decision to the student. Plain text lines
 * only (always escaped) — never a password or a score.
 */
class AccountMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  list<string>  $lines
     * @param  array<string, string>  $facts  label => value, shown as a small table
     * @param  string  $lookKey  the colour and sign (App\Support\MailLook): a mail template key, or alert / report / announcement
     * @param  ?string  $tone  a colour chosen by the writer, in place of the look's own
     * @param  ?string  $bodyHtml  an announcement written in the editor; sanitised again when shown (x-mail::rich)
     */
    public function __construct(
        public string $mailSubject,
        public string $headline,
        public ?string $recipientName,
        public array $lines,
        public ?string $buttonUrl = null,
        public ?string $buttonLabel = null,
        public array $facts = [],
        public ?string $footnote = null,
        public string $lookKey = 'default',
        public ?string $tone = null,
        public ?string $bodyHtml = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject);
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.account', with: ['look' => \App\Support\MailLook::for($this->lookKey, $this->tone)]);
    }
}
