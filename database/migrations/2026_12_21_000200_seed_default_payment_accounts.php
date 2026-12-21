<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The owner's two payment accounts (owner 2026-12-21: "upload them yourself"): the ustaz's Bangla QR merchant and his
 * bKash Bangla QR. The QR images live in database/data/payments/ and are copied to the uploads disk (payments/).
 * Runs only while no payment account exists, so anything the super admin already set up is never touched; after
 * this they are edited only in admin → পেমেন্ট সেটআপ.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Tests start from an empty table (and must not write files to the real uploads disk).
        if (app()->environment('testing') || DB::table('payment_accounts')->exists()) {
            return;
        }

        $disk = Storage::disk(config('filesystems.uploads_disk'));
        $copy = function (string $file) use ($disk): ?string {
            $source = database_path('data/payments/'.$file);
            if (! is_file($source)) {
                return null;
            }
            $path = 'payments/'.$file;
            $disk->put($path, file_get_contents($source));

            return $path;
        };

        $now = now();
        DB::table('payment_accounts')->insert([
            [
                'kind' => 'bangla_qr', 'label' => 'বাংলা কিউআর', 'account_name' => 'AJKA SHOP', 'number' => null,
                'merchant_id' => '460000000008249', 'terminal_id' => '86008249', 'qr_path' => $copy('bangla-qr-ajka-shop.webp'),
                'instructions' => null, 'is_active' => true, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now,
            ],
            [
                'kind' => 'bkash', 'label' => 'বিকাশ (সেন্ড মানি)', 'account_name' => null, 'number' => '01828083399',
                'merchant_id' => null, 'terminal_id' => null, 'qr_path' => $copy('bkash-bangla-qr-3399.webp'),
                'instructions' => 'বিকাশ অ্যাপ থেকে “সেন্ড মানি” করুন, অথবা যেকোনো ব্যাংক অ্যাপের “Scan QR” দিয়ে কোডটি স্ক্যান করুন।',
                'is_active' => true, 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        // Left in place: by then they may be in use by registrations (the ledger points at them).
    }
};
