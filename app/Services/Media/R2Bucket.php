<?php

namespace App\Services\Media;

use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;

/**
 * Cloudflare R2 through its S3-compatible API (endpoint https://{account}.r2.cloudflarestorage.com,
 * region "auto"). Built fresh from the stored settings each time it is resolved, so a credentials
 * change in the admin panel applies to the very next request.
 */
class R2Bucket implements AudioBucket
{
    private readonly S3Client $client;

    public function __construct(
        string $accountId,
        string $accessKeyId,
        string $secretAccessKey,
        private readonly string $bucket,
    ) {
        $this->client = new S3Client([
            'version' => 'latest',
            'region' => 'auto',
            'endpoint' => 'https://'.$accountId.'.r2.cloudflarestorage.com',
            'use_path_style_endpoint' => true,
            'credentials' => ['key' => $accessKeyId, 'secret' => $secretAccessKey],
            'http' => ['connect_timeout' => 10, 'timeout' => 30],
            // R2 rejects the newer default checksum headers on presigned PUTs from browsers.
            'request_checksum_calculation' => 'when_required',
            'response_checksum_validation' => 'when_required',
        ]);
    }

    public function presignUpload(string $key, string $contentType, int $minutes): array
    {
        $command = $this->client->getCommand('PutObject', [
            'Bucket' => $this->bucket,
            'Key' => $key,
            'ContentType' => $contentType,
        ]);

        $request = $this->client->createPresignedRequest($command, "+{$minutes} minutes");

        // Only Content-Type is signed besides Host; the browser cannot (and need not) send Host itself.
        return ['url' => (string) $request->getUri(), 'headers' => ['Content-Type' => $contentType]];
    }

    public function presignDownload(string $key, int $minutes): string
    {
        $command = $this->client->getCommand('GetObject', ['Bucket' => $this->bucket, 'Key' => $key]);

        return (string) $this->client->createPresignedRequest($command, "+{$minutes} minutes")->getUri();
    }

    public function size(string $key): ?int
    {
        try {
            $head = $this->client->headObject(['Bucket' => $this->bucket, 'Key' => $key]);
        } catch (S3Exception $e) {
            if ($e->getStatusCode() === 404) {
                return null;
            }
            throw $e;
        }

        return (int) $head['ContentLength'];
    }

    public function delete(string $key): void
    {
        $this->client->deleteObject(['Bucket' => $this->bucket, 'Key' => $key]);
    }

    public function usage(): array
    {
        $objects = 0;
        $bytes = 0;

        foreach ($this->client->getPaginator('ListObjectsV2', ['Bucket' => $this->bucket]) as $page) {
            foreach ($page['Contents'] ?? [] as $object) {
                $objects++;
                $bytes += (int) $object['Size'];
            }
        }

        return ['objects' => $objects, 'bytes' => $bytes];
    }

    public function putFile(string $key, string $localPath, string $contentType): void
    {
        $this->client->putObject(['Bucket' => $this->bucket, 'Key' => $key, 'SourceFile' => $localPath, 'ContentType' => $contentType]);
    }

    public function getFile(string $key, string $localPath): void
    {
        $this->client->getObject(['Bucket' => $this->bucket, 'Key' => $key, 'SaveAs' => $localPath]);
    }

    public function list(string $prefix): array
    {
        $out = [];
        foreach ($this->client->getPaginator('ListObjectsV2', ['Bucket' => $this->bucket, 'Prefix' => $prefix]) as $page) {
            foreach ($page['Contents'] ?? [] as $object) {
                $out[] = ['key' => (string) $object['Key'], 'size' => (int) $object['Size'], 'modified' => $object['LastModified']];
            }
        }
        usort($out, fn ($a, $b) => $a['modified'] <=> $b['modified']);

        return $out;
    }

    public function probe(): void
    {
        $this->client->listObjectsV2(['Bucket' => $this->bucket, 'MaxKeys' => 1]);
    }

    public function allowBrowserUploads(array $origins): void
    {
        $this->client->putBucketCors([
            'Bucket' => $this->bucket,
            'CORSConfiguration' => ['CORSRules' => [[
                'AllowedOrigins' => array_values($origins),
                'AllowedMethods' => ['PUT', 'GET', 'HEAD'],
                'AllowedHeaders' => ['content-type'],
                'ExposeHeaders' => ['ETag'],
                'MaxAgeSeconds' => 3600,
            ]]],
        ]);
    }
}
