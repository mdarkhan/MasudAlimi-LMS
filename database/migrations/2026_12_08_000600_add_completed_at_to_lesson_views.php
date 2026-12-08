<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Done listening" per lesson (owner 2026-12-08). Opening a lesson (viewed_at) is no longer progress; a lesson
 * counts once the student marks it done or the site's own player reaches 90 %. Existing views are NOT back-filled
 * as done — opening a page is not listening to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lesson_views', function (Blueprint $table) {
            $table->timestamp('completed_at')->nullable()->after('viewed_at');
        });
    }

    public function down(): void
    {
        Schema::table('lesson_views', fn (Blueprint $t) => $t->dropColumn('completed_at'));
    }
};
