<?php

namespace App\Services\Backup;

use App\Models\Role;
use App\Models\User;
use App\Services\Media\AudioBucket;
use App\Services\Media\AudioStorageService;
use App\Services\Notifications\NotificationService;
use App\Services\Settings\MailSettings;
use App\Services\Settings\SettingService;
use App\Mail\AccountMail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * Daily database backup (owner 2026-12-08): the WHOLE database as SQL, gzip-compressed, encrypted, uploaded to the
 * Cloudflare R2 bucket under `backups/`, kept for RETENTION_DAYS days.
 *
 * - Written in PHP (no mysqldump binary on the host): every table's CREATE statement + its rows as INSERTs,
 *   with foreign-key checks off while restoring.
 * - Encrypted with libsodium secretstream (XChaCha20-Poly1305) under a key derived from APP_KEY, so a leaked bucket
 *   reveals nothing. KEEP APP_KEY: a backup can only be opened with the same APP_KEY (the download button here
 *   decrypts it to a plain .sql.gz that phpMyAdmin imports directly).
 * - A failure rings the super admins' bell and emails the staff address ONCE per failure streak.
 * The only writer of the backup_* settings.
 */
class BackupService
{
    public const PREFIX = 'backups/';
    public const RETENTION_DAYS = 30;
    private const MAGIC = "MABK1\n";
    private const CHUNK = 65536;

    public function __construct(
        private readonly SettingService $settings,
        private readonly AudioStorageService $storage,
        private readonly NotificationService $notifications,
        private readonly MailSettings $mail,
    ) {}

    public function available(): bool
    {
        return $this->storage->configured();
    }

    /**
     * Make one backup now. Returns the stored object (key + size), or null on failure ($error says why).
     *
     * @return array{key: string, size: int}|null
     */
    public function run(?string &$error = null): ?array
    {
        if (! $this->available()) {
            $error = 'not_configured';
            $this->failed($error);

            return null;
        }

        $sql = tempnam(sys_get_temp_dir(), 'bk');
        $enc = $sql.'.enc';
        try {
            $this->dump($sql);
            $this->encrypt($sql, $enc);
            // A random tail (owner 2026-12-08) so a backup's name can never be guessed from its date, even if the
            // bucket is reachable through a public link for lesson audio. The file is encrypted either way.
            $key = self::PREFIX.'db-'.CarbonImmutable::now()->format('Y-m-d-His').'-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(20)).'.sql.gz.enc';
            $bucket = $this->bucket();
            $bucket->putFile($key, $enc, 'application/octet-stream');
            $size = (int) filesize($enc);
            $this->prune($bucket);

            $this->settings->set([
                'backup_last_at' => CarbonImmutable::now()->toIso8601String(),
                'backup_last_size' => $size,
                'backup_last_error' => '',
                'backup_alerted' => false,
            ]);

            return ['key' => $key, 'size' => $size];
        } catch (\Throwable $e) {
            $error = class_basename($e).': '.mb_substr($e->getMessage(), 0, 200);
            Log::error('Backup failed', ['error' => $e::class]);
            $this->failed($error);

            return null;
        } finally {
            @unlink($sql);
            @unlink($enc);
        }
    }

    /** @return list<array{key: string, size: int, modified: \DateTimeInterface}> newest first */
    public function list(): array
    {
        return array_reverse($this->bucket()->list(self::PREFIX));
    }

    /** Download and decrypt one backup to a local .sql.gz file; returns its path (caller deletes it). */
    public function decryptToFile(string $key): string
    {
        if (! str_starts_with($key, self::PREFIX) || str_contains($key, '..')) {
            throw new RuntimeException('Not a backup');
        }
        $enc = tempnam(sys_get_temp_dir(), 'bk');
        $out = $enc.'.sql.gz';
        try {
            $this->bucket()->getFile($key, $enc);
            $this->decrypt($enc, $out);
        } finally {
            @unlink($enc);
        }

        return $out;
    }

    /** Delete backups older than RETENTION_DAYS (never the newest one). */
    private function prune(AudioBucket $bucket): void
    {
        $all = $bucket->list(self::PREFIX);
        $cutoff = CarbonImmutable::now()->subDays(self::RETENTION_DAYS);
        foreach (array_slice($all, 0, max(0, count($all) - 1)) as $object) {
            if (CarbonImmutable::instance($object['modified'])->lt($cutoff)) {
                $bucket->delete($object['key']);
            }
        }
    }

