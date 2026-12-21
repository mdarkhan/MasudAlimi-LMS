<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When a student pays through "অন্যান্য" (a channel not in the list), they name it (owner 2026-12-21): payment_via.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('course_enrollment_requests', function (Blueprint $table) {
            $table->string('payment_via', 60)->nullable()->after('payment_method');
        });
    }

    public function down(): void
    {
        Schema::table('course_enrollment_requests', function (Blueprint $table) {
            $table->dropColumn('payment_via');
        });
    }
};
