<?php

namespace App\Providers;

use App\Services\Media\AudioBucket;
use App\Services\Media\R2Bucket;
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

        // Lesson audio bucket, rebuilt from the stored settings on every resolve so a credentials
        // change in the admin panel applies at once. Tests bind a fake instance instead.
        $this->app->bind(AudioBucket::class, function ($app) {
            $s = $app->make(SettingService::class);

            return new R2Bucket(
                (string) $s->get('r2_account_id'),
                (string) $s->get('r2_access_key_id'),
                (string) $s->get('r2_secret_access_key'),
                (string) $s->get('r2_bucket'),
            );
        });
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
