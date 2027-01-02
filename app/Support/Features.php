<?php

namespace App\Support;

use App\Services\Settings\SettingService;

/**
 * Feature switches (owner 2026-12-08): every optional student/public feature can be turned off by the super admin
 * (Admin → ফিচার চালু/বন্ধ). Off = its menu item, card, prompt and routes disappear; its stored data is kept, so
 * turning it back on restores everything. Read with Features::on('certificates'); routes use `feature:name`.
 */
final class Features
{
    /** key => icon, in the order the settings page lists them. */
    public const ALL = [
        'pwa' => 'download',
        'push' => 'bell',
        'prayer_reminders' => 'clock',
        'email_prompt' => 'mail',
        'lesson_progress' => 'check',
        'presence' => 'checklist',
        'lesson_notices' => 'bell',
        'certificates' => 'results',
        'review' => 'practice',
        'quran_bookmarks' => 'quran',
        'quran_words' => 'quran',
        'hadith' => 'book',
        'zakat_reminders' => 'calendar',
        'announcements' => 'megaphone',
        'help' => 'sparkles',
        'games' => 'game',
        'live_classes' => 'video',
        'live_comments' => 'message',
        'paper_admission' => 'document',
        'student_view' => 'eye',
        'monthly_report' => 'document',
        'two_factor' => 'shield',
        'backups' => 'archive',
    ];

    public static function on(string $feature): bool
    {
        if (! array_key_exists($feature, self::ALL)) {
            return false;
        }
        try {
            return (bool) app(SettingService::class)->get('feature_'.$feature, true);
        } catch (\Throwable) {
            return true;   // settings table unavailable (fresh install): default on
        }
    }
}
