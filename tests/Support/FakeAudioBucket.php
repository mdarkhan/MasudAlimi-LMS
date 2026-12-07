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
