<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Branches in live comments (owner 2026-12-28): which reply a reply answers. `parent_id` stays the comment that starts the
 * thread; null here = it answers that comment itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('live_comments', function (Blueprint $table) {
            $table->foreignId('reply_to_id')->nullable()->after('parent_id')->constrained('live_comments')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('live_comments', fn (Blueprint $table) => $table->dropConstrainedForeignId('reply_to_id'));
    }
};
