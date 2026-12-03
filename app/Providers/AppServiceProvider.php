<?php

namespace App\Providers;

use App\Services\Settings\MailSettings;
use App\Services\Settings\SettingService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One instance per request so the cached settings map is read once.
        $this->app->singleton(SettingService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Super admin → Email setup. A fresh install (no settings table yet) or a broken
        // database must not stop the app from booting, so any failure leaves the env values.
        try {
            $this->app->make(MailSettings::class)->apply();
        } catch (\Throwable) {
            // keep the MAIL_* environment configuration
        }
    }
}
