<?php

namespace App\Services\Media;

/**
 * The few bucket operations lesson audio needs. `R2Bucket` talks to Cloudflare R2 over its S3 API;
 * tests swap in a fake through the container.
 */
interface AudioBucket
{
    /**
     * A short-lived URL the BROWSER uploads the file to with a plain PUT.
     *
     * @return array{url: string, headers: array<string, string>}
     */
    public function presignUpload(string $key, string $contentType, int $minutes): array;

    /** A short-lived URL that plays/downloads a private object. */
    public function presignDownload(string $key, int $minutes): string;

    /** Size in bytes of an object, or null when it is not there. */
    public function size(string $key): ?int;

    public function delete(string $key): void;

    /**
     * Count every object in the bucket (paged listing).
     *
     * @return array{objects: int, bytes: int}
     */
    public function usage(): array;

    /** Upload a local file from the server (database backups). */
    public function putFile(string $key, string $localPath, string $contentType): void;

    /** Download an object to a local file (database backups). */
    public function getFile(string $key, string $localPath): void;

    /**
     * Objects under a prefix, oldest first.
     *
     * @return list<array{key: string, size: int, modified: \DateTimeInterface}>
     */
    public function list(string $prefix): array;

    /** Cheap "can these credentials reach the bucket?" probe. Throws on failure. */
    public function probe(): void;

    /**
     * Allow the site's own pages to PUT into the bucket from the browser.
     *
     * @param  list<string>  $origins
     */
    public function allowBrowserUploads(array $origins): void;
}
