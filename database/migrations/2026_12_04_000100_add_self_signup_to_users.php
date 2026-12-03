<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Self sign-up (email + OTP, or Google) and bilingual names. Purely additive: every new column
 * is nullable or defaults to today's behaviour, so the existing students and staff are untouched.
 *
 *  - name_en / guardian_name_en: shown when the interface is English (Bengali `name` stays the record).
 *  - google_id: the Google account linked by "Sign in with Google" (unique, so one Google account = one user).
 *  - signup_method: null for admin-created / imported accounts; 'email' or 'google' for self sign-ups.
 *  - course_access: 'open' (every course, as today) or 'enrollment' (only approved courses — self sign-ups).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('name_en', 150)->nullable()->after('name');
            $table->string('guardian_name_en', 150)->nullable()->after('guardian_name');
            $table->string('google_id', 64)->nullable()->unique()->after('email_verified_at');
            $table->string('signup_method', 20)->nullable()->after('google_id');
            $table->enum('course_access', ['open', 'enrollment'])->default('open')->after('signup_method');
        });

        Schema::table('profile_change_requests', function (Blueprint $table) {
            $table->string('old_name_en', 150)->nullable()->after('old_guardian_name');
            $table->string('old_guardian_name_en', 150)->nullable()->after('old_name_en');
            $table->string('new_name_en', 150)->nullable()->after('new_guardian_name');
            $table->string('new_guardian_name_en', 150)->nullable()->after('new_name_en');
        });

        // One-time 6-digit codes sent by email (sign-up verification, password reset).
        // Only a hash of the code is stored; a row is single-use and short-lived.
        Schema::create('email_codes', function (Blueprint $table) {
            $table->id();
            $table->string('purpose', 20);                 // signup | reset
            $table->string('email', 190);
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            $table->index(['purpose', 'email']);
        });

        // A self-signed-up student asks to join a course; staff approve (→ course_user) or reject.
        Schema::create('course_enrollment_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('status', 12)->default('pending');   // pending | approved | rejected
            $table->text('message')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'course_id']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_enrollment_requests');
        Schema::dropIfExists('email_codes');

        Schema::table('profile_change_requests', function (Blueprint $table) {
            $table->dropColumn(['old_name_en', 'old_guardian_name_en', 'new_name_en', 'new_guardian_name_en']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['google_id']);
            $table->dropColumn(['name_en', 'guardian_name_en', 'google_id', 'signup_method', 'course_access']);
        });
    }
};
