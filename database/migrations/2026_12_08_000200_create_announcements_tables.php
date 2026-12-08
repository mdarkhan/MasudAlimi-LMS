<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Announcements to students (owner 2026-12-08): one message → bell for every addressed student, and email to
 * those with an address. `announcement_recipients` fixes who it was for at send time and tracks the email
 * (sent by `announcements:send-emails` in small batches — no queue worker).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->text('body');
            $table->string('link', 500)->nullable();
            $table->enum('audience', ['all', 'course']);
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('send_email')->default(true);
            $table->unsignedInteger('recipients_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('announcement_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // null = no email to send; 'pending' → 'sent' | 'failed'
            $table->enum('email_status', ['pending', 'sent', 'failed'])->nullable();
            $table->timestamp('emailed_at')->nullable();
            $table->unique(['announcement_id', 'user_id']);
            $table->index(['email_status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_recipients');
        Schema::dropIfExists('announcements');
    }
};
