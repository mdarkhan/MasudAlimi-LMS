<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Personal Quran data for signed-in readers (owner 2026-12-08): verse bookmarks and how many verses of each surah
 * they have memorised. Only references (surah/verse numbers) — never Quran text or audio.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quran_bookmarks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('surah');
            $table->unsignedSmallInteger('ayah');
            $table->timestamp('created_at')->nullable();
            $table->unique(['user_id', 'surah', 'ayah']);
        });

        Schema::create('quran_hifz', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('surah');
            $table->unsignedSmallInteger('memorized');
            $table->timestamp('updated_at')->nullable();
            $table->unique(['user_id', 'surah']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quran_hifz');
        Schema::dropIfExists('quran_bookmarks');
    }
};