    /** The whole database as gzip-compressed SQL. */
    private function dump(string $path): void
    {
        $gz = gzopen($path, 'wb6');
        if ($gz === false) {
            throw new RuntimeException('Cannot write the backup file');
        }
        $pdo = DB::connection()->getPdo();
        $w = fn (string $s) => gzwrite($gz, $s);

        $w("-- মাসউদ আলিমী database backup\n-- Made ".CarbonImmutable::now()->toIso8601String()."\n");
        $w("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

        $tables = collect(DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"))->map(fn ($r) => array_values((array) $r)[0]);
        foreach ($tables as $table) {
            $create = array_values((array) DB::selectOne("SHOW CREATE TABLE `{$table}`"))[1];
            $w("DROP TABLE IF EXISTS `{$table}`;\n{$create};\n");

            $columns = null;
            $batch = [];
            foreach (DB::table($table)->cursor() as $row) {
                $row = (array) $row;
                $columns ??= '(`'.implode('`,`', array_keys($row)).'`)';
                $batch[] = '('.implode(',', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $row)).')';
                if (count($batch) >= 200) {
                    $w("INSERT INTO `{$table}` {$columns} VALUES\n".implode(",\n", $batch).";\n");
                    $batch = [];
                }
            }
            if ($batch) {
                $w("INSERT INTO `{$table}` {$columns} VALUES\n".implode(",\n", $batch).";\n");
            }
            $w("\n");
        }
        $w("SET FOREIGN_KEY_CHECKS=1;\n");
        gzclose($gz);
    }

    private function key(): string
    {
        $appKey = (string) config('app.key');
        if (str_starts_with($appKey, 'base64:')) {
            $appKey = (string) base64_decode(substr($appKey, 7));
        }
        if ($appKey === '') {
            throw new RuntimeException('APP_KEY is not set');
        }

        return hash_hmac('sha256', 'masudalimi-backup-v1', $appKey, true);
    }

    private function encrypt(string $in, string $out): void
    {
        $src = fopen($in, 'rb');
        $dst = fopen($out, 'wb');
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($this->key());
        fwrite($dst, self::MAGIC.$header);
        $chunk = fread($src, self::CHUNK);
        while (true) {
            $next = fread($src, self::CHUNK);
            $last = $next === '' || $next === false;
            $tag = $last ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
            $cipher = sodium_crypto_secretstream_xchacha20poly1305_push($state, (string) $chunk, '', $tag);
            fwrite($dst, pack('N', strlen($cipher)).$cipher);
            if ($last) {
                break;
            }
            $chunk = $next;
        }
        fclose($src);
        fclose($dst);
    }

    private function decrypt(string $in, string $out): void
    {
        $src = fopen($in, 'rb');
        $dst = fopen($out, 'wb');
        try {
            if (fread($src, strlen(self::MAGIC)) !== self::MAGIC) {
                throw new RuntimeException('Not a backup file');
            }
            $header = fread($src, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $this->key());
            while (($len = fread($src, 4)) !== '' && $len !== false) {
                $cipher = fread($src, unpack('N', $len)[1]);
                $res = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $cipher);
                if ($res === false) {
                    throw new RuntimeException('Backup could not be decrypted (different APP_KEY or damaged file)');
                }
                [$plain, $tag] = $res;
                fwrite($dst, $plain);
                if ($tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
                    break;
                }
            }
        } finally {
            fclose($src);
            fclose($dst);
        }
    }

    private function bucket(): AudioBucket
    {
        return app(AudioBucket::class);
    }

    private function failed(string $error): void
    {
        $this->settings->set(['backup_last_error' => mb_substr($error, 0, 250)]);
        if ($this->settings->get('backup_alerted')) {
            return;
        }
        $this->settings->set(['backup_alerted' => true]);

        $supers = User::query()->whereHas('roles', fn ($q) => $q->where('name', Role::SUPER_ADMIN))->where('status', User::STATUS_ACTIVE)->get();
        foreach ($supers as $admin) {
            $this->notifications->notify($admin, 'backup_failed', 'ডেটাবেস ব্যাকআপ হয়নি', 'আজকের স্বয়ংক্রিয় ব্যাকআপ ব্যর্থ হয়েছে। ব্যাকআপ পাতা দেখুন।', route('admin.backups.index'), 'backup_failed', 1);
        }
        foreach ($this->mail->adminRecipients() as $address) {
            try {
                Mail::to($address)->send(new AccountMail('ডেটাবেস ব্যাকআপ ব্যর্থ হয়েছে', 'ডেটাবেস ব্যাকআপ হয়নি', null,
                    ['আজকের স্বয়ংক্রিয় ডেটাবেস ব্যাকআপ ব্যর্থ হয়েছে। আগের ব্যাকআপগুলো R2-তে আছে।', 'অ্যাডমিন → ব্যাকআপ পাতায় কারণ দেখুন, অথবা ডেভেলপারকে জানান।'],
                    route('admin.backups.index'), 'ব্যাকআপ পাতা খুলুন', ['কারণ' => mb_substr($error, 0, 200)], lookKey: 'alert'));
            } catch (\Throwable) {
                // logged by the caller already
            }
        }
    }
}
