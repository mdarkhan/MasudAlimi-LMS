<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Welfare-fund payments (owner 2026-12-27): a student eligible for Zakat is given the fee by the masjid's সমাজ কল্যাণ ফান্ড and
 * pays it with a receipt like anyone else. fund_amount = how much of `amount` came from that fund (the whole fee, or a part
 * with the rest paid by the student); null = the student's own money. Entered by staff only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('course_enrollment_requests', function (Blueprint $table) {
            $table->unsignedInteger('fund_amount')->nullable()->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('course_enrollment_requests', function (Blueprint $table) {
            $table->dropColumn('fund_amount');
        });
    }
};
