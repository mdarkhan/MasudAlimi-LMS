<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Wrong-question practice (owner 2026-12-08): every question a student got wrong in a finished, released exam or
 * practice comes back at growing intervals (Leitner boxes 1–5) until answered right five times in a row.
 * Practice only — never touches scores, attempts or rankings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('quiz_questions')->cascadeOnDelete();
            $table->unsignedTinyInteger('box')->default(1);
            $table->timestamp('due_at');
            $table->unsignedSmallInteger('right_count')->default(0);
            $table->unsignedSmallInteger('wrong_count')->default(0);
            $table->timestamp('last_reviewed_at')->nullable();
            $table->timestamp('mastered_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'question_id']);
            $table->index(['user_id', 'mastered_at', 'due_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_items');
    }
};
