<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Public course preview (owner 2026-12-19). `free_lessons` = how many of a course's first published classes
 * anyone may open without signing in (0 = none); the rest ask the visitor to register. `cover_path` = the
 * background image of the course's card on the homepage and of its public page (uploads disk).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->unsignedSmallInteger('free_lessons')->default(2)->after('is_published');
            $table->string('cover_path')->nullable()->after('free_lessons');
        });
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn(['free_lessons', 'cover_path']);
        });
    }
};
