<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Feedback forms — a small Google-Forms-style survey the ustaz sends to students.
 *
 * feedback_forms            one survey (draft → open → closed), optionally about a course.
 * feedback_questions        its questions (text, choice, dropdown, yes/no, rating, 1–10 scale).
 * feedback_options          the choices of a choice question (yes/no gets two fixed ones).
 * feedback_responses        one student's submission — at most one per form (unique).
 * feedback_answers          that submission's answer to one question (text or rating).
 * feedback_answer_options   the choices a student ticked for a single/multiple question.
 *
 * Once a form has a response its questions/options/type/anonymity are frozen
 * (FeedbackFormService refuses the edit), so every stored answer keeps meaning what
 * the student saw.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feedback_forms', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 12)->default('draft');   // draft | open | closed
            // Anonymous: staff never see who answered. user_id is still stored, only to
            // enforce one response per student — it is never shown or exported.
            $table->boolean('is_anonymous')->default(false);
            $table->timestamp('closes_at')->nullable();         // optional auto-close
            // Who receives it: all active students | students enrolled in course_id | hand-picked (recipients table).
            $table->string('audience', 12)->default('all');
            // Shareable link: anyone with /f/{public_token} may answer (name/phone/email first), while open.
            $table->boolean('is_public')->default(false);
            $table->string('public_token', 40)->nullable()->unique();
            $table->timestamp('published_at')->nullable();      // first time it was opened
            $table->timestamp('reminded_at')->nullable();       // last manual "remind non-responders"
            // The automatic "closes within 24 h" reminder went out (reset when closes_at changes).
            $table->timestamp('closing_reminder_sent_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'closes_at']);
        });

        Schema::create('feedback_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('feedback_form_id')->constrained()->cascadeOnDelete();
            // short_text | paragraph | single | multiple | dropdown | yes_no | rating (1–5) | scale (1–10)
            $table->string('type', 16);
            $table->text('body');
            $table->string('help_text', 500)->nullable();
            $table->boolean('is_required')->default(true);
            // single / multiple only: an extra "অন্যান্য: ____" choice; its text goes to feedback_answers.text_value.
            $table->boolean('allow_other')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['feedback_form_id', 'sort_order']);
        });

        Schema::create('feedback_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('feedback_question_id')->constrained()->cascadeOnDelete();
            $table->string('body', 500);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Hand-picked recipients when audience = selected.
        Schema::create('feedback_form_recipients', function (Blueprint $table) {
            $table->foreignId('feedback_form_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->primary(['feedback_form_id', 'user_id']);
        });

        // Admin-saved templates (the built-in ones live in code: App\Services\Feedback\FeedbackTemplates).
        Schema::create('feedback_templates', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->json('questions');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('feedback_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('feedback_form_id')->constrained()->cascadeOnDelete();
            // A student's response, or NULL for someone answering through the public link.
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('source', 10)->default('student');   // student | public
            // What a public respondent told us about themselves (never asked on an anonymous form).
            $table->string('respondent_name', 150)->nullable();
            $table->string('respondent_phone', 30)->nullable();
            $table->string('respondent_email', 190)->nullable();
            $table->timestamp('submitted_at');
            $table->timestamps();

            // One response per student (NULLs — public respondents — never collide).
            $table->unique(['feedback_form_id', 'user_id']);
        });

        Schema::create('feedback_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('feedback_response_id')->constrained()->cascadeOnDelete();
            $table->foreignId('feedback_question_id')->constrained()->cascadeOnDelete();
            $table->text('text_value')->nullable();                    // text answer, or the "other" text
            $table->unsignedTinyInteger('rating_value')->nullable();   // rating 1..5 / scale 1..10
            $table->timestamps();

            $table->unique(['feedback_response_id', 'feedback_question_id'], 'feedback_answers_response_question_unique');
        });

        Schema::create('feedback_answer_options', function (Blueprint $table) {
            $table->foreignId('feedback_answer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('feedback_option_id')->constrained()->cascadeOnDelete();

            $table->primary(['feedback_answer_id', 'feedback_option_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback_answer_options');
        Schema::dropIfExists('feedback_answers');
        Schema::dropIfExists('feedback_responses');
        Schema::dropIfExists('feedback_templates');
        Schema::dropIfExists('feedback_form_recipients');
        Schema::dropIfExists('feedback_options');
        Schema::dropIfExists('feedback_questions');
        Schema::dropIfExists('feedback_forms');
    }
};
