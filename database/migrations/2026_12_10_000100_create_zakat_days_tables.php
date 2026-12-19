<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Zakat day reminders (owner 2026-12-10). A signed-in user's Zakat day: the calendar date they picked and its
 * Hijri day/month (the anniversary recurs on that Hijri date every year). Only the date and reminder choices
 * are stored — never any amount (financial inputs are never persisted).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('zakat_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->date('picked_date');
            $table->unsignedTinyInteger('hijri_day');
            $table->unsignedTinyInteger('hijri_month');
            $table->json('remind_days');            // subset of ZakatDayService::REMIND_OPTIONS, e.g. [7, 0]
            $table->boolean('email')->default(true);
            $table->timestamps();
        });

        // One row per reminder actually sent: the idempotency guard (safe to run the sweep hourly).
        Schema::create('zakat_day_sends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('zakat_day_id')->constrained()->cascadeOnDelete();
            $table->date('due_on');                 // the Gregorian date of that year's Zakat day
            $table->unsignedSmallInteger('days_before');
            $table->boolean('emailed')->default(false);
            $table->timestamp('created_at')->nullable();
            $table->unique(['zakat_day_id', 'due_on', 'days_before']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zakat_day_sends');
        Schema::dropIfExists('zakat_days');
    }
};
