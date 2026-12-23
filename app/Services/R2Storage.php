<?php

namespace App\Services;

/** Cloudflare R2 through the S3 API. The browser uploads straight here with a signed URL. */
class R2Storage
{
    private ?object $client = null;

    public function configured(): bool
    {
        return class_exists(\Aws\S3\S3Client::class)
            && config('r2.key') && config('r2.secret') && config('r2.bucket') && config('r2.endpoint') && config('r2.public_url');
    }

    private function client(): \Aws\S3\S3Client
    {
        return $this->client ??= new \Aws\S3\S3Client([
            'version' => 'latest',
            'region' => config('r2.region'),
            'endpoint' => config('r2.endpoint'),
            'use_path_style_endpoint' => true,
            'credentials' => ['key' => config('r2.key'), 'secret' => config('r2.secret')],
        ]);
    }

    public function presignPut(string $key, string $contentType): string
    {
        $cmd = $this->client()->getCommand('PutObject', ['Bucket' => config('r2.bucket'), 'Key' => $key, 'ContentType' => $contentType]);

        return (string) $this->client()->createPresignedRequest($cmd, '+'.config('r2.presign_minutes').' minutes')->getUri();
    }

    /** Short-lived read URL for protected downloads (never for public media). */
    public function presignGet(string $key, int $minutes = 10): string
    {
        $cmd = $this->client()->getCommand('GetObject', ['Bucket' => config('r2.bucket'), 'Key' => $key]);

        return (string) $this->client()->createPresignedRequest($cmd, '+'.$minutes.' minutes')->getUri();
    }

    /** A short-lived link that makes the browser SAVE the file (no new tab, the page stays). */
    public function presignDownload(string $key, string $filename, int $minutes = 10): string
    {
        $cmd = $this->client()->getCommand('GetObject', [
            'Bucket' => config('r2.bucket'), 'Key' => $key,
            'ResponseContentDisposition' => 'attachment; filename="'.$filename.'"',
        ]);

        return (string) $this->client()->createPresignedRequest($cmd, '+'.$minutes.' minutes')->getUri();
    }

    /** @return array{size: int, type: string}|null null when the object is not there */
    public function head(string $key): ?array
    {
        try {
            $r = $this->client()->headObject(['Bucket' => config('r2.bucket'), 'Key' => $key]);

            return ['size' => (int) $r['ContentLength'], 'type' => (string) $r['ContentType']];
        } catch (\Aws\Exception\AwsException $e) {
            return null;
        }
    }

    public function get(string $key): string
    {
        return (string) $this->client()->getObject(['Bucket' => config('r2.bucket'), 'Key' => $key])['Body'];
    }

    public function put(string $key, string $body, string $contentType): void
    {
        $this->client()->putObject(['Bucket' => config('r2.bucket'), 'Key' => $key, 'Body' => $body, 'ContentType' => $contentType]);
    }

    public function delete(string $key): void
    {
        $this->client()->deleteObject(['Bucket' => config('r2.bucket'), 'Key' => $key]);
    }

    /** Write, read back and delete a small test file. Returns null when fine, else a plain message. */
    public function test(): ?string
    {
        if (! $this->configured()) {
            return 'R2 is not set up. Add the R2_* lines to .env (see README).';
        }

        try {
            $key = 'platform/_health/'.bin2hex(random_bytes(6)).'.txt';
            $this->put($key, 'ok', 'text/plain');
            $ok = $this->get($key) === 'ok';
            $this->delete($key);

            return $ok ? null : 'R2 answered, but the test file did not read back correctly.';
        } catch (\Throwable $e) {
            return 'R2 refused the test: '.$e->getMessage();
        }
    }
}
