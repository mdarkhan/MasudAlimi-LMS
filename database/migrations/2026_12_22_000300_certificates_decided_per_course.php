<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which free course gives a certificate, and after how many classes, is the ustaz's decision (owner 2026-12-22): off
 * everywhere until chosen on the course form. certificates.mailed_at = the once-only guard of the congratulation mail
 * (certificates issued before this mail existed count as done).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->boolean('auto_certificate')->default(false)->change();
            $table->unsignedSmallInteger('certificate_lessons')->nullable()->after('auto_certificate');
        });
        DB::table('courses')->update(['auto_certificate' => false]);

        Schema::table('certificates', fn (Blueprint $table) => $table->timestamp('mailed_at')->nullable());
        DB::table('certificates')->update(['mailed_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('certificates', fn (Blueprint $table) => $table->dropColumn('mailed_at'));
        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn('certificate_lessons');
            $table->boolean('auto_certificate')->default(true)->change();
        });
    }
};
