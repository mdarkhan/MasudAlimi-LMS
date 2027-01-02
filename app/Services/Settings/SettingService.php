<?php

namespace App\Services\Settings;

use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * The one coherent way to read and write settings.
 *
 * Typed access with sensible defaults, a single cached read of the whole table, and
 * cache invalidation on write. Decimals (money / rates) are returned as STRINGS so the
 * Zakat service can do BCMath arithmetic without binary-float error — never cast a rate
 * to float here.
 *
 * Secrets (SMTP password, APP_KEY, DB credentials) are NEVER stored here; those live in
 * the environment only. This service is for admin-editable, non-secret configuration.
 */
class SettingService
{
    private const CACHE_KEY = 'settings.all';

    /** @var array<string, array{value: ?string, type: string, updated_at: ?string}>|null */
    private ?array $memo = null;

    /**
     * Defaults returned when a row is absent, and the source of truth for each key's
     * type. Keeping them here means a fresh install works before the seeder runs.
     *
     * @var array<string, array{default: mixed, type: string, group: string}>
     */
    private const REGISTRY = [
        'site_title' => ['default' => 'মাসউদ আলিমী', 'type' => 'string', 'group' => 'general'],
        'site_tagline' => ['default' => 'কুরআন, তাফসির ও সীরাত শিক্ষার একটি নির্ভরযোগ্য মাধ্যম', 'type' => 'string', 'group' => 'general'],
        // Homepage hero (owner 2026-12-07): heading = pre + emphasis (the green, underlined end), and the line under it.
        // Empty = the built-in text in lang/*/public.php.
        'hero_title_pre_bn' => ['default' => '', 'type' => 'string', 'group' => 'general'],
        'hero_title_emphasis_bn' => ['default' => '', 'type' => 'string', 'group' => 'general'],
        'hero_subtitle_bn' => ['default' => '', 'type' => 'string', 'group' => 'general'],
        'hero_title_pre_en' => ['default' => '', 'type' => 'string', 'group' => 'general'],
        'hero_title_emphasis_en' => ['default' => '', 'type' => 'string', 'group' => 'general'],
        'hero_subtitle_en' => ['default' => '', 'type' => 'string', 'group' => 'general'],
        'telegram_url' => ['default' => '', 'type' => 'string', 'group' => 'general'],
        // Search engines (owner 2026-12-08): the verification codes Google Search Console / Bing Webmaster Tools give.
        'google_site_verification' => ['default' => '', 'type' => 'string', 'group' => 'general'],
        'bing_site_verification' => ['default' => '', 'type' => 'string', 'group' => 'general'],
        // Other social channels shown in the public footer — same shape as telegram_url.
        // Blank by default; a channel with no URL configured simply isn't shown.
        'whatsapp_url' => ['default' => '', 'type' => 'string', 'group' => 'general'],
        'facebook_page_url' => ['default' => '', 'type' => 'string', 'group' => 'general'],
        'facebook_group_url' => ['default' => '', 'type' => 'string', 'group' => 'general'],
        // Ask Ustaz recipient. A plain recipient address, NOT a secret — safe to store
        // here (unlike SMTP credentials). Empty falls back to config('mail.ustaz_email').
        'ustaz_email' => ['default' => '', 'type' => 'string', 'group' => 'general'],
        // General Contact form recipient. Empty falls back to ustaz_email, then
        // config('mail.ustaz_email') — so Contact works even before it is explicitly set.
        'contact_email' => ['default' => '', 'type' => 'string', 'group' => 'general'],

        // Developer credit shown in the public/login footer. Defaults are the site developer's own
        // details; clearing the name hides the whole line. Public contact links only — never a phone number.
        'dev_name_bn' => ['default' => 'মোঃ আরাফাত রহমান', 'type' => 'string', 'group' => 'general'],
        'dev_name_en' => ['default' => 'Md Arafat Rahman', 'type' => 'string', 'group' => 'general'],
        'dev_whatsapp_url' => ['default' => 'https://wa.me/8801743340737', 'type' => 'string', 'group' => 'general'],
        'dev_linkedin_url' => ['default' => 'https://www.linkedin.com/in/mdarkhan', 'type' => 'string', 'group' => 'general'],

        'gold_price_per_gram' => ['default' => null, 'type' => 'decimal', 'group' => 'zakat'],
        'silver_price_per_gram' => ['default' => null, 'type' => 'decimal', 'group' => 'zakat'],
        'nisab_basis' => ['default' => 'silver', 'type' => 'string', 'group' => 'zakat'],
        'currency_label' => ['default' => '৳', 'type' => 'string', 'group' => 'zakat'],
        // Daily gold/silver prices from BAJUS (owner 2026-12-08, MetalPriceService). When `metal_prices_auto` is on, the
        // per-gram prices above are written by the sync from the karat chosen below; the full per-karat table is kept
        // as JSON for the calculator's weight helper. `metal_prices_alerted` = a "sync is failing" bell was already sent.
        'metal_prices_auto' => ['default' => true, 'type' => 'boolean', 'group' => 'zakat'],
        'metal_prices_json' => ['default' => '', 'type' => 'string', 'group' => 'zakat'],
        'metal_prices_synced_at' => ['default' => '', 'type' => 'string', 'group' => 'zakat'],
        'metal_prices_changed_at' => ['default' => '', 'type' => 'string', 'group' => 'zakat'],
        'metal_prices_alerted' => ['default' => false, 'type' => 'boolean', 'group' => 'zakat'],
        // Last time the page was READ (good or bad) — spaces out retries after a failed read (MetalPriceService::syncIfDue).
        'metal_prices_attempted_at' => ['default' => '', 'type' => 'string', 'group' => 'zakat'],
        // Owner 2026-12-09: Zakat is valued at the SELLING price — what the owner would get for the metal today. BAJUS
        // publishes the jewellers' rate; selling old jewellery back usually loses about 17%, so the calculator values
        // gold/silver (and the Nisab, for consistency) at this % of the BAJUS rate. 100 = use the BAJUS rate as is.
        'zakat_sale_percent' => ['default' => '83', 'type' => 'decimal', 'group' => 'zakat'],
        'nisab_gold_karat' => ['default' => '22k', 'type' => 'string', 'group' => 'zakat'],
        'nisab_silver_karat' => ['default' => '22k', 'type' => 'string', 'group' => 'zakat'],
        // The printed statement (owner 2026-12-20, admin → যাকাত): the optional donor-name field, the signature box, and
        // the box's wording (empty = the default text in lang/*/zakat.php).
        'zakat_print_name' => ['default' => true, 'type' => 'boolean', 'group' => 'zakat'],
        'zakat_print_sign' => ['default' => true, 'type' => 'boolean', 'group' => 'zakat'],
        'zakat_sign_title' => ['default' => '', 'type' => 'string', 'group' => 'zakat'],
        'zakat_sign_label' => ['default' => '', 'type' => 'string', 'group' => 'zakat'],
        // The ustaz's signature image in the box (owner 2026-12-21, ZakatSignature): shown or not, and an uploaded
        // replacement (path on the uploads disk; empty = the bundled public/images/zakat/signature-default.png).
        // The date seal beside it is stamped with the day the statement is printed.
        'zakat_sign_image_on' => ['default' => true, 'type' => 'boolean', 'group' => 'zakat'],
        'zakat_sign_image' => ['default' => '', 'type' => 'string', 'group' => 'zakat'],
        'zakat_sign_seal' => ['default' => true, 'type' => 'boolean', 'group' => 'zakat'],
        // Web Push identity (PushService). The private key is a secret: encrypted, never shown.
        'push_vapid_public' => ['default' => '', 'type' => 'string', 'group' => 'push'],
        'push_vapid_private' => ['default' => '', 'type' => 'secret', 'group' => 'push'],
        // Daily database backup state (BackupService is the only writer).
        'backup_last_at' => ['default' => '', 'type' => 'string', 'group' => 'backup'],
        'backup_last_size' => ['default' => 0, 'type' => 'integer', 'group' => 'backup'],
        'backup_last_error' => ['default' => '', 'type' => 'string', 'group' => 'backup'],
        'backup_alerted' => ['default' => false, 'type' => 'boolean', 'group' => 'backup'],
        // Feature switches (owner 2026-12-08, App\Support\Features): super admin → ফিচার চালু/বন্ধ. Off = hidden everywhere.
        'feature_pwa' => ['default' => true, 'type' => 'boolean', 'group' => 'features'],
        'feature_help' => ['default' => true, 'type' => 'boolean', 'group' => 'features'],
        'feature_games' => ['default' => true, 'type' => 'boolean', 'group' => 'features'],
        'feature_live_classes' => ['default' => true, 'type' => 'boolean', 'group' => 'features'],
        'feature_live_comments' => ['default' => true, 'type' => 'boolean', 'group' => 'features'],
        'feature_push' => ['default' => true, 'type' => 'boolean', 'group' => 'features'],
        'feature_prayer_reminders' => ['default' => true, 'type' => 'boolean', 'group' => 'features'],
        'feature_email_prompt' => ['default' => true, 'type' => 'boolean', 'group' => 'features'],
        'feature_lesson_progress' => ['default' => true, 'type' => 'boolean', 'group' => 'features'],
        'feature_certificates' => ['default' => true, 'type' => 'boolean', 'group' => 'features'],
        'feature_presence' => ['default' => true, 'type' => 'boolean', 'group' => 'features'],
        'feature_review' => ['default' => true, 'type' => 'boolean', 'group' => 'features'],
        'feature_quran_bookmarks' => ['default' => true, 'type' => 'boolean', 'group' => 'features'],
        'feature_quran_words' => ['default' => true, 'type' => 'boolean', 'group' => 'features'],
        'feature_hadith' => ['default' => true, 'type' => 'boolean', 'group' => 'features'],
        'feature_zakat_reminders' => ['default' => true, 'type' => 'boolean', 'group' => 'features'],
        'feature_announcements' => ['default' => true, 'type' => 'boolean', 'group' => 'features'],
        'feature_student_view' => ['default' => true, 'type' => 'boolean', 'group' => 'features'],
        'feature_paper_admission' => ['default' => true, 'type' => 'boolean', 'group' => 'features'],
        'feature_monthly_report' => ['default' => true, 'type' => 'boolean', 'group' => 'features'],
        'feature_two_factor' => ['default' => true, 'type' => 'boolean', 'group' => 'features'],
        'feature_backups' => ['default' => true, 'type' => 'boolean', 'group' => 'features'],

        // Homepage "About the Ustaz" section. about_photo is a path on the public disk
        // (same pattern as Book covers), not a secret.
        'about_bio' => ['default' => '', 'type' => 'string', 'group' => 'about'],
        'about_photo' => ['default' => '', 'type' => 'string', 'group' => 'about'],

        'hijri_offset_days' => ['default' => 0, 'type' => 'integer', 'group' => 'calendar'],
        'calendar_latitude' => ['default' => '23.8103', 'type' => 'decimal', 'group' => 'calendar'],
        'calendar_longitude' => ['default' => '90.4125', 'type' => 'decimal', 'group' => 'calendar'],
        'calendar_timezone' => ['default' => 'Asia/Dhaka', 'type' => 'string', 'group' => 'calendar'],
        // Place name shown on the homepage date card. Blank: see CalendarService::locationLabel().
        'calendar_location_label' => ['default' => '', 'type' => 'string', 'group' => 'calendar'],
        // Prayer-time method (PrayerTimeService): Karachi 18°/18° and Hanafi Asr by default.
        'prayer_fajr_angle' => ['default' => '18', 'type' => 'decimal', 'group' => 'calendar'],
        'prayer_isha_angle' => ['default' => '18', 'type' => 'decimal', 'group' => 'calendar'],
        'prayer_asr_factor' => ['default' => 2, 'type' => 'integer', 'group' => 'calendar'],

        // Site look (super admin → Appearance, App\Services\Settings\Appearance). ui_design picks the
        // markup/material set (glass | manuscript); ui_palette the brand colours INSIDE the logged-in
        // panels (admin + student), ui_palette_public those of the pages anyone can browse without logging
        // in (home, articles, login …). Presentation only — every feature works identically under every combination.
        'ui_design' => ['default' => 'glass', 'type' => 'string', 'group' => 'appearance'],
        'ui_palette' => ['default' => 'malachite', 'type' => 'string', 'group' => 'appearance'],
        'ui_palette_public' => ['default' => 'malachite', 'type' => 'string', 'group' => 'appearance'],
        // Al-Quran pages: colour of the big Arabic headings (gold_dark = gold in dark mode, palette green in light).
        'quran_accent' => ['default' => 'gold_dark', 'type' => 'string', 'group' => 'appearance'],
        // Al-Quran pages: the verse-end marker design (Appearance::AYAH_MARKS).
        'quran_ayah_mark' => ['default' => 'classic', 'type' => 'string', 'group' => 'appearance'],
        // Hadith pages: the Green Dome number badge (Appearance::HADITH_DOMES).
        'hadith_dome' => ['default' => 'classic', 'type' => 'string', 'group' => 'appearance'],
        // The scrolling notice line under the public menu: 1 (slow) – 10 (fast), Notice::TICKER_SPEEDS.
        'notice_ticker_speed' => ['default' => 4, 'type' => 'integer', 'group' => 'notices'],
        'ui_logo' => ['default' => 'emblem', 'type' => 'string', 'group' => 'appearance'],

        // Outgoing mail (super admin → "Email setup"). Defaults = the cPanel mailbox hello@masudalimi.com on its
        // server (use the server's own name: its TLS certificate does not cover mail.masudalimi.com), so the
        // owner only has to type the mailbox password. When mail_host is filled these override the
        // MAIL_* environment values at boot (MailSettings::apply) — except where the environment
        // chose the log/array mailer (local copies, tests), which never send real mail.
        // mail_password is the ONE secret kept here, by owner decision (2026-12-04): stored
        // encrypted with APP_KEY ('secret' type), write-only in the UI, never logged or shown.
        'mail_host' => ['default' => 'turbo.secureservercompany.com', 'type' => 'string', 'group' => 'mail'],
        'mail_port' => ['default' => 465, 'type' => 'integer', 'group' => 'mail'],
        'mail_encryption' => ['default' => 'ssl', 'type' => 'string', 'group' => 'mail'],
        'mail_username' => ['default' => 'hello@masudalimi.com', 'type' => 'string', 'group' => 'mail'],
        'mail_password' => ['default' => '', 'type' => 'secret', 'group' => 'mail'],
        'mail_from_address' => ['default' => 'hello@masudalimi.com', 'type' => 'string', 'group' => 'mail'],
        'mail_from_name' => ['default' => 'মাসউদ আলিমী', 'type' => 'string', 'group' => 'mail'],
        // Where staff notices go (new sign-up, course enrolment request). Comma separated.
        'admin_notify_emails' => ['default' => 'hello@masudalimi.com', 'type' => 'string', 'group' => 'mail'],

        // Lesson audio storage (super admin → "অডিও স্টোরেজ", owner decision 2026-12-07): the Cloudflare R2
        // bucket lesson audio is uploaded to. Like mail_password, the secret key is entered in the admin panel
        // by owner request — encrypted with APP_KEY ('secret'), write-only in the UI, never logged or shown.
        'r2_account_id' => ['default' => '', 'type' => 'string', 'group' => 'r2'],
        'r2_access_key_id' => ['default' => '', 'type' => 'string', 'group' => 'r2'],
        'r2_secret_access_key' => ['default' => '', 'type' => 'secret', 'group' => 'r2'],
        'r2_bucket' => ['default' => '', 'type' => 'string', 'group' => 'r2'],
        // Optional public address (custom domain such as https://audio.masudalimi.com). Empty = the bucket stays
        // private and every play gets a short-lived signed link instead.
        'r2_public_url' => ['default' => '', 'type' => 'string', 'group' => 'r2'],
        // The free allowance the meter measures against, and the largest single upload.
        'r2_quota_gb' => ['default' => 10, 'type' => 'integer', 'group' => 'r2'],
        'r2_max_file_mb' => ['default' => 500, 'type' => 'integer', 'group' => 'r2'],
        // Highest usage alert already sent (0, 80, 95, 100) — so each level pings staff once.
        'r2_alert_level' => ['default' => 0, 'type' => 'integer', 'group' => 'r2'],
        // Last full count of the bucket ("check the bucket" button): bytes, objects, when.
        'r2_bucket_bytes' => ['default' => null, 'type' => 'integer', 'group' => 'r2'],
        'r2_bucket_objects' => ['default' => null, 'type' => 'integer', 'group' => 'r2'],
        'r2_cors_ok' => ['default' => false, 'type' => 'boolean', 'group' => 'r2'],

        // The site's own live audio (Cloudflare Realtime, owner 2026-12-24). The app secret is encrypted and write-only.
        'rtc_app_id' => ['default' => '', 'type' => 'string', 'group' => 'rtc'],
        'rtc_app_secret' => ['default' => '', 'type' => 'secret', 'group' => 'rtc'],
        // Recording a live audio class: ticked on a new class or not, and the quality (LiveRecordingService::KBPS).
        'rtc_record_default' => ['default' => true, 'type' => 'boolean', 'group' => 'rtc'],
        'rtc_record_kbps' => ['default' => 48, 'type' => 'integer', 'group' => 'rtc'],
        // Reminder emails of live classes (LiveReminderSchedule): minutes before, separated by commas, and one as it begins.
        'live_mail_before' => ['default' => '60', 'type' => 'string', 'group' => 'live'],
        'live_comments_days' => ['default' => 30, 'type' => 'integer', 'group' => 'live'],   // kept this long after the class; 0 = for good
        'live_comments_anonymous' => ['default' => true, 'type' => 'boolean', 'group' => 'live'],
        'live_mail_start' => ['default' => false, 'type' => 'boolean', 'group' => 'live'],

        // Quran.com word by word (owner 2026-12-25, QuranWordsService): the Quran Foundation Content API keys. The secret is
        // encrypted and write-only; only the server uses it, never the browser. Empty = the reader uses the old open api.quran.com.
        'quran_api_client_id' => ['default' => '', 'type' => 'string', 'group' => 'quran_api'],
        'quran_api_client_secret' => ['default' => '', 'type' => 'secret', 'group' => 'quran_api'],

        // Super admin → ডেভেলপার সেটিংস (App\Services\Tracking\Tracking): code for the header, after <body> and the footer
        // (GTM, GA4, Meta Pixel …), and extra hosts the Content-Security-Policy must let it load from.
        'tracking_enabled' => ['default' => false, 'type' => 'boolean', 'group' => 'tracking'],
        'tracking_code_head' => ['default' => '', 'type' => 'string', 'group' => 'tracking'],
        'tracking_code_body' => ['default' => '', 'type' => 'string', 'group' => 'tracking'],
        'tracking_code_footer' => ['default' => '', 'type' => 'string', 'group' => 'tracking'],
        'tracking_domains' => ['default' => '', 'type' => 'string', 'group' => 'tracking'],
    ];

