<?php

namespace Tests\Feature\Admin;

use App\Mail\TemporaryPasswordMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** "Reset password" on a student also mails the temporary password to the student's own address. */
class TemporaryPasswordMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_temporary_password_is_shown_and_mailed_to_the_student(): void
    {
        Mail::fake();
        $student = $this->makeStudent(['email' => 'kid@example.com']);

        $response = $this->actingAs($this->makeAdmin())->post(route('admin.students.reset-password', $student));
        $temp = session('temp_password');

        $response->assertSessionHas('temp_password_mail', ['status' => 'sent', 'email' => 'kid@example.com']);
        $this->assertTrue(Hash::check($temp, $student->fresh()->password));
        Mail::assertSent(TemporaryPasswordMail::class, fn ($m) => $m->hasTo('kid@example.com') && $m->password === $temp && $m->roll === (string) $student->roll);
        Mail::assertNotQueued(TemporaryPasswordMail::class);

        $this->get(route('admin.students.show', $student))->assertSee($temp)->assertSee('kid@example.com');
    }

    public function test_a_student_without_an_email_gets_no_mail_and_the_admin_is_told(): void
    {
        Mail::fake();
        $student = $this->makeStudent(['email' => null]);

        $this->actingAs($this->makeAdmin())->post(route('admin.students.reset-password', $student))
            ->assertSessionHas('temp_password')
            ->assertSessionHas('temp_password_mail', ['status' => 'none', 'email' => null]);
        Mail::assertNothingSent();
    }

    public function test_a_failed_send_keeps_the_reset_and_says_so(): void
    {
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('smtp down'));
        $student = $this->makeStudent(['email' => 'kid@example.com']);

        $this->actingAs($this->makeAdmin())->post(route('admin.students.reset-password', $student))
            ->assertSessionHas('temp_password_mail', ['status' => 'failed', 'email' => 'kid@example.com']);
        $this->assertTrue($student->fresh()->force_password_change);
        $this->assertTrue(Hash::check(session('temp_password'), $student->fresh()->password));
    }

    public function test_the_mail_renders_the_roll_and_password(): void
    {
        $html = (new TemporaryPasswordMail('ছাত্র', '101', 'Abc-123-xyz'))->render();
        $this->assertStringContainsString('Abc-123-xyz', $html);
        $this->assertStringContainsString(bn('101'), $html);
    }
}
