<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Owner request (2026-12-06): an anonymous feedback form may let each respondent CHOOSE to give their
 * identity (name, roll, father's name, phone, email). The form stays `is_anonymous` (no name is ever
 * derived from an account); `identity_optional` adds the choice. What a respondent volunteers is stored
 * as typed in the response's respondent_* columns. `identity_default_given` picks which choice the form
 * starts on (staff setting); the respondent can always switch.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feedback_forms', function (Blueprint $table) {
            $table->boolean('identity_optional')->default(false)->after('is_anonymous');
            // Which choice is preselected on such a form: false = "stay anonymous", true = "give my identity".
            $table->boolean('identity_default_given')->default(false)->after('identity_optional');
        });
        Schema::table('feedback_responses', function (Blueprint $table) {
            $table->string('respondent_roll', 30)->nullable()->after('respondent_name');
            $table->string('respondent_guardian', 150)->nullable()->after('respondent_roll');
        });
    }

    public function down(): void
    {
        Schema::table('feedback_responses', function (Blueprint $table) {
            $table->dropColumn(['respondent_roll', 'respondent_guardian']);
        });
        Schema::table('feedback_forms', function (Blueprint $table) {
            $table->dropColumn(['identity_optional', 'identity_default_given']);
        });
    }
};
