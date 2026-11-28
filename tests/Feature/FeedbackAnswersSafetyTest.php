<?php

namespace Tests\Feature;

use App\Models\FeedbackForm;
use App\Models\FeedbackResponse;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Proof that the share-link + edit-after-responses release leaves ALREADY SUBMITTED answers exactly as they
 * were — for logged-in students, link (public) respondents and anonymous forms alike. Every test snapshots
 * every row of the three answer tables before an action and compares it byte-for-byte afterwards.
 * The only way to remove answers is an explicit, confirmed delete of an answered option/question.
 */
class FeedbackAnswersSafetyTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private FeedbackForm $named;

    private FeedbackForm $anonymous;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeAdmin();
        $this->named = $this->makeForm('নাম-সহ জরিপ', anonymous: false);
        $this->anonymous = $this->makeForm('নাম-গোপন জরিপ', anonymous: true);

        foreach ([$this->named, $this->anonymous] as $form) {
            $this->answerAsStudent($form, 0, null);
            $this->answerAsStudent($form, 1, 'দাওরায়ে হাদীস');        // an "other" answer
            $this->answerByLink($form, 2);
        }

        $this->assertSame(6, FeedbackResponse::query()->count());
        $this->assertSame(2, FeedbackResponse::query()->whereNull('user_id')->count());
    }

    private function makeForm(string $title, bool $anonymous): FeedbackForm
    {
        $this->actingAs($this->admin)->post(route('admin.feedback.store'), [
            'title' => $title,
            'is_anonymous' => $anonymous ? '1' : '0',
            'is_public' => '1',
            'questions' => [
                ['type' => 'single', 'body' => 'শিক্ষাগত যোগ্যাতা?', 'is_required' => '1', 'allow_other' => '1', 'options' => ['মাস্টার্স', 'অনার্স', 'হাফেজ']],
                ['type' => 'multiple', 'body' => 'কোনগুলো ভালো লেগেছে?', 'options' => ['ভিডিও', 'নোট', 'পরীক্ষা']],
                ['type' => 'yes_no', 'body' => 'আবার ভর্তি হবেন?'],
                ['type' => 'rating', 'body' => 'রেটিং'],
                ['type' => 'paragraph', 'body' => 'মন্তব্য'],
            ],
        ])->assertSessionHasNoErrors();
        $form = FeedbackForm::query()->latest('id')->firstOrFail();
        $this->actingAs($this->admin)->put(route('admin.feedback.status', $form), ['action' => 'open'])->assertSessionHasNoErrors();

        return $form->fresh();
    }

    private function answers(FeedbackForm $form, int $pick, ?string $other): array
    {
        $q = $form->questions()->with('options')->get();

        return [
            'answers' => [
                $q[0]->id => $other !== null ? 'other' : $q[0]->options[$pick]->id,
                $q[1]->id => [$q[1]->options[0]->id, $q[1]->options[2]->id],
                $q[2]->id => $q[2]->options[$pick % 2]->id,
                $q[3]->id => 3 + $pick % 3,
                $q[4]->id => 'জাযাকাল্লাহ '.$pick,
            ],
            'other' => $other !== null ? [$q[0]->id => $other] : [],
        ];
    }

    private function answerAsStudent(FeedbackForm $form, int $pick, ?string $other): void
    {
        $this->actingAs($this->makeStudent())->post(route('student.feedback.store', $form), $this->answers($form, $pick, $other))
            ->assertSessionHasNoErrors();
    }

    private function answerByLink(FeedbackForm $form, int $pick): void
    {
        auth()->logout();
        $this->flushSession();
        $this->post(route('feedback.public.store', $form->public_token), ['name' => 'অতিথি', 'phone' => '01711000000'] + $this->answers($form, $pick, null))
            ->assertSessionHasNoErrors();
    }

    /** Every stored answer, row by row (ids, values, timestamps). */
    private function snapshot(): array
    {
        return [
            'responses' => DB::table('feedback_responses')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
            'answers' => DB::table('feedback_answers')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
            'picks' => DB::table('feedback_answer_options')->orderBy('feedback_answer_id')->orderBy('feedback_option_id')->get()->map(fn ($r) => (array) $r)->all(),
        ];
    }

    /** What the builder posts when the edit page is saved as rendered (ids + marker + the response count). */
    private function builderPayload(FeedbackForm $form, ?callable $edit = null): array
    {
        $questions = $form->questions()->with('options')->get()->map(fn ($q) => [
            'id' => (string) $q->id, 'type' => $q->type, 'body' => $q->body, 'help_text' => (string) $q->help_text,
            'is_required' => $q->is_required ? '1' : '0', 'allow_other' => $q->allow_other ? '1' : '0',
            'options' => $q->options->map(fn ($o) => ['id' => (string) $o->id, 'body' => $o->body])->all(),
        ])->all();

        return [
            'title' => $form->title, 'is_anonymous' => $form->is_anonymous ? '1' : '0', 'is_public' => '1',
            'audience' => $form->audience, 'builder_sync' => '1', 'responses_seen' => (string) $form->responses()->count(),
            'questions' => $edit ? $edit($questions) : $questions,
        ];
    }

    private function save(FeedbackForm $form, array $payload)
    {
        return $this->actingAs($this->admin)->put(route('admin.feedback.update', $form), $payload);
    }

    public function test_the_new_migration_does_not_touch_answers(): void
    {
        $before = $this->snapshot();

        Artisan::call('migrate:rollback', ['--path' => 'database/migrations/2026_11_29_000100_add_slug_to_feedback_forms.php', '--force' => true]);
        Artisan::call('migrate', ['--path' => 'database/migrations/2026_11_29_000100_add_slug_to_feedback_forms.php', '--force' => true]);

        $this->assertSame($before, $this->snapshot());
        $this->assertNotNull($this->named->fresh()->slug);
    }

    public function test_saving_the_edit_page_unchanged_keeps_every_answer(): void
    {
        $before = $this->snapshot();

        foreach ([$this->named, $this->anonymous] as $form) {
            $this->actingAs($this->admin)->get(route('admin.feedback.edit', $form))->assertOk();
            $this->save($form, $this->builderPayload($form))->assertSessionHasNoErrors();
        }

        $this->assertSame($before, $this->snapshot());
    }

    public function test_spelling_fixes_reorders_and_additions_keep_every_answer(): void
    {
        $before = $this->snapshot();

        foreach ([$this->named, $this->anonymous] as $form) {
            $this->save($form, $this->builderPayload($form, function ($qs) {
                $qs[0]['body'] = 'শিক্ষাগত যোগ্যতা?';                       // spelling
                $qs[0]['options'][0]['body'] = 'মাস্টার্স কমপ্লিট';
                $qs[0]['options'][] = ['id' => '', 'body' => 'মাওলানা'];     // new option
                $qs[1]['options'] = array_reverse($qs[1]['options']);        // reorder options
                [$qs[3], $qs[4]] = [$qs[4], $qs[3]];                          // reorder questions
                $qs[] = ['id' => '', 'type' => 'short_text', 'body' => 'এলাকা?'];   // new question

                return $qs;
            }))->assertSessionHasNoErrors();
        }

        $this->assertSame($before, $this->snapshot());
        $this->assertTrue($this->anonymous->fresh()->is_anonymous);
    }

    public function test_a_page_opened_before_the_update_cannot_wipe_answers(): void
    {
        $before = $this->snapshot();
        $ids = $this->named->questions()->pluck('id')->all();

        // The previous builder posted questions WITHOUT ids or the marker (it rebuilt the list from scratch).
        $this->save($this->named, [
            'title' => 'নতুন শিরোনাম', 'is_anonymous' => '0', 'is_public' => '1',
            'questions' => [['type' => 'short_text', 'body' => 'সম্পূর্ণ নতুন প্রশ্ন']],
        ])->assertSessionHasNoErrors();

        $this->assertSame('নতুন শিরোনাম', $this->named->fresh()->title);
        $this->assertSame($ids, $this->named->questions()->pluck('id')->all());
        $this->assertSame($before, $this->snapshot());
    }

    public function test_clearing_an_answered_option_text_is_refused_not_deleted(): void
    {
        $before = $this->snapshot();

        $this->save($this->named, $this->builderPayload($this->named, function ($qs) {
            $qs[0]['options'][0]['body'] = '   ';

            return $qs;
        }))->assertSessionHasErrors();

        $this->assertSame($before, $this->snapshot());
    }

    public function test_responses_arriving_while_editing_block_a_stale_delete(): void
    {
        $payload = $this->builderPayload($this->named, function ($qs) {
            array_shift($qs[0]['options']);   // delete "মাস্টার্স" (the admin saw 1 pick)

            return $qs;
        });

        // Someone answers after the admin opened the page.
        $this->answerAsStudent($this->named, 0, null);
        $before = $this->snapshot();

        $this->save($this->named, $payload)->assertSessionHasErrors(['questions' => __('feedback.responses_arrived')]);
        $this->assertSame($before, $this->snapshot());
        $this->assertSame(3, $this->named->questions()->first()->options()->count());
    }

    public function test_link_rename_and_new_short_link_keep_every_answer(): void
    {
        $before = $this->snapshot();

        $this->actingAs($this->admin)->put(route('admin.feedback.slug', $this->named), ['slug' => 'education-survey'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.feedback.regenerate-link', $this->anonymous))->assertSessionHasNoErrors();

        $this->assertSame($before, $this->snapshot());
    }

    public function test_students_still_see_their_answers_and_anonymous_results_stay_nameless(): void
    {
        $this->save($this->named, $this->builderPayload($this->named, function ($qs) {
            $qs[0]['options'][1]['body'] = 'অনার্স কমপ্লিট';

            return $qs;
        }))->assertSessionHasNoErrors();

        $student = FeedbackResponse::query()->where('feedback_form_id', $this->named->id)->whereNotNull('user_id')->orderByDesc('id')->first()->student;
        $this->actingAs($student)->get(route('student.feedback.show', $this->named))->assertOk()->assertSee('দাওরায়ে হাদীস');

        $first = FeedbackResponse::query()->where('feedback_form_id', $this->named->id)->whereNotNull('user_id')->orderBy('id')->first()->student;
        $this->actingAs($first)->get(route('student.feedback.show', $this->named))->assertOk()->assertSee('মাস্টার্স');

        $this->save($this->anonymous, $this->builderPayload($this->anonymous))->assertSessionHasNoErrors();
        $names = FeedbackResponse::query()->where('feedback_form_id', $this->anonymous->id)->whereNotNull('user_id')->get()->map(fn ($r) => $r->student->name);
        $page = $this->actingAs($this->admin)->get(route('admin.feedback.results', $this->anonymous))->assertOk();
        foreach ($names as $name) {
            $page->assertDontSee($name);
        }
    }
}
