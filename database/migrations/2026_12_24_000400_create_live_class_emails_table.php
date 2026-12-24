<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reminder emails of live classes, now several per class at times set by staff (owner 2026-12-24): one row per student,
 * class and time, so none is ever sent twice. live_class_deliveries keeps the bell reminders; its email_status is no
 * longer written.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('live_class_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('minutes_before');        // 0 = when the class begins
            $table->string('status', 10);                     // sent | failed
            $table->timestamps();
            $table->unique(['live_class_id', 'user_id', 'minutes_before']);
        });

        // Emails already sent were the single "one hour before" one.
        DB::table('live_class_emails')->insertUsing(
            ['live_class_id', 'user_id', 'minutes_before', 'status', 'created_at', 'updated_at'],
            DB::table('live_class_deliveries')->whereIn('email_status', ['sent', 'failed'])
                ->select('live_class_id', 'user_id', DB::raw('60'), 'email_status', 'created_at', 'updated_at'),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('live_class_emails');
    }
};
