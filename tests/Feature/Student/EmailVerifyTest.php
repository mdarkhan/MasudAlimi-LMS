<?php

namespace Tests\Feature\Student;

use App\Mail\OneTimeCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** A student adds an email only by typing back the code mailed to it. */
class EmailVerifyTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_email_is_saved_only_after_the_code_is_typed_back(): void
    {
        Mail::fake();
        $s = $this->makeStudent(['email' => null]);

        $this->actingAs($s)->get(route('student.dashboard'))->assertOk()->assertSee(__('email_verify.card_title'));

        $this->actingAs($s)->post(route('student.email.send'), ['email' => 'New@Example.com'])->assertSessionHas('success');
        $code = null;
        Mail::assertSent(OneTimeCode::class, function ($m) use (&$code) {
            $code = $m->code;

            return $m->hasTo('new@example.com');
        });
        $this->assertNull($s->fresh()->email);   // not yet

        $this->actingAs($s)->post(route('student.email.verify'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->actingAs($s)->post(route('student.email.verify'), ['code' => $code])->assertSessionHas('success');

        $fresh = $s->fresh();
        $this->assertSame('new@example.com', $fresh->email);
        $this->assertNotNull($fresh->email_verified_at);
        $this->assertTrue($fresh->notify_by_email);
        $this->actingAs($fresh)->get(route('student.dashboard'))->assertDontSee(__('email_verify.card_title'));
    }

    public function test_an_address_used_by_another_account_is_refused_and_the_profile_cannot_set_email_directly(): void
    {
        Mail::fake();
        $this->makeStudent(['email' => 'taken@example.com']);
        $s = $this->makeStudent(['email' => null]);

        $this->actingAs($s)->post(route('student.email.send'), ['email' => 'TAKEN@example.com'])->assertSessionHasErrors('email');
        Mail::assertNothingSent();

        $this->actingAs($s)->put(route('student.profile.update'), ['email' => 'sneaky@example.com', 'phone' => '0170'])->assertRedirect();
        $this->assertNull($s->fresh()->email);
    }
}
