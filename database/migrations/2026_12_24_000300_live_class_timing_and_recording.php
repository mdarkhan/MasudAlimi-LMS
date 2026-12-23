<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Live classes, third part (owner 2026-12-24): a class may have no fixed length (ends_at null) or run over its time, and
 * an audio class of a course can be recorded in the ustaz's browser and kept in the lesson-audio storage.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('live_classes', function (Blueprint $table) {
            $table->dateTime('ends_at')->nullable()->change();
            $table->boolean('may_run_over')->default(true)->after('ends_at');   // false = over at ends_at sharp
            $table->dateTime('closes_at')->nullable()->index()->after('may_run_over');   // derived; see LiveClass::plannedClose()
            $table->boolean('record')->default(false)->after('send_email');
        });
        DB::table('live_classes')->update(['closes_at' => DB::raw('DATE_ADD(ends_at, INTERVAL 30 MINUTE)')]);

        Schema::table('media_files', function (Blueprint $table) {
            $table->foreignId('live_class_id')->nullable()->constrained()->nullOnDelete();   // a recording of this live class
            $table->dateTime('recorded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('media_files', function (Blueprint $table) {
            $table->dropConstrainedForeignId('live_class_id');
            $table->dropColumn('recorded_at');
        });
        Schema::table('live_classes', fn (Blueprint $table) => $table->dropColumn(['may_run_over', 'closes_at', 'record']));
    }
};
