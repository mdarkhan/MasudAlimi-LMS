<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Free courses and online/offline attendance (owner 2026-12-22).
 *
 *  - courses.is_free: no application and no approval; a student joins (and leaves) with one click. auto_certificate:
 *    finishing every class of a free course issues the certificate by itself.
 *  - courses.attendance_choice: the registration form asks "online or offline"; online_needs_reason: online must be
 *    justified. The request keeps what was asked, why, and what staff allowed; course_user keeps the mode in force.
 *
 * The courses that take no registration and have no fee become free. Applications still waiting for one of them are
 * settled: those students are enrolled and told by the bell.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->boolean('is_free')->default(false)->after('is_published')->index();
            $table->boolean('auto_certificate')->default(true)->after('is_free');
            $table->boolean('attendance_choice')->default(false)->after('class_mode');
            $table->boolean('online_needs_reason')->default(true)->after('attendance_choice');
        });
        Schema::table('course_user', function (Blueprint $table) {
            $table->string('attendance', 10)->nullable();
        });
        Schema::table('course_enrollment_requests', function (Blueprint $table) {
            $table->string('attendance', 10)->nullable()->after('phone');
            $table->string('attendance_reason', 500)->nullable()->after('attendance');
            $table->string('attendance_granted', 10)->nullable()->after('attendance_reason');
        });

        DB::table('courses')->where('registration', 'none')->where(fn ($q) => $q->whereNull('fee')->orWhere('fee', 0))
            ->update(['is_free' => true]);
        DB::table('courses')->where('registration', '!=', 'none')->update(['attendance_choice' => true]);

        $this->settleWaitingApplications();
    }

    private function settleWaitingApplications(): void
    {
        $waiting = DB::table('course_enrollment_requests as r')->join('courses as c', 'c.id', '=', 'r.course_id')
            ->where('c.is_free', true)->where('r.status', 'pending')->whereNull('r.trx_id')
            ->get(['r.id', 'r.user_id', 'r.course_id', 'c.title', 'c.slug']);

        foreach ($waiting as $r) {
            DB::table('course_user')->insertOrIgnore(['course_id' => $r->course_id, 'user_id' => $r->user_id, 'enrolled_at' => now()]);
            DB::table('course_enrollment_requests')->where('id', $r->id)->update(['status' => 'approved', 'decided_at' => now(), 'updated_at' => now()]);
            DB::table('app_notifications')->where('subject_type', 'enrollment_request')->where('subject_id', $r->id)->delete();
            DB::table('app_notifications')->insertOrIgnore([
                'user_id' => $r->user_id, 'type' => 'enrollment_decision', 'subject_type' => 'course_joined', 'subject_id' => $r->course_id,
                'title' => mb_substr('"'.$r->title.'" কোর্সে আপনি যুক্ত হয়েছেন', 0, 255), 'body' => null,
                'url' => route('student.courses.index', ['course' => $r->slug]), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('course_enrollment_requests', fn (Blueprint $t) => $t->dropColumn(['attendance', 'attendance_reason', 'attendance_granted']));
        Schema::table('course_user', fn (Blueprint $t) => $t->dropColumn('attendance'));
        Schema::table('courses', fn (Blueprint $t) => $t->dropColumn(['is_free', 'auto_certificate', 'attendance_choice', 'online_needs_reason']));
    }
};
