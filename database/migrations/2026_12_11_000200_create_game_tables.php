<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * খেলাঘর — daily games (owner 2026-12-11). One puzzle per game per Dhaka day, the same for everyone; a player plays
 * it once. `answer` is the hidden key (never sent to the browser before that round is answered). A play belongs to a
 * signed-in user OR an anonymous browser token (guests may play the games that allow it). Practice only: never touches
 * scores, points or rankings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_puzzles', function (Blueprint $table) {
            $table->id();
            $table->string('game', 32);
            $table->date('puzzle_date');
            $table->json('payload');
            $table->json('answer');
            $table->timestamps();
            $table->unique(['game', 'puzzle_date']);
        });

        Schema::create('game_plays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('puzzle_id')->constrained('game_puzzles')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->char('guest_token', 40)->nullable();
            $table->json('answers');
            $table->unsignedSmallInteger('score')->default(0);
            $table->unsignedSmallInteger('max_score');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->unique(['puzzle_id', 'user_id']);
            $table->unique(['puzzle_id', 'guest_token']);
            $table->index(['user_id', 'finished_at']);
            $table->index(['guest_token', 'finished_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_plays');
        Schema::dropIfExists('game_puzzles');
    }
};
