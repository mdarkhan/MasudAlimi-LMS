<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Live classes, second part (owner 2026-12-24): a course's class (lesson) can itself be live, and the site has its own
 * live audio (Cloudflare Realtime). Only who is broadcasting right now is kept here — never any sound.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('live_classes', function (Blueprint $table) {
            $table->foreignId('lesson_id')->nullable()->after('course_id')->constrained()->cascadeOnDelete();
            $table->string('mode', 10)->default('link')->after('title');   // link (Meet / Zoom / YouTube) | audio (our own)
            $table->string('broadcast_key', 40)->nullable();       // the one browser tab that may broadcast
            $table->string('broadcast_session', 100)->nullable();  // its Cloudflare session, which listeners pull from
            $table->dateTime('broadcast_seen_at')->nullable();     // last sign of life; recent = on air
        });
    }

    public function down(): void
    {
        Schema::table('live_classes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lesson_id');
            $table->dropColumn(['mode', 'broadcast_key', 'broadcast_session', 'broadcast_seen_at']);
        });
    }
};
