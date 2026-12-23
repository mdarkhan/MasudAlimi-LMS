<?php

use App\Services\Media\CoverImage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Course covers uploaded before 2026-12-23 were stored as they came (one is a 2 MB PNG shown on the homepage). Point
 * each large one at a small WebP copy. The original file stays on the disk; a cover that cannot be converted is left
 * alone. New uploads are converted when they arrive (CoverImage).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;   // tests must not touch the real uploads disk
        }

        $disk = Storage::disk(config('filesystems.uploads_disk'));
        foreach (DB::table('courses')->whereNotNull('cover_path')->get(['id', 'cover_path']) as $course) {
            try {
                if (! $disk->exists($course->cover_path) || $disk->size($course->cover_path) < 300 * 1024) {
                    continue;
                }
                $webp = app(CoverImage::class)->toWebp((string) $disk->get($course->cover_path));
                $path = 'courses/'.Str::random(40).'.webp';
                if ($webp !== null && $disk->put($path, $webp)) {
                    DB::table('courses')->where('id', $course->id)->where('cover_path', $course->cover_path)->update(['cover_path' => $path]);
                }
            } catch (Throwable $e) {
                report($e);   // a picture must never stop a deployment
            }
        }
    }

    public function down(): void
    {
        // Nothing to undo: the covers are the same pictures, only smaller.
    }
};
