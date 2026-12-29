<?php

namespace App\Support;

/**
 * The colour and sign of each kind of mail (owner 2026-12-29: colourful, and a different look per kind).
 * TONES feed the mail theme (vendor/mail/html/themes/default.blade.php); LOOKS name one by mail key. White text on
 * every `main` / `deep` pair measures at least 5:1. Presentation only.
 */
final class MailLook
{
    /** main + deep = the header's gradient and the button; soft = pale fills; edge = their borders. */
    public const TONES = [
        'green' => ['main' => '#0F6B4F', 'deep' => '#0B5640', 'soft' => '#EEF6F2', 'edge' => '#CFE3DA'],
        'gold' => ['main' => '#8F5A0A', 'deep' => '#6F4408', 'soft' => '#FDF6E6', 'edge' => '#F0DDB3'],
        'blue' => ['main' => '#1F57A6', 'deep' => '#17437F', 'soft' => '#EDF3FB', 'edge' => '#CBDCF2'],
        'purple' => ['main' => '#6D3FA3', 'deep' => '#56318A', 'soft' => '#F5F0FB', 'edge' => '#DDCDF0'],
        'teal' => ['main' => '#0B6E75', 'deep' => '#08565C', 'soft' => '#EAF6F7', 'edge' => '#C3E2E4'],
        'red' => ['main' => '#B4232C', 'deep' => '#8F1A22', 'soft' => '#FDF0F0', 'edge' => '#F3CDCF'],
        'slate' => ['main' => '#3E5368', 'deep' => '#2F4153', 'soft' => '#EFF3F6', 'edge' => '#D3DCE4'],
    ];

    /** The colours staff may pick for an announcement. */
    public const ANNOUNCEMENT_TONES = ['green', 'blue', 'purple', 'gold', 'teal', 'red'];

    /** Mail key (or its first part) => [tone, sign]. */
    private const LOOKS = [
        'registration.received' => ['blue', '📝'],
        'registration.scholarship' => ['gold', '🎓'],
        'registration.approved' => ['gold', '🎉'],
        'registration' => ['slate', '📄'],
        'enrollment.approved' => ['gold', '🎉'],
        'enrollment' => ['slate', '📄'],
        'certificate' => ['gold', '🏆'],
        'account.welcome' => ['green', '🌿'],
        'account.exists' => ['slate', '👤'],
        'account.temp_password' => ['blue', '🔑'],
        'account' => ['blue', '🔐'],
        'live' => ['teal', '🎥'],
        'exam.closing' => ['purple', '⏳'],
        'exam.results' => ['purple', '📊'],
        'exam' => ['purple', '📝'],
        'zakat' => ['green', '🌙'],
        'staff.new_device' => ['red', '🔔'],
        'staff' => ['green', '👤'],
        'announcement' => ['green', '📢'],
        'question' => ['green', '❓'],
        'contact' => ['blue', '📨'],
        'alert' => ['red', '⚠️'],
        'report' => ['blue', '📊'],
    ];

    /** @return array{tone: string, icon: string} */
    public static function for(string $key, ?string $tone = null): array
    {
        [$own, $icon] = self::LOOKS[$key] ?? self::LOOKS[strtok($key, '.')] ?? ['green', '📬'];

        return ['tone' => isset(self::TONES[$tone]) ? $tone : $own, 'icon' => $icon];
    }
}
