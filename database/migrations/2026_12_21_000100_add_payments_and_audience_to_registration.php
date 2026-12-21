<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Course registration, round 2 (owner 2026-12-21):
 *  - payment accounts the super admin sets up (Bangla QR merchant, bKash number, …) with their QR image;
 *  - a person's gender (asked at sign-up) so a women-only / men-only course and separate seats can be enforced;
 *  - who may take part (women / men / children + free text), seats per gender, the class end date;
 *  - on each registration: the account paid to, the amount, the date paid, the course fee at that time and the
 *    scholarship percentage asked for and the one granted (status payment_due until the rest is paid);
 *  - courses renumbered 1..N (two courses shared 0 and the up/down arrows could not move them).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 12);                         // bangla_qr | bkash | nagad | rocket | bank | other
            $table->string('label', 100);
            $table->string('account_name', 120)->nullable();   // merchant / account holder
            $table->string('number', 40)->nullable();          // wallet or bank account number
            $table->string('merchant_id', 40)->nullable();
            $table->string('terminal_id', 40)->nullable();
            $table->string('qr_path')->nullable();
            $table->text('instructions')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('gender', 6)->nullable()->after('guardian_name_en');   // female | male
        });

        Schema::table('courses', function (Blueprint $table) {
            $table->date('class_ends_on')->nullable()->after('class_starts_on');
            $table->boolean('audience_female')->default(false)->after('eligibility');
            $table->boolean('audience_male')->default(false)->after('audience_female');
            $table->boolean('audience_children')->default(false)->after('audience_male');
            $table->unsignedSmallInteger('seats_female')->nullable()->after('seats');
            $table->unsignedSmallInteger('seats_male')->nullable()->after('seats_female');
            $table->json('payment_account_ids')->nullable()->after('payment_info');
        });

        Schema::table('course_enrollment_requests', function (Blueprint $table) {
            $table->foreignId('payment_account_id')->nullable()->after('phone')->constrained('payment_accounts')->nullOnDelete();
            $table->unsignedInteger('amount')->nullable()->after('trx_id');
            $table->date('paid_on')->nullable()->after('amount');
            $table->unsignedInteger('course_fee')->nullable()->after('paid_on');
            $table->unsignedTinyInteger('scholarship_percent')->nullable()->after('scholarship');      // asked for
            $table->unsignedTinyInteger('scholarship_granted')->nullable()->after('scholarship_percent'); // given by the ustaz
            $table->index('trx_id');
        });

        // Renumber courses 1..N in their current order (sort_order, then id).
        $position = 1;
        foreach (DB::table('courses')->orderBy('sort_order')->orderBy('id')->pluck('id') as $id) {
            DB::table('courses')->where('id', $id)->update(['sort_order' => $position++]);
        }
    }

    public function down(): void
    {
        Schema::table('course_enrollment_requests', function (Blueprint $table) {
            $table->dropIndex(['trx_id']);
            $table->dropConstrainedForeignId('payment_account_id');
            $table->dropColumn(['amount', 'paid_on', 'course_fee', 'scholarship_percent', 'scholarship_granted']);
        });

        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn(['class_ends_on', 'audience_female', 'audience_male', 'audience_children', 'seats_female',
                'seats_male', 'payment_account_ids']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('gender');
        });

        Schema::dropIfExists('payment_accounts');
    }
};
