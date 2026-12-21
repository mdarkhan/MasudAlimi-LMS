<?php

namespace App\Services\Zakat;

use App\Models\User;
use App\Services\Settings\SettingService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * The ustaz's signature on the printed Zakat statement (owner 2026-12-21). The only writer of `zakat_sign_image`.
 * An uploaded image lives on the uploads disk under zakat/ (random name); with none, the bundled default
 * (public/images/zakat/signature-default.png, transparent) is used. Replacing or resetting deletes the old upload.
 */
class ZakatSignature
{
    public const DEFAULT = 'images/zakat/signature-default.png';

    public function __construct(private readonly SettingService $settings) {}

    /** The image URL to print, or null when the image is switched off. */
    public function url(): ?string
    {
        if (! $this->settings->get('zakat_sign_image_on', true)) {
            return null;
        }

        return $this->uploadedUrl() ?? asset(self::DEFAULT);
    }

    /** The URL of the current image whether or not it is switched on (admin preview). */
    public function previewUrl(): string
    {
        return $this->uploadedUrl() ?? asset(self::DEFAULT);
    }

    public function isCustom(): bool
    {
        return filled($this->settings->get('zakat_sign_image', ''));
    }

    public function store(UploadedFile $file, ?User $by = null): void
    {
        $path = $file->store('zakat', $this->disk());
        $this->forgetUpload();
        $this->settings->set(['zakat_sign_image' => $path], $by);
    }

    /** Back to the bundled default. */
    public function reset(?User $by = null): void
    {
        $this->forgetUpload();
        $this->settings->set(['zakat_sign_image' => ''], $by);
    }

    private function uploadedUrl(): ?string
    {
        $path = (string) $this->settings->get('zakat_sign_image', '');

        return $path !== '' ? Storage::disk($this->disk())->url($path) : null;
    }

    private function forgetUpload(): void
    {
        $old = (string) $this->settings->get('zakat_sign_image', '');
        if ($old !== '') {
            Storage::disk($this->disk())->delete($old);
        }
    }

    private function disk(): string
    {
        return (string) config('filesystems.uploads_disk');
    }
}
