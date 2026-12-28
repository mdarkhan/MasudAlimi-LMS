<?php

use App\Models\CourseEnrollmentRequest;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who typed a registration in (owner 2026-12-28): a staff member for one entered at the office, null when the student
 * registered themselves. Registrations made before this are filled in from the audit log.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('course_enrollment_requests', function (Blueprint $table) {
            $table->foreignId('entered_by')->nullable()->after('message')->constrained('users')->nullOnDelete();
        });
        $this->backfill();
    }

    public function backfill(): void
    {
        $students = DB::table('course_enrollment_requests')->pluck('user_id', 'id');
        DB::table('audit_logs')->where('action', 'enrollment.registered')->where('auditable_type', CourseEnrollmentRequest::class)
            ->whereNotNull('user_id')->orderBy('id')->get(['auditable_id', 'user_id'])
            ->keyBy('auditable_id')   // the last time it was registered is the one on screen
            ->filter(fn ($log) => isset($students[$log->auditable_id]) && (int) $students[$log->auditable_id] !== (int) $log->user_id)
            ->each(fn ($log) => DB::table('course_enrollment_requests')->where('id', $log->auditable_id)->update(['entered_by' => $log->user_id]));
    }

    public function down(): void
    {
        Schema::table('course_enrollment_requests', fn (Blueprint $table) => $table->dropConstrainedForeignId('entered_by'));
    }
};
