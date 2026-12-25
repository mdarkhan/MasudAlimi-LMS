<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Pictures that deploys had wiped from the live disk (2026-12-25): the two payment QR images and the Surah An-Nur
 * cover. Each is put back only where the database still points at that exact file and the file is missing.
 */
return new class extends Migration
{
    private const FILES = [
        ['payment_accounts', 'qr_path', 'payments/bangla-qr-ajka-shop.webp', 'payments/bangla-qr-ajka-shop.webp'],
        ['payment_accounts', 'qr_path', 'payments/bkash-bangla-qr-3399.webp', 'payments/bkash-bangla-qr-3399.webp'],
        ['courses', 'cover_path', 'courses/xktdTkfBieNZ5wvxA0IKfiMwHZSkMMB5L1vTmPQb.webp', 'covers/surah-nur.webp'],
    ];

    public function up(): void
    {
        if (app()->environment('testing')) {
            return;   // tests must not touch the real uploads disk
        }
        $this->restore();
    }

    public function restore(): void
    {
        $disk = Storage::disk(config('filesystems.uploads_disk'));
        foreach (self::FILES as [$table, $column, $path, $source]) {
            try {
                if (DB::table($table)->where($column, $path)->exists() && ! $disk->exists($path)) {
                    $disk->put($path, (string) file_get_contents(database_path('data/'.$source)));
                }
            } catch (Throwable $e) {
                report($e);   // a picture must never stop a deployment
            }
        }
    }

    public function down(): void
    {
        // Nothing to undo: the files belong where the database points.
    }
};
