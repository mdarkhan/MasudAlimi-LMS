<?php

namespace App\Services\Media;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Cover pictures (courses, books) are kept as a small WebP: a 2 MB PNG on the homepage is slow on a phone (owner
 * 2026-12-23). The picture is scaled down to MAX_WIDTH, never up, and turned upright. Whenever that cannot be done
 * safely (unreadable or animated file, too large for the memory left) or would not save anything, the uploaded file
 * is kept exactly as it is — an upload never fails because of this step.
 */
class CoverImage
{
    public const MAX_WIDTH = 1600;

    private const QUALITY = 82;

    /** Store an uploaded cover on the uploads disk and return its path (null when it could not be written). */
    public function store(UploadedFile $file, string $folder): ?string
    {
        $disk = (string) config('filesystems.uploads_disk');
        $webp = $this->toWebp((string) $file->get());

        if ($webp !== null) {
            $path = $folder.'/'.Str::random(40).'.webp';
            if (Storage::disk($disk)->put($path, $webp)) {
                return $path;
            }
        }

        return $file->store($folder, $disk) ?: null;
    }

    /** The picture as a WebP no wider than MAX_WIDTH, or null when the original should be kept. */
    public function toWebp(string $bytes): ?string
    {
        $info = $bytes === '' ? false : @getimagesizefromstring($bytes);
        if ($info === false || ! function_exists('imagewebp') || ! $this->fitsInMemory($info[0], $info[1])) {
            return null;
        }

        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            return null;
        }

        imagepalettetotruecolor($image);

        // Scale first, so turning and encoding work on the small copy.
        $turn = $info[2] === IMAGETYPE_JPEG ? $this->rotation($bytes) : 0;
        $width = $turn % 180 === 0 ? imagesx($image) : imagesy($image);
        if ($width > self::MAX_WIDTH) {
            $w = max(1, (int) round(imagesx($image) * self::MAX_WIDTH / $width));
            $h = max(1, (int) round(imagesy($image) * self::MAX_WIDTH / $width));
            // imagecopyresampled, not imagescale: the latter refuses its bicubic mode on some GD builds.
            $scaled = imagecreatetruecolor($w, $h);
            if ($scaled === false) {
                return null;
            }
            imagealphablending($scaled, false);
            imagesavealpha($scaled, true);
            if (! imagecopyresampled($scaled, $image, 0, 0, 0, 0, $w, $h, imagesx($image), imagesy($image))) {
                return null;
            }
            $image = $scaled;
        }
        if ($turn !== 0) {
            $turned = imagerotate($image, $turn, 0);
            if ($turned === false) {
                return null;
            }
            $image = $turned;
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);

        ob_start();
        $ok = imagewebp($image, null, self::QUALITY);
        $webp = (string) ob_get_clean();

        return $ok && $webp !== '' && strlen($webp) < strlen($bytes) ? $webp : null;
    }

    /** GD holds about 5 bytes per pixel, plus the scaled copy; stay well inside what is left. */
    private function fitsInMemory(int $width, int $height): bool
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        if ($limit <= 0) {
            return $width * $height <= 60_000_000;
        }

        return $width * $height * 5 + 24 * 1024 * 1024 < $limit - memory_get_usage(true);
    }

    /** Phone photos carry their orientation as a tag, which a WebP made here would lose. */
    private function rotation(string $bytes): int
    {
        if (! function_exists('exif_read_data')) {
            return 0;
        }
        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, $bytes);
        rewind($stream);
        $exif = @exif_read_data($stream);
        fclose($stream);

        return match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180, 6 => 270, 8 => 90, default => 0,
        };
    }
}
