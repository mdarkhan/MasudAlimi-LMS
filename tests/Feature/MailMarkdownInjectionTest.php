<?php

namespace Tests\Feature;

use App\Mail\AccountMail;
use App\Mail\AskUstazQuestion;
use App\Mail\ContactMessage;
use App\Mail\OneTimeCode;
use App\Models\EmailCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Visitor-typed Markdown must reach the reader as plain text, never as a link or an image. */
class MailMarkdownInjectionTest extends TestCase
{
    use RefreshDatabase;

    private const LINK = '[যাচাই করুন](https://evil.example/login)';

    private const IMAGE = '![x](https://evil.example/p.png)';

    private function assertInert(string $html): void
    {
        $this->assertDoesNotMatchRegularExpression('/<(a|img)\b[^>]*evil\.example/i', $html);
        $this->assertStringContainsString(self::LINK, html_entity_decode($html));
    }

    public function test_public_form_mails_do_not_turn_visitor_text_into_links_or_images(): void
    {
        $body = "প্রশ্ন\n\n".self::LINK."\n\n".self::IMAGE."\n\n\\".self::LINK;

        $this->assertInert((new AskUstazQuestion('নাম '.self::LINK, 'a@b.test', null, self::IMAGE, $body, 'now'))->render());
        $this->assertInert((new ContactMessage('নাম '.self::LINK, 'a@b.test', null, self::IMAGE, $body, 'now'))->render());
    }

    public function test_a_sign_up_name_cannot_put_a_link_in_a_mail_to_someone_elses_address(): void
    {
        $name = 'নাম '.self::LINK;

        $this->assertInert((new OneTimeCode(EmailCode::SIGNUP, $name, '123456', 10))->render());
        $this->assertInert((new AccountMail(
            mailSubject: 's', headline: $name, recipientName: $name, lines: [$name, self::IMAGE],
            buttonUrl: 'https://good.example', buttonLabel: 'লগইন', footnote: $name,
        ))->render());
    }

    public function test_the_mails_own_links_still_work(): void
    {
        $html = (new AskUstazQuestion('নাম', 'a@b.test', null, null, 'প্রশ্ন', 'now'))->render();

        $this->assertStringContainsString('href="'.config('app.url'), $html);
    }
}
