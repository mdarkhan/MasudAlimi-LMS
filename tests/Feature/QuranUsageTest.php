<?php

namespace Tests\Feature;

use App\Services\Quran\QuranUsageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Al-Quran usage: small counters from the page heartbeat, and the admin statistics built from them. */
class QuranUsageTest extends TestCase
{
    use RefreshDatabase;

    private string $vid = '0123456789abcdef0123456789abcdef';

    public function test_heartbeats_add_up_per_visitor_day_and_per_surah(): void
    {
        $this->post(route('quran.usage'), ['v' => $this->vid, 's' => 2, 'r' => 30, 'l' => 25])->assertNoContent();
        $this->post(route('quran.usage'), ['v' => $this->vid, 's' => 2, 'r' => 30, 'l' => 30])->assertNoContent();
        $this->post(route('quran.usage'), ['v' => $this->vid, 's' => 0, 'r' => 10])->assertNoContent();   // surah list page

        $row = DB::table('quran_visitor_days')->first();
        $this->assertSame(70, (int) $row->read_seconds);
        $this->assertSame(55, (int) $row->listen_seconds);
        $this->assertSame(1, DB::table('quran_visitor_days')->count());
        $this->assertSame(55, (int) DB::table('quran_surah_days')->where('surah', 2)->value('listen_seconds'));
        $this->assertSame(0, DB::table('quran_surah_days')->where('surah', 0)->count());
    }

    public function test_an_oversized_or_malformed_beat_is_not_believed(): void
    {
        $this->post(route('quran.usage'), ['v' => $this->vid, 's' => 1, 'r' => 99999, 'l' => 99999])->assertNoContent();
        $this->assertSame(QuranUsageService::MAX_DELTA, (int) DB::table('quran_visitor_days')->value('read_seconds'));

        $this->post(route('quran.usage'), ['v' => 'not-a-visitor-id', 'r' => 10])->assertSessionHasErrors('v');
    }

    public function test_a_signed_in_reader_is_attributed_and_shown_to_admins(): void
    {
        $student = $this->makeStudent(['roll' => '777']);
        $this->actingAs($student)->post(route('quran.usage'), ['v' => $this->vid, 's' => 36, 'r' => 60, 'l' => 60])->assertNoContent();
        $this->assertSame($student->id, (int) DB::table('quran_visitor_days')->value('user_id'));

        $this->actingAs($this->makeAdmin())->get(route('admin.quran-stats.index'))->assertOk()
            ->assertViewHas('report', fn ($r) => $r['visitors'] === 1 && $r['listen_seconds'] === 60 && $r['people']->first()->roll === '777')
            ->assertSee($student->display_name);

        $this->actingAs($this->makeAdmin())->get(route('admin.quran-stats.index', ['from' => '2020-01-01', 'to' => '2020-01-31']))->assertOk()
            ->assertViewHas('report', fn ($r) => $r['visitors'] === 0);
        $this->actingAs($this->makeAdmin())->get(route('admin.dashboard'))->assertOk()->assertSee(__('quran_stats.card_title'));
    }

    public function test_staff_reading_is_ignored_but_their_listening_counts(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->post(route('quran.usage'), ['v' => $this->vid, 's' => 1, 'r' => 30])->assertNoContent();
        $this->assertDatabaseCount('quran_visitor_days', 0);   // a staff visit alone is not a visit

        $this->actingAs($admin)->post(route('quran.usage'), ['v' => $this->vid, 's' => 1, 'r' => 30, 'l' => 20])->assertNoContent();
        $row = \Illuminate\Support\Facades\DB::table('quran_visitor_days')->sole();
        $this->assertSame([0, 20], [(int) $row->read_seconds, (int) $row->listen_seconds]);
    }

    public function test_students_cannot_open_the_statistics(): void
    {
        $this->actingAs($this->makeStudent())->get(route('admin.quran-stats.index'))->assertForbidden();
    }
}
