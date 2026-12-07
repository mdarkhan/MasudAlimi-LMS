<?php

namespace Tests\Feature\Admin;

use App\Models\Amol;
use App\Models\AmolDayNote;
use App\Models\AmolEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class PerPageAndAmolBoardTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_lists_default_to_fifty_and_remember_the_chosen_size(): void
    {
        $admin = $this->makeAdmin();
        foreach (range(1, 60) as $i) {
            $this->makeStudent(['roll' => (string) (1000 + $i)]);
        }

        $this->actingAs($admin)->get(route('admin.students.index'))->assertOk()
            ->assertViewHas('students', fn ($p) => $p->perPage() === 50)
            ->assertSee(__('ui.per_page'));

        $this->actingAs($admin)->get(route('admin.students.index', ['per_page' => 100]))->assertOk()
            ->assertViewHas('students', fn ($p) => $p->perPage() === 100 && $p->count() === 60);
        $this->assertSame(100, $admin->fresh()->per_page);

        // Remembered on the next visit and on other lists.
        $this->actingAs($admin->fresh())->get(route('admin.students.index'))->assertViewHas('students', fn ($p) => $p->perPage() === 100);
        $this->actingAs($admin->fresh())->get(route('admin.quizzes.index'))->assertViewHas('quizzes', fn ($p) => $p->perPage() === 100);

        // Anything else is ignored.
        $this->actingAs($admin->fresh())->get(route('admin.students.index', ['per_page' => 5000]))
            ->assertViewHas('students', fn ($p) => $p->perPage() === 100);
    }

    private function deeds(int $n): Collection
    {
        return collect(range(1, $n))->map(fn ($i) => Amol::query()->create([
            'key' => 'deed-'.$i, 'label' => 'আমল '.$i, 'group' => null, 'sort_order' => $i, 'is_active' => true,
        ]));
    }

    private function tick(User $u, $deeds, string $date): void
    {
        foreach ($deeds as $d) {
            AmolEntry::query()->create(['user_id' => $u->id, 'amol_id' => $d->id, 'date' => $date, 'is_done' => true]);
        }
    }

    public function test_the_amol_board_shows_each_students_share_for_the_day_and_sorts_and_filters(): void
    {
        Amol::query()->delete();
        $deeds = $this->deeds(4);
        $today = now()->toDateString();
        $full = $this->makeStudent(['roll' => '1', 'name' => 'পূর্ণ শিক্ষার্থী']);
        $half = $this->makeStudent(['roll' => '2', 'name' => 'অর্ধেক শিক্ষার্থী']);
        $none = $this->makeStudent(['roll' => '3', 'name' => 'শূন্য শিক্ষার্থী']);
        $this->tick($full, $deeds, $today);
        $this->tick($half, $deeds->take(2), $today);
        AmolDayNote::query()->create(['user_id' => $half->id, 'date' => $today, 'note' => 'ভালো', 'commented_by' => $this->makeAdmin()->id, 'commented_at' => now()]);

        $admin = $this->makeAdmin();
        $res = $this->actingAs($admin)->get(route('admin.amol.index'))->assertOk();
        $res->assertViewHas('summary', fn ($s) => $s['full'] === 1 && $s['partial'] === 1 && $s['none'] === 1 && $s['noted'] === 1 && $s['average'] === 50);
        $res->assertViewHas('rows', fn ($p) => $p->pluck('percent')->all() === [100, 50, 0]);

        $this->actingAs($admin)->get(route('admin.amol.index', ['sort' => 'least']))
            ->assertViewHas('rows', fn ($p) => $p->pluck('student.roll')->all() === ['3', '2', '1']);
        $this->actingAs($admin)->get(route('admin.amol.index', ['filter' => 'none']))
            ->assertViewHas('rows', fn ($p) => $p->pluck('student.id')->all() === [$none->id]);
        $this->actingAs($admin)->get(route('admin.amol.index', ['filter' => 'noted']))
            ->assertViewHas('rows', fn ($p) => $p->pluck('student.id')->all() === [$half->id]);

        // An earlier day: nobody filled it.
        $this->actingAs($admin)->get(route('admin.amol.index', ['date' => now()->subDay()->toDateString()]))
            ->assertViewHas('summary', fn ($s) => $s['none'] === 3);
        // A future date is clamped to today.
        $this->actingAs($admin)->get(route('admin.amol.index', ['date' => now()->addDays(3)->toDateString()]))
            ->assertViewHas('date', fn ($d) => $d->isToday());
    }

    public function test_suspended_students_are_not_on_the_board(): void
    {
        $this->makeStudent(['roll' => '7', 'status' => User::STATUS_SUSPENDED]);
        $this->actingAs($this->makeAdmin())->get(route('admin.amol.index'))
            ->assertViewHas('summary', fn ($s) => $s['students'] === 0);
    }

    public function test_a_comment_can_be_written_on_the_board_card_and_shows_there(): void
    {
        $admin = $this->makeAdmin();
        $student = $this->makeStudent(['roll' => '501']);
        $today = now()->toDateString();

        $this->actingAs($admin)->postJson(route('admin.amol.note', $student), ['date' => $today, 'note' => 'মাশাআল্লাহ'])
            ->assertOk()->assertJson(['note' => 'মাশাআল্লাহ']);
        $this->assertSame('মাশাআল্লাহ', AmolDayNote::query()->where('user_id', $student->id)->value('note'));

        // The board carries it, so the card shows it and opens it for editing.
        $this->actingAs($admin)->get(route('admin.amol.index'))->assertOk()
            ->assertViewHas('notes', fn ($n) => $n[$student->id] === 'মাশাআল্লাহ');

        // Empty is refused as JSON, nothing changes.
        $this->actingAs($admin)->postJson(route('admin.amol.note', $student), ['date' => $today, 'note' => ''])
            ->assertStatus(422)->assertJsonValidationErrors('note');
    }

    public function test_student_lists_offer_the_same_page_size_and_remember_it(): void
    {
        $student = $this->makeStudent();

        $this->actingAs($student)->get(route('student.points', ['per_page' => 100]))->assertOk()
            ->assertViewHas('transactions', fn ($p) => $p->perPage() === 100);
        $this->assertSame(100, $student->fresh()->per_page);

        $this->actingAs($student->fresh())->get(route('student.courses.index'))->assertOk()
            ->assertViewHas('lessons', fn ($p) => $p->perPage() === 100);
        $this->actingAs($student->fresh())->get(route('student.leaderboards.overall'))->assertOk()
            ->assertViewHas('rows', fn ($p) => $p->perPage() === 100);
    }
}
