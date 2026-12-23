<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The 2 MB cover on the homepage stayed as it was after 2026_12_23_000100 (the live server could not convert it). The
 * same picture, made small beforehand, is in database/data/covers. It replaces ONLY that exact file (matched by its
 * fingerprint); the original stays on the disk. Anywhere else this does nothing.
 */
return new class extends Migration
{
    private const ORIGINAL = '5704df0bd24d64f7ea679ee5a49a783422c13068572bfb5cff8982dda9d8850d';

    public function up(): void
    {
        if (app()->environment('testing')) {
            return;   // tests must not touch the real uploads disk
        }

        $disk = Storage::disk(config('filesystems.uploads_disk'));
        foreach (DB::table('courses')->whereNotNull('cover_path')->get(['id', 'cover_path']) as $course) {
            try {
                if (! $disk->exists($course->cover_path) || hash('sha256', (string) $disk->get($course->cover_path)) !== self::ORIGINAL) {
                    continue;
                }
                $path = 'courses/cover-'.substr(self::ORIGINAL, 0, 16).'.webp';
                if ($disk->put($path, (string) file_get_contents(database_path('data/covers/homepage-course.webp')))) {
                    DB::table('courses')->where('id', $course->id)->where('cover_path', $course->cover_path)->update(['cover_path' => $path]);
                }
            } catch (Throwable $e) {
                report($e);   // a picture must never stop a deployment
            }
        }
    }

    public function down(): void
    {
        // Nothing to undo: it is the same picture, only smaller.
    }
};
