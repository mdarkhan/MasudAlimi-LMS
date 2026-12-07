<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner request (2026-12-07): lesson audio is uploaded straight from the lesson form into Cloudflare R2
 * (the browser PUTs to a short-lived signed URL; the file never passes through this server). A row is
 * written BEFORE the upload as `pending` and becomes `ready` once the object is confirmed in the bucket,
 * so the storage meter can count what is in flight and abandoned uploads can be swept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_files', function (Blueprint $table) {
            $table->id();
            $table->string('object_key', 255)->unique();
            $table->string('original_name', 255);
            $table->string('mime', 100);
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->enum('status', ['pending', 'ready'])->default('pending');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        Schema::table('lessons', function (Blueprint $table) {
            // 'r2' = audio uploaded from the lesson form (audio_file_id); the others are unchanged.
            $table->enum('media_provider', ['google_drive', 'external', 'r2', 'none'])->default('google_drive')->change();
            $table->foreignId('audio_file_id')->nullable()->after('media_file_id')
                ->constrained('media_files')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->dropConstrainedForeignId('audio_file_id');
        });
        DB::table('lessons')->where('media_provider', 'r2')->update(['media_provider' => 'none']);
        Schema::table('lessons', function (Blueprint $table) {
            $table->enum('media_provider', ['google_drive', 'external', 'none'])->default('google_drive')->change();
        });
        Schema::dropIfExists('media_files');
    }
};
