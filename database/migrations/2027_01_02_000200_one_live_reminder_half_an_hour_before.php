<?php

use App\Services\Settings\SettingService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Owner 2027-01-02: one reminder for a live class, 30 minutes before. Times saved earlier give way to it; staff can still change them. */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('settings')->whereIn('key', ['live_mail_before', 'live_mail_start'])->exists()) {
            app(SettingService::class)->set(['live_mail_before' => '30', 'live_mail_start' => false]);
        }
    }

    public function down(): void {}
};
