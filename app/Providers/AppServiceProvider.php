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
        $this->app->scoped(\App\Services\Tracking\Tracking::class);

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
        // Text a visitor typed (Ask Ustaz, contact, a sign-up name) must stay text in our mails: Blade escapes HTML
        // but not Markdown, so "[label](url)" / "![](url)" would become a disguised link or a tracking image.
        \Illuminate\Mail\Markdown::withSecuredEncoding();

        // The `public` disk with a lasting copy of every upload (MirroredDisk).
        \Illuminate\Support\Facades\Storage::extend('mirrored', function ($app, array $config) {
            $local = $app['filesystem']->createLocalDriver($config, 'public');

            return new \App\Services\Media\MirroredDisk($local->getDriver(), $local->getAdapter(), $config);
        });

        // Staff sign-in from a browser never seen before → "was this you?" email + bell (NewDeviceAlertService).
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, function (\Illuminate\Auth\Events\Login $event): void {
            if ($event->user instanceof \App\Models\User && (! app()->runningInConsole() || app()->runningUnitTests())) {
                app(\App\Services\Auth\NewDeviceAlertService::class)->check($event->user, request());
            }
        });

        // `/up` (the uptime monitor's check) must also fail when the database is down, not only when PHP is:
        // a site that serves pages but cannot read results is down for students.
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Foundation\Events\DiagnosingHealth::class, function (): void {
            \Illuminate\Support\Facades\DB::select('select 1');
        });

        // Super admin → Email setup. A fresh install (no settings table yet) or a broken
        // database must not stop the app from booting, so any failure leaves the env values.
        try {
            $this->app->make(MailSettings::class)->apply();
        } catch (\Throwable) {
            // keep the MAIL_* environment configuration
        }
    }
}
