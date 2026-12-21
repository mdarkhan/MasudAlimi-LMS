<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-12-21:
 *  - recovery_email: staff sign in with a login name kept in users.email (not an address), so a forgotten password
 *    had nowhere to go. A staff member sets a verified address here; the reset code goes to it.
 *  - mail_templates: the super admin edits the wording of the registration mails (subject, headline, body, button);
 *    a row overrides the built-in default, deleting it goes back to the default.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('recovery_email', 190)->nullable()->after('email');
        });

        Schema::create('mail_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('subject', 200);
            $table->string('headline', 200);
            $table->text('body');
            $table->string('button', 60)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_templates');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('recovery_email');
        });
    }
};
