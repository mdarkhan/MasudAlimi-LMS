<?php

namespace Tests\Support;

use App\Services\Media\AudioBucket;
use RuntimeException;

/** In-memory stand-in for the R2 bucket. `$objects` holds key => size; tests "upload" by adding to it. */
class FakeAudioBucket implements AudioBucket
{
    /** @var array<string, int> */
    public array $objects = [];

    /** @var list<string> */
    public array $deleted = [];

    /** @var list<string>|null */
    public ?array $corsOrigins = null;

    public bool $failProbe = false;

    public bool $refuseCors = false;

    public function presignUpload(string $key, string $contentType, int $minutes): array
    {
        return ['url' => 'https://fake-r2.test/'.$key.'?sig=put', 'headers' => ['Content-Type' => $contentType]];
    }

    public function presignDownload(string $key, int $minutes): string
    {
        return 'https://fake-r2.test/'.$key.'?sig=get';
    }

    public function size(string $key): ?int
    {
        return $this->objects[$key] ?? null;
    }

    public function delete(string $key): void
    {
        unset($this->objects[$key]);
        $this->deleted[] = $key;
    }

    public function usage(): array
    {
        return ['objects' => count($this->objects), 'bytes' => array_sum($this->objects)];
    }

    /** @var array<string, string> key => file contents (backups) */
    public array $files = [];

    /** @var array<string, \DateTimeInterface> */
    public array $modified = [];

    public function putFile(string $key, string $localPath, string $contentType): void
    {
        $this->files[$key] = (string) file_get_contents($localPath);
        $this->objects[$key] = strlen($this->files[$key]);
        $this->modified[$key] ??= new \DateTimeImmutable;
    }

    public function getFile(string $key, string $localPath): void
    {
        if (! isset($this->files[$key])) {
            throw new RuntimeException('NoSuchKey');
        }
        file_put_contents($localPath, $this->files[$key]);
    }

    public function list(string $prefix): array
    {
        $out = [];
        foreach ($this->objects as $key => $size) {
            if (str_starts_with($key, $prefix)) {
                $out[] = ['key' => $key, 'size' => $size, 'modified' => $this->modified[$key] ?? new \DateTimeImmutable];
            }
        }
        usort($out, fn ($a, $b) => $a['modified'] <=> $b['modified']);

        return $out;
    }

    public function probe(): void
    {
        if ($this->failProbe) {
            throw new RuntimeException('InvalidAccessKeyId');
        }
    }

    public function allowBrowserUploads(array $origins): void
    {
        if ($this->refuseCors) {
            throw new RuntimeException('AccessDenied');
        }
        $this->corsOrigins = $origins;
    }
}
