<?php

namespace Tests\Feature;

use App\Models\LiveClass;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\QuizBuilder;
use Tests\TestCase;

/** Pages that renew a part of themselves when its time comes (x-ui.on-time, on-time.js, owner 2027-01-02). */
class OnTimeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-01-02 12:00'));
    }

    /** @return array{in: ?int, every: ?int}|null the part's milliseconds left and seconds between looks; null when the page has no such part */
    private function part(TestResponse $page, string $name): ?array
    {
        if (! preg_match('/<div data-on-time="'.$name.'"([^>]*)>/', $page->assertOk()->getContent(), $m)) {
            return null;
        }
        $read = fn (string $key) => preg_match('/data-'.$key.'="(\d+)"/', $m[1], $v) ? (int) $v[1] : null;

        return ['in' => $read('in'), 'every' => $read('every')];
    }

    private function quiz(array $attributes): Quiz
    {
        $quiz = Quiz::factory()->create($attributes + ['status' => Quiz::STATUS_PUBLISHED, 'point_cost' => 0]);
        QuizBuilder::for($quiz)->question(['ক', 'খ'], correctPositions: [1]);

        return $quiz->fresh();
    }

    public function test_an_exam_changes_when_it_opens_closes_and_shows_its_results(): void
    {
        $quiz = $this->quiz(['starts_at' => '2027-01-02 15:00', 'ends_at' => '2027-01-02 16:00', 'result_release_at' => '2027-01-02 18:00']);
        foreach (['12:00' => '15:00', '15:00' => '16:00', '16:00' => '18:00', '18:00' => null] as $now => $next) {
            $this->assertSame($next, $quiz->nextChangeAt(CarbonImmutable::parse("2027-01-02 $now"))?->format('H:i'), $now);
        }
        $quiz->results_released_at = '2027-01-02 16:30';   // released early: nothing left to wait for
        $this->assertNull($quiz->nextChangeAt(CarbonImmutable::parse('2027-01-02 17:00')));
    }

    public function test_the_exam_list_renews_itself_when_the_exam_opens(): void
    {
        $quiz = $this->quiz(['starts_at' => '2027-01-02 12:10', 'ends_at' => '2027-01-02 13:00']);
        $this->actingAs($this->makeStudent());

        $page = $this->get(route('student.exams.index'))->assertSee('liveCountdown', false)->assertDontSee(route('student.exams.start', $quiz));
        $this->assertSame(['in' => 600_000, 'every' => null], $this->part($page, 'exams'));
        $this->assertSame(600_000, $this->part($this->get(route('student.dashboard')), 'today')['in']);

        $this->travelTo(CarbonImmutable::parse('2027-01-02 12:10'));
        $page = $this->get(route('student.exams.index'))->assertSee(route('student.exams.start', $quiz));
        $this->assertSame(3_000_000, $this->part($page, 'exams')['in']);
    }

    public function test_the_result_page_renews_itself_when_the_results_come_out(): void
    {
        $quiz = $this->quiz(['starts_at' => '2027-01-02 11:00', 'ends_at' => '2027-01-02 12:30']);
        $student = $this->makeStudent();
        $attempt = QuizAttempt::factory()->create(['quiz_id' => $quiz->id, 'user_id' => $student->id, 'kind' => 'official',
            'status' => QuizAttempt::STATUS_SUBMITTED, 'submitted_at' => now(), 'final_score' => 1, 'calculated_score' => 1, 'total_marks_snapshot' => 1]);
        $this->actingAs($student);

        $this->assertSame(['in' => 1_800_000, 'every' => 30], $this->part($this->get(route('student.attempts.result', $attempt)), 'result'));
        $this->assertSame(['in' => 1_800_000, 'every' => 60], $this->part($this->get(route('student.results.index')), 'results'));

        $this->travelTo(CarbonImmutable::parse('2027-01-02 12:30'));
        $this->assertSame(['in' => null, 'every' => null], $this->part($this->get(route('student.attempts.result', $attempt)), 'result'));
        $this->assertSame(['in' => null, 'every' => null], $this->part($this->get(route('student.results.index')), 'results'));
    }

    public function test_a_live_class_renews_its_pages_but_never_while_it_is_followed_there(): void
    {
        $make = fn (array $attributes) => LiveClass::query()->create($attributes + ['audience' => 'public', 'title' => 'ক্লাস',
            'starts_at' => '2027-01-02 12:30', 'ends_at' => '2027-01-02 13:30'])->fresh();
        $audio = $make(['mode' => 'audio']);
        $video = $make(['url' => 'https://www.youtube.com/live/dQw4w9WgXcQ']);
        $student = $this->makeStudent();

        foreach ([$audio, $video] as $class) {
            $this->assertSame(1_200_000, $this->part($this->get(route('live.show', $class)), 'live')['in']);
        }
        $this->assertSame(1_200_000, $this->part($this->get(route('home')), 'live')['in']);
        $this->actingAs($student);
        $this->assertSame(1_200_000, $this->part($this->get(route('student.live.index')), 'live-list')['in']);

        // Open: the sound or the video is on the page now and stays untouched; the lists go on.
        $this->travelTo(CarbonImmutable::parse('2027-01-02 12:20'));
        foreach ([$audio, $video] as $class) {
            $this->assertSame(['in' => null, 'every' => null], $this->part($this->get(route('student.live.show', $class)), 'live'));
        }
        $this->assertSame(['in' => 600_000, 'every' => 60], $this->part($this->get(route('student.live.index')), 'live-list'));

        // A class still without its link: looked for every half minute.
        $none = $make(['audience' => 'students', 'url' => null]);
        $this->assertSame(30, $this->part($this->get(route('student.live.show', $none)), 'live')['every']);
        $none->forceFill(['cancelled_at' => now()])->save();
        $this->assertNull($none->fresh()->nextChangeAt());
    }
}
