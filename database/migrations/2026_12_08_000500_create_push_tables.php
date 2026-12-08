<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phone/computer push notifications (owner 2026-12-08). A subscription is one browser that allowed notifications;
 * the outbox holds pushes waiting for the every-minute sender (no queue worker). `users.prayer_reminders` = the
 * student switched on prayer-time reminders on the amol page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('endpoint_hash', 64)->unique();
            $table->text('endpoint');
            $table->string('public_key', 255);
            $table->string('auth_token', 255);
            $table->string('label', 150)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->index('user_id');
        });

        Schema::create('push_outbox', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->string('body', 300)->nullable();
            $table->string('url', 500);
            $table->string('tag', 100)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->index(['sent_at', 'id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('prayer_reminders')->default(false)->after('notify_by_email');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('prayer_reminders'));
        Schema::dropIfExists('push_outbox');
        Schema::dropIfExists('push_subscriptions');
    }
};
