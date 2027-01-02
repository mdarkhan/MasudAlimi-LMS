<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2027-01-02:
 *  - হাজিরা is on for every course and class unless staff switch it off. A course that never had it starts counting today,
 *    so no older class turns into an absence.
 *  - lessons.published_at: a class published late gives its full window from then. announced_at: students were told of it.
 *  - lesson_presences.ticked: this mark ticked the class done (so a correction can take the tick back); firm: staff said
 *    absent although the student had been counted present by listening.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->boolean('presence_on')->default(true)->after('is_published');
            $table->timestamp('published_at')->nullable()->after('presence_on');
            $table->timestamp('announced_at')->nullable()->after('published_at');
            $table->timestamp('presence_reminded_at')->nullable()->after('announced_at');
        });
        Schema::table('lesson_presences', function (Blueprint $table) {
            $table->boolean('ticked')->default(false)->after('note');
            $table->boolean('firm')->default(false)->after('ticked');
        });
        // Nobody is told about the classes that are already there.
        DB::table('lessons')->where('is_published', true)->update(['announced_at' => now()]);

        Schema::table('courses', fn (Blueprint $table) => $table->boolean('presence_on')->default(true)->change());
        DB::table('courses')->whereNull('presence_from')->update(['presence_on' => true, 'presence_from' => today()->toDateString()]);
    }

    public function down(): void
    {
        Schema::table('courses', fn (Blueprint $table) => $table->boolean('presence_on')->default(false)->change());
        Schema::table('lesson_presences', fn (Blueprint $table) => $table->dropColumn(['ticked', 'firm']));
        Schema::table('lessons', fn (Blueprint $table) => $table->dropColumn(['presence_on', 'published_at', 'announced_at', 'presence_reminded_at']));
    }
};
