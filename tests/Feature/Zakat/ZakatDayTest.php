<?php

namespace Tests\Feature\Zakat;

use App\Mail\ZakatDayReminder;
use App\Models\AppNotification;
use App\Models\User;
use App\Models\ZakatDay;
use App\Services\Calendar\CalendarService;
use App\Services\Settings\SettingService;
use App\Services\Zakat\ZakatDayService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ZakatDayTest extends TestCase
{
    use RefreshDatabase;

    private CalendarService $calendar;

    private ZakatDayService $days;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calendar = app(CalendarService::class);
        $this->days = app(ZakatDayService::class);
    }

    public function test_the_zakat_day_recurs_on_the_same_hijri_date_every_year(): void
    {
        $picked = CarbonImmutable::parse('2024-03-20');
        $h = $this->calendar->hijriOfDate($picked);

        $next = $this->calendar->nextHijriDate($h['month'], $h['day'], $picked->addDay());
        $this->assertSame([$h['month'], $h['day']], [$this->calendar->hijriOfDate($next)['month'], $this->calendar->hijriOfDate($next)['day']]);
        $this->assertSame($h['year'] + 1, $this->calendar->hijriOfDate($next)['year']);
        // A Hijri year is 354 or 355 days.
        $this->assertContains((int) $picked->diffInDays($next), [354, 355]);
    }

    public function test_the_admin_hijri_offset_moves_the_hijri_date(): void
    {
        $d = CarbonImmutable::parse('2025-06-01');
        $before = $this->calendar->hijriOfDate($d);
        app(SettingService::class)->set(['hijri_offset_days' => 1]);
        $after = $this->calendar->hijriOfDate($d);

        $this->assertNotSame([$before['month'], $before['day']], [$after['month'], $after['day']]);
    }

    public function test_a_thirtieth_falls_on_the_twenty_ninth_in_a_short_month(): void
    {
        // Find a 29-day Hijri month: its last day is the 29th and the next day starts a new month.
        $d = CarbonImmutable::parse('2025-01-01');
        for ($i = 0; $i < 400; $i++) {
            $h = $this->calendar->hijriOfDate($d->addDays($i));
            if ($h['day'] === 29 && $this->calendar->hijriOfDate($d->addDays($i + 1))['day'] === 1) {
                $short = $d->addDays($i);
                break;
            }
        }
        $this->assertTrue(isset($short));
        $m = $this->calendar->hijriOfDate($short)['month'];

        $found = $this->calendar->nextHijriDate($m, 30, $short->subDays(5));
        $this->assertTrue($found->equalTo($short), 'the 30th of a 29-day month is kept on its 29th');
    }

    public function test_describe_counts_days_left_and_since_and_knows_today(): void
    {
        $picked = CarbonImmutable::parse('2024-03-20');
        $h = $this->calendar->hijriOfDate($picked);
        $anniversary = $this->calendar->nextHijriDate($h['month'], $h['day'], $picked->addDay());

        $tenBefore = $this->days->describe($picked, $anniversary->subDays(10)->setTime(15, 0));
        $this->assertSame(10, $tenBefore['days_until']);
        $this->assertFalse($tenBefore['is_today']);

        $onDay = $this->days->describe($picked, $anniversary->setTime(9, 0));
        $this->assertTrue($onDay['is_today']);
        $this->assertSame(0, $onDay['days_until']);

        $after = $this->days->describe($picked, $anniversary->addDays(5));
        $this->assertSame(5, $after['days_since']);
        $this->assertGreaterThan(340, $after['days_until']);

        $this->assertTrue($tenBefore['first_year']);
        $this->assertFalse($onDay['first_year']);
        $this->assertFalse($after['first_year']);
        $this->assertSame(1, $this->days->describe($picked, $anniversary->addDay())['days_since']);

        // The card shows Hijri dates: the recurring day (no year) and the last one.
        $this->assertSame($this->days->hijriDayMonth($h), $after['day_label']);
        $this->assertStringContainsString('হিজরি', (string) $after['previous_hijri']);
    }

    public function test_anyone_may_look_a_date_up_and_bad_dates_are_refused(): void
    {
        $this->getJson(route('zakat.day.info', ['date' => '2024-03-20']))->assertOk()
            ->assertJsonStructure(['hijri', 'day_label', 'next_hijri', 'previous_hijri', 'days_until', 'is_today']);
        $this->getJson(route('zakat.day.info', ['date' => 'yesterday']))->assertStatus(422);
        $this->getJson(route('zakat.day.info', ['date' => '2099-01-01']))->assertStatus(422);
        // The Zakat year starts today or earlier — never a future date (owner 2026-12-21).
        $this->getJson(route('zakat.day.info', ['date' => now()->addDay()->toDateString()]))->assertStatus(422);
        $this->getJson(route('zakat.day.info', ['date' => now()->toDateString()]))->assertOk()->assertJson(['first_year' => true]);
        $this->actingAs($this->makeStudent())->post(route('zakat.day.save'), ['date' => now()->addDay()->toDateString()])
            ->assertSessionHasErrors('date');
    }

    public function test_within_the_first_hijri_year_no_zakat_is_due_yet(): void
    {
        $picked = CarbonImmutable::parse('2024-03-20');
        $h = $this->calendar->hijriOfDate($picked);
        $anniversary = $this->calendar->nextHijriDate($h['month'], $h['day'], $picked->addDay());

        // A month in: the first year is running, the Zakat day is the anniversary, nothing "since".
        $month = $this->days->describe($picked, $picked->addDays(30));
        $this->assertTrue($month['first_year']);
        $this->assertNull($month['previous']);
        $this->assertSame((int) $picked->addDays(30)->diffInDays($anniversary), $month['days_until']);

        // Picked today: the start of the Zakat year is not itself a Zakat day.
        $same = $this->days->describe($picked, $picked->setTime(10, 0));
        $this->assertTrue($same['first_year']);
        $this->assertFalse($same['is_today']);
        $this->assertGreaterThan(350, $same['days_until']);

        // The card explains it, with the hadith, and that advance Zakat is allowed.
        $this->get(route('zakat.index'))->assertOk()
            ->assertSee(__('zakat.day_first_title'))->assertSee('ইবনে মাজাহ, ১৭৯২')->assertSee('আবু দাউদ, ১৬২৪');
    }

    public function test_a_signed_in_user_saves_and_removes_their_zakat_day(): void
    {
        $this->post(route('zakat.day.save'), ['date' => '2024-03-20'])->assertRedirect(route('login'));

        $student = $this->makeStudent();
        $this->actingAs($student)->post(route('zakat.day.save'), ['date' => '2024-03-20', 'remind_days' => [0, 7, 99], 'email' => '1'])
            ->assertSessionHasErrors('remind_days.2');

        $this->actingAs($student)->post(route('zakat.day.save'), ['date' => '2024-03-20', 'remind_days' => [0, 7], 'email' => '1'])
            ->assertRedirect()->assertSessionHas('success', __('zakat.day_saved'));
        $row = ZakatDay::query()->where('user_id', $student->id)->firstOrFail();
        $h = $this->calendar->hijriOfDate(CarbonImmutable::parse('2024-03-20'));
        $this->assertSame([$h['month'], $h['day'], [7, 0], true], [$row->hijri_month, $row->hijri_day, $row->remind_days, $row->email]);

        // Saving again updates the same row.
        $this->actingAs($student)->post(route('zakat.day.save'), ['date' => '2024-05-01', 'remind_days' => [3]]);
        $this->assertSame(1, ZakatDay::query()->where('user_id', $student->id)->count());
        $this->assertFalse((bool) ZakatDay::query()->where('user_id', $student->id)->value('email'));

        $this->actingAs($student)->delete(route('zakat.day.destroy'))->assertSessionHas('success', __('zakat.day_removed'));
        $this->assertSame(0, ZakatDay::query()->count());
    }

    public function test_reminders_go_out_before_and_on_the_day_once_each(): void
    {
        Mail::fake();
        $student = $this->makeStudent(['email' => 'zd@example.test']);
        $picked = CarbonImmutable::parse('2024-03-20');
        $this->days->save($student, $picked, [7, 0], true);
        $h = $this->calendar->hijriOfDate($picked);
        $anniversary = $this->calendar->nextHijriDate($h['month'], $h['day'], $picked->addDay());

        // Not on an unchosen day, and never before 08:00.
        $this->assertSame(0, $this->days->run($anniversary->subDays(5)->setTime(10, 0))['notified']);
        $this->assertSame(0, $this->days->run($anniversary->subDays(7)->setTime(7, 30))['notified']);

        $stats = $this->days->run($anniversary->subDays(7)->setTime(9, 0));
        $this->assertSame(['notified' => 1, 'emailed' => 1], $stats);
        $this->assertSame(0, $this->days->run($anniversary->subDays(7)->setTime(15, 0))['notified'], 'once per reminder');

        $this->assertSame(1, $this->days->run($anniversary->setTime(8, 5))['notified']);
        Mail::assertSent(ZakatDayReminder::class, 2);
        Mail::assertSent(ZakatDayReminder::class, fn ($m) => $m->hasTo('zd@example.test') && str_contains($m->headline, 'আজ আপনার যাকাত দিবস'));

        $bell = AppNotification::query()->where('user_id', $student->id)->get();
        $this->assertCount(1, $bell, 'one bell row per Zakat day, refreshed');
        $this->assertSame(route('zakat.index'), $bell->first()->url);
    }

    public function test_no_email_when_switched_off_and_nothing_for_inactive_users_or_with_the_feature_off(): void
    {
        Mail::fake();
        $picked = CarbonImmutable::parse('2024-03-20');
        $h = $this->calendar->hijriOfDate($picked);
        $day = $this->calendar->nextHijriDate($h['month'], $h['day'], $picked->addDay())->setTime(10, 0);

        $quiet = $this->makeStudent(['email' => 'q@example.test']);
        $this->days->save($quiet, $picked, [0], false);
        $gone = $this->makeStudent(['email' => 'g@example.test', 'status' => User::STATUS_SUSPENDED]);
        $this->days->save($gone, $picked, [0], true);

        app(SettingService::class)->set(['feature_zakat_reminders' => false]);
        $this->assertSame(0, $this->days->run($day)['notified']);

        app(SettingService::class)->set(['feature_zakat_reminders' => true]);
        $this->assertSame(['notified' => 1, 'emailed' => 0], $this->days->run($day));
        Mail::assertNothingSent();
    }

    public function test_the_card_shows_on_the_calculator_and_the_student_page(): void
    {
        $this->get(route('zakat.index'))->assertOk()->assertSee('id="zakat-day"', false)->assertSee(__('zakat.day_guest'));

        $student = $this->makeStudent();
        $this->actingAs($student)->get(route('student.zakat-day'))->assertOk()
            ->assertSee(__('zakat.day_title'))->assertSee(__('zakat.day_save'))->assertSee(route('student.zakat-day'), false);

        app(SettingService::class)->set(['feature_zakat_reminders' => false]);
        $this->actingAs($student)->get(route('student.zakat-day'))->assertNotFound();
        $this->get(route('zakat.index'))->assertOk()->assertDontSee('id="zakat-day"', false);
    }
}
