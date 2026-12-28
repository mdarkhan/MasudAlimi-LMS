<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Comments beside a live class (owner 2026-12-27), with one level of replies and likes. `rev` is the class's counter at the
 * comment's last change, so an open page only fetches what changed since it last asked (LiveCommentService).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('live_classes', function (Blueprint $table) {
            $table->boolean('comments_on')->default(true);
            $table->unsignedInteger('comments_rev')->default(0);
        });

        Schema::create('live_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('live_comments')->cascadeOnDelete();
            $table->string('body', 1000);                    // plain text, always shown escaped; emptied on removal
            $table->boolean('by_staff')->default(false);
            $table->boolean('anonymous')->default(false);    // user_id is then only for the writer's own page, never shown to anyone
            $table->unsignedInteger('rev');
            $table->timestamp('answered_at')->nullable();    // the ustaz has dealt with it (often by speaking)
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
            $table->index(['live_class_id', 'rev']);
        });

        Schema::create('live_comment_likes', function (Blueprint $table) {
            $table->foreignId('live_comment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['live_comment_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('live_comment_likes');
        Schema::dropIfExists('live_comments');
        Schema::table('live_classes', fn (Blueprint $table) => $table->dropColumn(['comments_on', 'comments_rev']));
    }
};
