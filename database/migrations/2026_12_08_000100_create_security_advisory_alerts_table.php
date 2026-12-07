<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Security advisories the daily check has already reported to staff (one row per advisory), so the
 * same advisory is never announced twice. Holds only public advisory facts — no user data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_advisory_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('advisory_id', 64)->unique();
            $table->string('package', 191);
            $table->string('installed_version', 64);
            $table->string('affected_versions', 500);
            $table->string('severity', 16)->nullable();
            $table->string('title', 500);
            $table->string('link', 500)->nullable();
            $table->string('cve', 64)->nullable();
            $table->timestamp('notified_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_advisory_alerts');
    }
};
