<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * হাজিরা — class attendance per course (owner 2027-01-01).
 *
 *  - courses.presence_*: the course's own switch and rules. Off by default; turning it on first sets presence_from to that
 *    day, so classes held before it never count as absent.
 *  - lesson_presences: a staff member's roll call (present / absent / excused, offline or online), or a student's own
 *    "হাজিরা দিন" for a class that has nothing to measure (Drive, Meet, a link). Only PresenceService writes it.
 *  - media_progress: how much of a class a student actually played. segments holds the merged [start, end] seconds that
 *    were played, so a seek to the end or a second listen never counts twice. Only MediaProgressService writes it.
 *  - live_classes.aired_seconds: how long the ustaz was on air, the measure for a live listener's share.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->boolean('presence_on')->default(false)->after('group_link');
            $table->boolean('presence_public')->default(false)->after('presence_on');
            $table->unsignedTinyInteger('presence_percent')->default(80)->after('presence_public');
            $table->unsignedTinyInteger('presence_days')->default(7)->after('presence_percent');
            $table->date('presence_from')->nullable()->after('presence_days');
        });

        Schema::table('live_classes', function (Blueprint $table) {
            $table->unsignedInteger('aired_seconds')->default(0)->after('broadcast_seen_at');
        });

        Schema::create('lesson_presences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lesson_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 10);                    // present | absent | excused
            $table->string('mode', 10)->nullable();          // offline | online
            $table->string('source', 10)->default('staff');  // staff | self
            $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['lesson_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('media_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lesson_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);                              // audio | video | live
            $table->unsignedInteger('duration_seconds')->default(0); // the class's length (live: seconds on air)
            $table->unsignedInteger('heard_seconds')->default(0);    // distinct seconds played
            $table->unsignedInteger('in_time_seconds')->default(0);  // heard_seconds as it stood at the deadline
            $table->unsignedInteger('played_seconds')->default(0);   // all playing, repeats included
            $table->json('segments')->nullable();
            $table->unsignedInteger('sessions')->default(0);
            $table->timestamp('first_at')->nullable();
            $table->timestamp('last_at')->nullable();
            $table->timestamp('beat_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'lesson_id', 'kind']);
            $table->index('lesson_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_progress');
        Schema::dropIfExists('lesson_presences');
        Schema::table('live_classes', fn (Blueprint $t) => $t->dropColumn('aired_seconds'));
        Schema::table('courses', fn (Blueprint $t) => $t->dropColumn(['presence_on', 'presence_public', 'presence_percent', 'presence_days', 'presence_from']));
    }
};