    /** Typed value for a key, falling back to the registered default. */
    public function get(string $key, mixed $default = null): mixed
    {
        $rows = $this->rows();

        if (! array_key_exists($key, $rows)) {
            return $default ?? (self::REGISTRY[$key]['default'] ?? null);
        }

        $type = $rows[$key]['type'] ?? (self::REGISTRY[$key]['type'] ?? 'string');
        $value = $rows[$key]['value'];

        if ($value === null) {
            return $default ?? (self::REGISTRY[$key]['default'] ?? null);
        }

        return $this->cast($value, $type);
    }

    /** When a key was last updated — used for the reference-rate "last updated" stamp. */
    public function updatedAt(string $key): ?CarbonImmutable
    {
        $at = $this->rows()[$key]['updated_at'] ?? null;

        return $at ? CarbonImmutable::parse($at) : null;
    }

    /**
     * All settings in a group as key => typed value (missing keys fall back to default).
     *
     * @return array<string, mixed>
     */
    public function group(string $group): array
    {
        $keys = array_keys(array_filter(self::REGISTRY, fn ($m) => $m['group'] === $group));

        return collect($keys)->mapWithKeys(fn ($k) => [$k => $this->get($k)])->all();
    }

    /**
     * Persist a batch of key => value updates in one transaction, then invalidate the
     * cache. Unknown keys are ignored, so a crafted form field cannot create arbitrary
     * settings. updated_at is set per row so each rate carries its own stamp.
     *
     * @param  array<string, mixed>  $values
     */
    public function set(array $values, ?User $by = null): void
    {
        DB::transaction(function () use ($values, $by) {
            foreach ($values as $key => $value) {
                if (! array_key_exists($key, self::REGISTRY)) {
                    continue;
                }

                $stored = $value === null ? null : (string) $value;
                if ($stored !== null && $stored !== '' && self::REGISTRY[$key]['type'] === 'secret') {
                    $stored = Crypt::encryptString($stored);
                }

                Setting::query()->updateOrCreate(
                    ['key' => $key],
                    [
                        'value' => $stored,
                        'type' => self::REGISTRY[$key]['type'],
                        'group' => self::REGISTRY[$key]['group'],
                        'updated_by' => $by?->getKey(),
                        'updated_at' => now(),
                    ],
                );
            }
        });

        $this->flush();
    }

    public function flush(): void
    {
        $this->memo = null;
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * The whole settings table, cached. cPanel-friendly: uses the configured cache
     * driver (file/database), never requires Redis.
     *
     * @return array<string, array{value: ?string, type: string, updated_at: ?string}>
     */
    private function rows(): array
    {
        return $this->memo ??= Cache::rememberForever(self::CACHE_KEY, function (): array {
            return Setting::query()->get()->mapWithKeys(fn (Setting $s) => [
                $s->key => [
                    'value' => $s->value,
                    'type' => $s->type,
                    'updated_at' => $s->updated_at?->toIso8601String(),
                ],
            ])->all();
        });
    }

    private function cast(string $value, string $type): mixed
    {
        return match ($type) {
            'integer' => (int) $value,
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            // Encrypted with APP_KEY. A copy of the database under another key (e.g. live imported
            // to a laptop) simply reads as "not set" instead of failing.
            'secret' => $this->decrypt($value),
            // decimals stay STRING for BCMath money-safety; callers decide precision.
            default => $value,
        };
    }

    private function decrypt(string $value): string
    {
        if ($value === '') {
            return '';
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return '';
        }
    }
}
