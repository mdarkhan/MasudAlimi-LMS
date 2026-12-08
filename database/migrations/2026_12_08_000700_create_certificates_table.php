<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Course certificates (owner 2026-12-08). Staff issue them; anyone can check one at /verify/{code}. The name and
 * course title are kept as they were on the day of issue, so a later rename never changes an issued certificate.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->string('serial', 30)->unique();
            $table->string('code', 16)->unique();
            $table->string('student_name', 190);
            $table->string('student_name_en', 190)->nullable();
            $table->string('course_title', 190);
            $table->timestamp('issued_at');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'course_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificates');
    }
};
