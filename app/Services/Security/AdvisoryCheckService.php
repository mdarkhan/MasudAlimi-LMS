<?php

namespace App\Services\Security;

use App\Mail\AccountMail;
use App\Models\Role;
use App\Models\User;
use App\Services\Notifications\NotificationService;
use App\Services\Settings\MailSettings;
use Composer\Semver\Constraint\Constraint;
use Composer\Semver\VersionParser;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Daily security check (owner decision 2026-12-08): compares the PHP packages this site runs
 * (composer.lock, production packages only) with Packagist's public security-advisory list and tells
 * the super admins about any NEW advisory that affects an installed version — bell + one email to the
 * staff notice list. It never updates or deploys anything itself; it only reports.
 *
 * One small HTTP request per run; a Packagist outage is logged and simply retried the next day.
 * Already-reported advisories are remembered in `security_advisory_alerts`, so nothing is sent twice.
 */
class AdvisoryCheckService
{
    public const ENDPOINT = 'https://packagist.org/api/security-advisories/';

    public function __construct(
        private readonly NotificationService $notifications,
        private readonly MailSettings $mail,
    ) {}

    /**
     * @return array{checked: int, affecting: int, new: int}|null  null when the list could not be fetched
     */
    public function run(): ?array
    {
        $installed = $this->installedPackages();
        if ($installed === []) {
            Log::warning('Security check: no installed packages found (composer.lock missing?)');

            return null;
        }

        try {
            $response = Http::asForm()->timeout(15)->acceptJson()
                ->post(self::ENDPOINT, ['packages' => array_keys($installed)]);
        } catch (\Throwable $e) {
            Log::warning('Security check: advisory list unreachable', ['error' => $e::class]);

            return null;
        }
        if (! $response->successful() || ! is_array($response->json('advisories'))) {
            Log::warning('Security check: unexpected advisory response', ['status' => $response->status()]);

            return null;
        }

        $affecting = $this->affecting($installed, $response->json('advisories'));
        $known = DB::table('security_advisory_alerts')->whereIn('advisory_id', array_column($affecting, 'advisory_id'))->pluck('advisory_id')->all();
        $new = array_values(array_filter($affecting, fn ($a) => ! in_array($a['advisory_id'], $known, true)));

        if ($new !== []) {
            $now = Carbon::now();
            DB::table('security_advisory_alerts')->insertOrIgnore(array_map(fn ($a) => $a + ['notified_at' => $now, 'created_at' => $now, 'updated_at' => $now], $new));
            $this->announce($new);
        }

        return ['checked' => count($installed), 'affecting' => count($affecting), 'new' => count($new)];
    }

    /** @return array<string, string> package name => installed version (production packages only) */
    public function installedPackages(): array
    {
        $lock = base_path('composer.lock');
        $data = is_file($lock) ? json_decode((string) file_get_contents($lock), true) : null;

        return collect($data['packages'] ?? [])
            ->filter(fn ($p) => isset($p['name'], $p['version']))
            ->mapWithKeys(fn ($p) => [$p['name'] => (string) $p['version']])
            ->all();
    }

    /**
     * Advisories whose affected-version range includes the version we run.
     *
     * @param  array<string, string>  $installed
     * @param  array<string, list<array<string, mixed>>>  $advisories
     * @return list<array<string, string|null>>
     */
    public function affecting(array $installed, array $advisories): array
    {
        $parser = new VersionParser;
        $out = [];

        foreach ($advisories as $package => $list) {
            $version = $installed[$package] ?? null;
            if ($version === null || ! is_array($list)) {
                continue;
            }
            try {
                $current = new Constraint('==', $parser->normalize($version));
            } catch (\Throwable) {
                continue;   // dev branch or unusual version string — cannot be compared
            }

            foreach ($list as $a) {
                $range = (string) ($a['affectedVersions'] ?? '');
                $id = (string) ($a['advisoryId'] ?? '');
                if ($range === '' || $id === '') {
                    continue;
                }
                try {
                    if (! $parser->parseConstraints($range)->matches($current)) {
                        continue;
                    }
                } catch (\Throwable) {
                    continue;
                }

                $out[] = [
                    'advisory_id' => mb_substr($id, 0, 64),
                    'package' => mb_substr((string) $package, 0, 191),
                    'installed_version' => mb_substr($version, 0, 64),
                    'affected_versions' => mb_substr($range, 0, 500),
                    'severity' => isset($a['severity']) ? mb_substr((string) $a['severity'], 0, 16) : null,
                    'title' => mb_substr((string) ($a['title'] ?? $id), 0, 500),
                    'link' => isset($a['link']) && str_starts_with((string) $a['link'], 'https://') ? mb_substr((string) $a['link'], 0, 500) : null,
                    'cve' => isset($a['cve']) ? mb_substr((string) $a['cve'], 0, 64) : null,
                ];
            }
        }

        return $out;
    }

    /** @param  list<array<string, string|null>>  $new */
    private function announce(array $new): void
    {
        $worst = $this->worst($new);
        $title = __('security.alert_title', ['count' => bn(count($new)), 'severity' => __('security.severity_'.$worst)]);
        $packages = collect($new)->pluck('package')->unique()->implode(', ');
        $body = __('security.alert_body', ['packages' => $packages]);
        $url = $new[0]['link'] ?? 'https://github.com/advisories';

        $admins = User::query()
            ->whereHas('roles', fn ($q) => $q->where('name', Role::SUPER_ADMIN))
            ->where('status', User::STATUS_ACTIVE)
            ->get();
        foreach ($admins as $admin) {
            $this->notifications->notify($admin, 'security_alert', $title, $body, $url);
        }

        $facts = [];
        foreach ($new as $i => $a) {
            $facts[bn($i + 1).'. '.$a['package'].' '.$a['installed_version']] =
                __('security.severity_'.$this->level($a['severity'])).' — '.$a['title'].($a['link'] ? ' ('.$a['link'].')' : '');
        }

        foreach ($this->mail->adminRecipients() as $address) {
            try {
                Mail::to($address)->send(new AccountMail(
                    __('security.mail_subject', ['count' => bn(count($new))]),
                    $title,
                    null,
                    [__('security.mail_line_1'), __('security.mail_line_2')],
                    $url,
                    __('security.mail_button'),
                    $facts,
                    lookKey: 'alert',
                ));
            } catch (\Throwable $e) {
                Log::warning('Security alert mail could not be sent', ['error' => $e::class]);
            }
        }
    }

    private function level(?string $severity): string
    {
        $s = strtolower((string) $severity);

        return in_array($s, ['critical', 'high', 'medium', 'low'], true) ? $s : 'unknown';
    }

    /** @param  list<array<string, string|null>>  $list */
    private function worst(array $list): string
    {
        $order = ['critical', 'high', 'medium', 'low', 'unknown'];
        $levels = array_map(fn ($a) => $this->level($a['severity']), $list);
        foreach ($order as $l) {
            if (in_array($l, $levels, true)) {
                return $l;
            }
        }

        return 'unknown';
    }
}
