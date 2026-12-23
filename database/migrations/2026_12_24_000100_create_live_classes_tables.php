<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Live classes (owner 2026-12-23): the schedule and the link of classes held on Google Meet, Zoom or YouTube Live.
 * The sound and picture never touch this site; nothing about them is stored here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('live_classes', function (Blueprint $table) {
            $table->id();
            $table->uuid('series_id')->nullable()->index();   // classes made together as a weekly repeat
            $table->string('audience', 20);                   // course | students | public
            $table->foreignId('course_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('note')->nullable();
            $table->string('url', 1000)->nullable();          // may be added later
            $table->dateTime('starts_at')->index();
            $table->dateTime('ends_at')->index();
            $table->boolean('send_email')->default(true);
            $table->dateTime('cancelled_at')->nullable();
            $table->dateTime('ended_at')->nullable();         // staff ended it early
            $table->dateTime('staff_alerted_at')->nullable(); // "no link yet" bell, once
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // One row per student and class: which reminders went out, so none is ever sent twice.
        Schema::create('live_class_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->dateTime('soon_at')->nullable();
            $table->dateTime('live_at')->nullable();
            $table->string('email_status', 10)->nullable()->index();   // pending | sent | failed
            $table->timestamps();
            $table->unique(['live_class_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('live_class_deliveries');
        Schema::dropIfExists('live_classes');
    }
};
