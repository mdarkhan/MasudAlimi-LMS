<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The colour of an announcement's mail (App\Support\MailLook::ANNOUNCEMENT_TONES, owner 2026-12-29). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('announcements', fn (Blueprint $table) => $table->string('tone', 20)->default('green')->after('body'));
    }

    public function down(): void
    {
        Schema::table('announcements', fn (Blueprint $table) => $table->dropColumn('tone'));
    }
};
