<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Course registration (owner 2026-12-20): a course may take registrations (fee, seats, deadline, how to pay).
 * Such a course is open only to the students enrolled in it — for every student, not only self sign-ups.
 * A registration records how the fee was paid (or a scholarship request); staff check it and approve.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->string('registration', 8)->default('none')->after('free_lessons');   // none | open | closed
            $table->date('class_starts_on')->nullable()->after('registration');
            $table->string('class_schedule', 150)->nullable()->after('class_starts_on');
            $table->string('class_mode', 100)->nullable()->after('class_schedule');
            $table->unsignedInteger('fee')->nullable()->after('class_mode');
            $table->unsignedSmallInteger('seats')->nullable()->after('fee');
            $table->dateTime('registration_closes_at')->nullable()->after('seats');
            $table->string('eligibility', 150)->nullable()->after('registration_closes_at');
            $table->text('payment_info')->nullable()->after('eligibility');
            $table->text('details')->nullable()->after('payment_info');
            $table->string('group_link', 500)->nullable()->after('details');
        });

        Schema::table('course_enrollment_requests', function (Blueprint $table) {
            $table->string('phone', 30)->nullable()->after('message');
            $table->string('payment_method', 10)->nullable()->after('phone');   // bkash | nagad | rocket | other
            $table->string('payer_number', 30)->nullable()->after('payment_method');
            $table->string('trx_id', 40)->nullable()->after('payer_number');
            $table->boolean('scholarship')->default(false)->after('trx_id');
            $table->index(['course_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('course_enrollment_requests', function (Blueprint $table) {
            $table->dropIndex(['course_id', 'status']);
            $table->dropColumn(['phone', 'payment_method', 'payer_number', 'trx_id', 'scholarship']);
        });

        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn(['registration', 'class_starts_on', 'class_schedule', 'class_mode', 'fee', 'seats',
                'registration_closes_at', 'eligibility', 'payment_info', 'details', 'group_link']);
        });
    }
};
