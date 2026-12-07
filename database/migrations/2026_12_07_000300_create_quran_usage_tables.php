<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Al-Quran page usage (owner 2026-12-07): how long people read and listen. Only counters — never any Quran text or
 * audio (that still streams from Al Quran Cloud). One row per visitor per day, and one row per surah per day.
 * `visitor` is a random id the browser makes for itself (no IP, no fingerprint); `user_id` only when signed in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quran_visitor_days', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->char('visitor', 32);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('read_seconds')->default(0);
            $table->unsignedInteger('listen_seconds')->default(0);
            $table->timestamps();
            $table->unique(['date', 'visitor']);
            $table->index('date');
        });

        Schema::create('quran_surah_days', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->unsignedTinyInteger('surah');
            $table->unsignedInteger('read_seconds')->default(0);
            $table->unsignedInteger('listen_seconds')->default(0);
            $table->unique(['date', 'surah']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quran_surah_days');
        Schema::dropIfExists('quran_visitor_days');
    }
};
