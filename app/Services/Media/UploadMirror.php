<?php

namespace App\Services\Media;

use App\Services\Settings\SettingService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * The lasting copy of staff uploads (course covers, payment QR images, the about photo, the signature). FlyNode gives
 * every deploy an empty disk, so each upload is also kept in the site's R2 bucket under uploads/ and brought back the
 * first time it is asked for. Only MirroredDisk, uploads:sync and UploadController use this.
 *
 * Active in production only (config filesystems.disks.public.mirror): a laptop copy must never change live's files.
 */
class UploadMirror
{
    public const PREFIX = 'uploads/';

    /** A name that is not in the bucket is not looked up again for this long (bots asking for random files). */
    private const MISS_SECONDS = 300;

    public function __construct(private readonly SettingService $settings) {}

    public function active(): bool
    {
        if (! config('filesystems.disks.public.mirror')) {
            return false;
        }
        try {
            foreach (['r2_account_id', 'r2_access_key_id', 'r2_secret_access_key', 'r2_bucket'] as $key) {
                if (blank($this->settings->get($key))) {
                    return false;
                }
            }
        } catch (\Throwable) {
            return false;   // no settings table yet (fresh install)
        }

        return true;
    }

    /** Pictures in a folder only: never a hidden file, another type, or a path that climbs out. */
    public static function accepts(string $path): bool
    {
        return strlen($path) <= 200 && preg_match('#\A[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)+\.(?:webp|png|jpe?g|gif)\z#i', $path) === 1;
    }

    /** Copy a file just written to this server's disk. A failure is reported; uploads:sync tries again. */
    public function keep(string $path, string $localPath): bool
    {
        if (! $this->active() || ! self::accepts($path) || ! is_file($localPath)) {
            return false;
        }
        try {
            $this->bucket()->putFile(self::PREFIX.$path, $localPath, File::mimeType($localPath) ?: 'application/octet-stream');
            Cache::forget($this->missKey($path));

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    public function forget(string $path): void
    {
        if (! $this->active() || ! self::accepts($path)) {
            return;
        }
        try {
            $this->bucket()->delete(self::PREFIX.$path);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Bring a missing file back to this server's disk. True when it is there afterwards. */
    public function restore(string $path, string $localPath): bool
    {
        if (is_file($localPath)) {
            return true;
        }
        if (! self::accepts($path) || ! $this->active() || Cache::has($this->missKey($path))) {
            return false;
        }

        $part = null;
        try {
            $size = $this->bucket()->size(self::PREFIX.$path);
            if ($size === null) {
                Cache::put($this->missKey($path), true, self::MISS_SECONDS);

                return false;
            }

            // Written beside its place and renamed, so nobody is ever served half a picture.
            File::ensureDirectoryExists(dirname($localPath));
            $part = $localPath.'.'.bin2hex(random_bytes(6)).'.part';
            $this->bucket()->getFile(self::PREFIX.$path, $part);
            clearstatcache(true, $part);
            if (filesize($part) !== $size) {
                throw new RuntimeException('Incomplete upload copy: '.$path);
            }
            chmod($part, 0644);

            return rename($part, $localPath);
        } catch (\Throwable $e) {
            report($e);

            return false;
        } finally {
            if ($part !== null && is_file($part)) {
                @unlink($part);
            }
        }
    }

    /**
     * Copy every local upload the bucket does not have (or has in another size). Returns how many were sent.
     *
     * Listing the whole bucket is the slow part, so it is skipped while the local files are exactly as they were after
     * the last run in which every copy went through (2026-12-27: the listing made cron minutes slow). The remembered
     * state lasts a day, so the bucket is still compared in full once a day even when nothing changes here.
     */
    public function sync(string $root): int
    {
        if (! $this->active() || ! is_dir($root)) {
            return 0;
        }

        $files = [];
        foreach (File::allFiles($root) as $file) {
            $path = str_replace('\\', '/', $file->getRelativePathname());
            if (self::accepts($path)) {
                $files[$path] = $file;
            }
        }
        $state = $this->localState($files);
        $stateKey = 'uploads:sync:state:'.sha1((string) $this->settings->get('r2_bucket').'|'.$root);
        if (Cache::get($stateKey) === $state) {
            return 0;
        }

        $kept = array_column($this->bucket()->list(self::PREFIX), 'size', 'key');
        $sent = 0;
        $failed = false;
        foreach ($files as $path => $file) {
            if (($kept[self::PREFIX.$path] ?? null) !== $file->getSize()) {
                $failed = ! $this->keep($path, $file->getPathname()) || $failed;
                $sent++;
            }
        }
        if (! $failed) {
            Cache::put($stateKey, $state, now()->addDay());
        }

        return $sent;
    }

    /** @param  array<string, \SplFileInfo>  $files */
    private function localState(array $files): string
    {
        ksort($files);
        $lines = [];
        foreach ($files as $path => $file) {
            $lines[] = $path.'|'.$file->getSize().'|'.$file->getMTime();
        }

        return sha1(implode("\n", $lines));
    }

    private function bucket(): AudioBucket
    {
        return app(AudioBucket::class);
    }

    private function missKey(string $path): string
    {
        return 'uploads:missing:'.sha1($path);
    }
}
