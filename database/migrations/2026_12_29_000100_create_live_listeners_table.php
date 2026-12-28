<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who is in a live audio class right now, and whom staff removed from it (owner 2026-12-29). Rows go a day after the class
 * (LiveListenerService::prune); this is not an attendance record.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('live_listeners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();   // null = a guest of a public class
            $table->string('who', 70);                       // "u:{id}", or "g:{hash of the guest's session}"
            $table->boolean('listening')->default(false);
            $table->string('session', 100)->nullable();      // their Cloudflare session, to cut the sound on removal
            $table->string('mid', 20)->nullable();
            $table->timestamp('joined_at')->nullable();
            $table->timestamp('seen_at')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
            $table->unique(['live_class_id', 'who']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('live_listeners');
    }
};
