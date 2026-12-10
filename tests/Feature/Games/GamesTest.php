<?php

namespace Tests\Feature\Games;

use App\Models\GamePlay;
use App\Models\GamePuzzle;
use App\Models\Quiz;
use App\Models\QuizOption;
use App\Models\QuizQuestion;
use App\Services\Games\AyahGame;
use App\Services\Games\GameService;
use App\Services\Settings\SettingService;
use App\Support\QuranMeta;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** খেলাঘর: daily puzzles, round-by-round server checks, no key before answering, streaks, guests, feature switch. */
class GamesTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: QuizQuestion, 1: QuizOption, 2: QuizOption} */
    private function question(array $quizAttrs, string $body = 'প্রথম ওহি কোথায় নাজিল হয়?'): array
    {
        $quiz = Quiz::factory()->create($quizAttrs);
        $q = QuizQuestion::factory()->for($quiz)->create(['type' => 'single', 'body' => $body, 'explanation' => 'হেরা গুহায়।', 'is_active' => true]);
        $right = QuizOption::factory()->create(['question_id' => $q->id, 'body' => 'হেরা গুহা', 'is_correct' => true]);
        $wrong = QuizOption::factory()->create(['question_id' => $q->id, 'body' => 'সাওর গুহা', 'is_correct' => false]);

        return [$q, $right, $wrong];
    }

    private function released(): array
    {
        return ['status' => 'archived', 'results_released_at' => now()->subDay(), 'ends_at' => now()->subDays(2)];
    }

    public function test_daily_five_uses_only_released_questions_and_never_sends_the_key(): void
    {
        [$q, $right, $wrong] = $this->question($this->released());
        $this->question(['status' => 'published', 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour()], 'চলমান পরীক্ষার প্রশ্ন');
        $s = $this->makeStudent();

        $page = $this->actingAs($s)->get(route('games.show', 'daily_five'))->assertOk()->assertSee('প্রথম ওহি কোথায় নাজিল হয়?')->assertDontSee('চলমান পরীক্ষার প্রশ্ন');
        $this->assertStringNotContainsString('is_correct', $page->getContent());
        $puzzle = GamePuzzle::sole();
        // What the browser gets: body, quiz, type flag and option ids/text — nothing that marks the right option.
        $rounds = app(\App\Services\Games\DailyFiveGame::class)->present($puzzle);
        $this->assertSame(['body', 'quiz', 'multiple', 'options'], array_keys($rounds[0]));
        $this->assertSame([['id', 'body']], array_values(array_unique(array_map('array_keys', $rounds[0]['options']), SORT_REGULAR)));
        $this->assertSame([$q->id], $puzzle->payload['questions']);

        $this->actingAs($s)->postJson(route('games.answer', 'daily_five'), ['puzzle' => $puzzle->id, 'round' => 0, 'given' => [$wrong->id]])
            ->assertOk()->assertJson(['correct' => false, 'reveal' => ['correct_ids' => [$right->id], 'explanation' => 'হেরা গুহায়।'], 'score' => 0, 'max_score' => 1, 'finished' => true, 'streak' => 1]);

        // One go only: the round can never be answered again.
        $this->actingAs($s)->postJson(route('games.answer', 'daily_five'), ['puzzle' => $puzzle->id, 'round' => 0, 'given' => [$right->id]])->assertStatus(422);
        $this->assertSame(0, GamePlay::sole()->score);
    }

    public function test_daily_five_fails_closed_on_a_foreign_option_and_requires_sign_in(): void
    {
        [, $right] = $this->question($this->released());
        $s = $this->makeStudent();
        $this->actingAs($s)->get(route('games.show', 'daily_five'))->assertOk();
        $puzzle = GamePuzzle::sole();

        $this->actingAs($s)->postJson(route('games.answer', 'daily_five'), ['puzzle' => $puzzle->id, 'round' => 0, 'given' => [999999]])->assertStatus(422);
        $this->actingAs($s)->postJson(route('games.answer', 'daily_five'), ['puzzle' => $puzzle->id, 'round' => 1, 'given' => [$right->id]])->assertStatus(422);
        $this->assertSame(0, GamePlay::count());

        auth()->logout();
        $this->get(route('games.show', 'daily_five'))->assertOk()->assertSee(__('games.login_needed'))->assertDontSee('প্রথম ওহি');
        $this->postJson(route('games.answer', 'daily_five'), ['puzzle' => $puzzle->id, 'round' => 0, 'given' => [$right->id]])->assertForbidden();
    }

    public function test_an_unreleased_exam_never_feeds_the_daily_game(): void
    {
        $this->question(['status' => 'archived', 'results_released_at' => null, 'result_release_at' => now()->addDay(), 'ends_at' => now()->subDay()]);

        $this->actingAs($this->makeStudent())->get(route('games.show', 'daily_five'))->assertOk()->assertSee(__('games.not_available'))->assertDontSee('প্রথম ওহি');
        $this->assertSame(0, GamePuzzle::count());
    }

    public function test_the_ayah_game_is_deterministic_valid_and_open_to_guests(): void
    {
        $game = app(AyahGame::class);
        $date = CarbonImmutable::parse('2027-01-05');
        $this->assertEquals($game->generate($date), $game->generate($date));
        foreach (range(0, 40) as $d) {
            $built = $game->generate($date->addDays($d));
            foreach ($built['answer']['rounds'] as $k => $a) {
                $this->assertGreaterThan(1, $a['ayah']);
                $this->assertLessThanOrEqual(QuranMeta::AYAHS[$a['surah']], $a['ayah']);
                $round = $built['payload']['rounds'][$k];
                $this->assertSame(AyahGame::globalNumber($a['surah'], $a['ayah']), $round['verse']);
                $this->assertCount(4, array_unique($round['choices']));
                $this->assertContains($a['surah'], $round['choices']);
            }
        }
        $this->assertSame(1, AyahGame::globalNumber(1, 1));
        $this->assertSame(8, AyahGame::globalNumber(2, 1));
        $this->assertSame(6236, AyahGame::globalNumber(114, 6));

        // A guest plays; the surah is revealed only after answering, and a cookie remembers the play.
        $this->get(route('games.show', 'ayah'))->assertOk();
        $puzzle = GamePuzzle::where('game', 'ayah')->sole();
        $this->assertStringNotContainsString('"surah"', json_encode($puzzle->toArray()));
        $answer = $puzzle->answer['rounds'][0];
        $res = $this->postJson(route('games.answer', 'ayah'), ['puzzle' => $puzzle->id, 'round' => 0, 'given' => $answer['surah']])
            ->assertOk()->assertJson(['correct' => true, 'reveal' => ['surah' => $answer['surah'], 'ayah' => $answer['ayah']], 'finished' => false]);
        $cookie = $res->getCookie('game_guest', false);
        $this->assertNotNull($cookie);
        $play = GamePlay::sole();
        $this->assertNull($play->user_id);
        $this->assertSame(1, $play->score);

        // A surah that is not one of the four choices fails closed.
        $notOffered = collect(range(1, 114))->diff($puzzle->payload['rounds'][1]['choices'])->first();
        $this->withUnencryptedCookie('game_guest', $cookie->getValue())
            ->postJson(route('games.answer', 'ayah'), ['puzzle' => $puzzle->id, 'round' => 1, 'given' => $notOffered])->assertStatus(422);
    }

    public function test_a_stale_puzzle_is_refused_and_streaks_count_consecutive_days(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-02-10 10:00', 'Asia/Dhaka'));
        $s = $this->makeStudent();
        $service = app(GameService::class);
        $yesterday = $service->puzzle('ayah', $service->today()->subDay());

        $this->actingAs($s)->postJson(route('games.answer', 'ayah'), ['puzzle' => $yesterday->id, 'round' => 0, 'given' => 1])
            ->assertStatus(409)->assertJson(['stale' => true]);

        foreach ([3, 2, 1] as $back) {
            $p = $service->puzzle('ayah', $service->today()->subDays($back));
            GamePlay::create(['puzzle_id' => $p->id, 'user_id' => $s->id, 'answers' => [], 'score' => 3, 'max_score' => 5, 'finished_at' => now()]);
        }
        $this->actingAs($s)->get(route('games.index'))->assertOk()->assertSee(__('games.streak', ['n' => bn(3)]));

        // An unfinished play does not count; a gap breaks the streak.
        $old = $service->puzzle('ayah', $service->today()->subDays(5));
        GamePlay::create(['puzzle_id' => $old->id, 'user_id' => $s->id, 'answers' => [], 'score' => 0, 'max_score' => 5]);
        $this->assertSame(3, $service->streak(\App\Services\Games\GamePlayer::fromRequest(request()->setUserResolver(fn () => $s))));
    }

    public function test_the_feature_switch_hides_games_and_staff_see_the_admin_page(): void
    {
        $this->question($this->released());
        $this->actingAs($this->makeAdmin())->get(route('admin.games.index'))->assertOk()->assertSee('প্রথম ওহি কোথায় নাজিল হয়?');

        app(SettingService::class)->set(['feature_games' => false]);
        $this->get(route('games.index'))->assertNotFound();
        $this->actingAs($this->makeAdmin())->get(route('admin.games.index'))->assertNotFound();
    }
}
