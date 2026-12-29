<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Announcements (owner 2026-12-29): a third audience, "every active student except those on a course" — for
 * reminding the ones who have not registered yet. Only the enum grows; existing rows are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE announcements MODIFY audience ENUM('all', 'course', 'except_course') NOT NULL");
    }

    public function down(): void
    {
        DB::table('announcements')->where('audience', 'except_course')->update(['audience' => 'all']);
        DB::statement("ALTER TABLE announcements MODIFY audience ENUM('all', 'course') NOT NULL");
    }
};
