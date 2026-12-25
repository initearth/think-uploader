<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\Storage\Qiniu;

use DateTimeInterface;
use InvalidArgumentException;
use League\Flysystem\Config;
use League\Flysystem\DirectoryAttributes;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\PathPrefixer;
use League\Flysystem\UnableToCheckFileExistence;
use League\Flysystem\UnableToCopyFile;
use League\Flysystem\UnableToDeleteDirectory;
use League\Flysystem\UnableToDeleteFile;
use League\Flysystem\UnableToGeneratePublicUrl;
use League\Flysystem\UnableToGenerateTemporaryUrl;
use League\Flysystem\UnableToListContents;
use League\Flysystem\UnableToMoveFile;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToRetrieveMetadata;
use League\Flysystem\UnableToSetVisibility;
use League\Flysystem\UnableToWriteFile;
use League\Flysystem\UrlGeneration\PublicUrlGenerator;
use League\Flysystem\UrlGeneration\TemporaryUrlGenerator;
use Qiniu\Auth;
use Qiniu\Cdn\CdnManager;
use Qiniu\Config as QiniuConfig;
use Qiniu\Http\Error;
use Qiniu\Storage\BucketManager;
use Qiniu\Storage\UploadManager;
use Throwable;

/**
 * 基于 initearth/qiniu-php-sdk 原生 SDK 的 Flysystem 适配器。
 */
final class KodoAdapter implements FilesystemAdapter, PublicUrlGenerator, TemporaryUrlGenerator
{
    private readonly string $accessKey;

    private readonly string $secretKey;

    private readonly string $bucket;

    private readonly string $domain;

    private readonly string $scheme;

    private readonly PathPrefixer $prefixer;

    private readonly int $tokenExpires;

    private ?Auth $auth = null;

    private ?UploadManager $uploadManager = null;

    private ?BucketManager $bucketManager = null;

    /** @param array<string, mixed> $config */
    public function __construct(array $config)
    {
        foreach (['access_key', 'secret_key', 'bucket', 'domain'] as $key) {
            if (empty($config[$key]) || ! is_string($config[$key])) {
                throw new InvalidArgumentException(sprintf('Missing required Qiniu config value: %s', $key));
            }
        }

        $this->accessKey = $config['access_key'];
        $this->secretKey = $config['secret_key'];
        $this->bucket = $config['bucket'];
        $this->domain = $config['domain'];
        $this->scheme = self::resolveScheme($config);
        $this->prefixer = new PathPrefixer(is_string($config['prefix'] ?? null) ? $config['prefix'] : '');
        $this->tokenExpires = max(1, (int) ($config['token_expires'] ?? 3600));
    }

    #[\Override]
    public function fileExists(string $path): bool
    {
        try {
            [, $error] = $this->bucketManager()->stat($this->bucket, $this->prefixedPath($path));

            return ! $error instanceof Error;
        } catch (Throwable $exception) {
            throw UnableToCheckFileExistence::forLocation($path, $exception);
        }
    }

    #[\Override]
    public function directoryExists(string $path): bool
    {
        return $this->fileExists($path);
    }

    #[\Override]
    public function write(string $path, string $contents, Config $config): void
    {
        $this->upload($path, $contents, $config);
    }

    #[\Override]
    public function writeStream(string $path, $contents, Config $config): void
    {
        $data = '';
        while (! feof($contents)) {
            $chunk = fread($contents, 8192);
            if ($chunk === false) {
                throw UnableToWriteFile::atLocation($path, 'Could not read upload stream.');
            }
            $data .= $chunk;
        }

        $this->upload($path, $data, $config);
    }

    #[\Override]
    public function read(string $path): string
    {
        try {
            $result = @file_get_contents($this->privateDownloadUrl($path));
        } catch (Throwable $exception) {
            throw UnableToReadFile::fromLocation($path, $exception->getMessage(), $exception);
        }

        if ($result === false) {
            throw UnableToReadFile::fromLocation($path);
        }

        return $result;
    }

    #[\Override]
    public function readStream(string $path)
    {
        if (! ini_get('allow_url_fopen')) {
            throw UnableToReadFile::fromLocation($path, 'allow_url_fopen is disabled.');
        }

        $stream = @fopen($this->privateDownloadUrl($path), 'r');
        if (! is_resource($stream)) {
            throw UnableToReadFile::fromLocation($path);
        }

        return $stream;
    }

    #[\Override]
    public function delete(string $path): void
    {
        try {
            [, $error] = $this->bucketManager()->delete($this->bucket, $this->prefixedPath($path));
        } catch (Throwable $exception) {
            throw UnableToDeleteFile::atLocation($path, $exception->getMessage(), $exception);
        }

        if ($error instanceof Error) {
            throw UnableToDeleteFile::atLocation($path, $error->message());
        }
    }

    #[\Override]
    public function deleteDirectory(string $path): void
    {
        try {
            $prefix = $this->prefixer->prefixDirectoryPath($path);
            $marker = null;

            do {
                [$result, $error] = $this->bucketManager()->listFiles($this->bucket, $prefix, $marker, 1000);
                if ($error instanceof Error) {
                    throw UnableToDeleteDirectory::atLocation($path, $error->message());
                }

                foreach (self::normalizeList($result['items'] ?? []) as $item) {
                    if (! is_array($item) || ! isset($item['key']) || ! is_string($item['key'])) {
                        continue;
                    }

                    [, $deleteError] = $this->bucketManager()->delete($this->bucket, $item['key']);
                    if ($deleteError instanceof Error) {
                        throw UnableToDeleteDirectory::atLocation($path, $deleteError->message());
                    }
                }

                $marker = isset($result['marker']) && is_string($result['marker']) && $result['marker'] !== ''
                    ? $result['marker']
                    : null;
            } while ($marker !== null);
        } catch (Throwable $exception) {
            throw UnableToDeleteDirectory::atLocation($path, $exception->getMessage(), $exception);
        }
    }

    #[\Override]
    public function createDirectory(string $path, Config $config): void
    {
        // 七牛 Kodo 为对象存储，无需创建目录。
    }

    #[\Override]
    public function setVisibility(string $path, string $visibility): void
    {
        throw UnableToSetVisibility::atLocation($path, 'Qiniu Kodo does not support per-object visibility.');
    }

    #[\Override]
    public function visibility(string $path): FileAttributes
    {
        throw UnableToRetrieveMetadata::visibility($path, 'Qiniu Kodo does not support per-object visibility.');
    }

    #[\Override]
    public function mimeType(string $path): FileAttributes
    {
        $metadata = $this->fetchMetadata($path);

        if ($metadata->mimeType() === null) {
            throw UnableToRetrieveMetadata::mimeType($path);
        }

        return $metadata;
    }

    #[\Override]
    public function lastModified(string $path): FileAttributes
    {
        $metadata = $this->fetchMetadata($path);

        if ($metadata->lastModified() === null) {
            throw UnableToRetrieveMetadata::lastModified($path);
        }

        return $metadata;
    }

    #[\Override]
    public function fileSize(string $path): FileAttributes
    {
        $metadata = $this->fetchMetadata($path);

        if ($metadata->fileSize() === null) {
            throw UnableToRetrieveMetadata::fileSize($path);
        }

        return $metadata;
    }

    #[\Override]
    public function listContents(string $path, bool $deep): iterable
    {
        $prefix = $path === '' ? $this->prefixer->prefixPath('') : $this->prefixer->prefixDirectoryPath($path);
        $marker = null;

        try {
            do {
                [$result, $error] = $this->bucketManager()->listFiles(
                    $this->bucket,
                    $prefix,
                    $marker,
                    1000,
                    $deep ? null : '/'
                );

                if ($error instanceof Error) {
                    throw UnableToListContents::atLocation($path, $deep, new \RuntimeException($error->message()));
                }

                foreach (self::normalizeList($result['dirs'] ?? []) as $dir) {
                    if (is_array($dir) && isset($dir['name']) && is_string($dir['name'])) {
                        yield new DirectoryAttributes($this->prefixer->stripDirectoryPrefix($dir['name']));
                    }
                }

                foreach (self::normalizeList($result['items'] ?? []) as $item) {
                    if (! is_array($item) || ! isset($item['key']) || ! is_string($item['key'])) {
                        continue;
                    }

                    $putTime = $item['putTime'] ?? null;
                    $lastModified = is_numeric($putTime) ? (int) floor((float) $putTime / 10000000) : null;

                    yield new FileAttributes(
                        $this->prefixer->stripPrefix($item['key']),
                        isset($item['fsize']) ? (int) $item['fsize'] : null,
                        null,
                        $lastModified,
                        isset($item['mimeType']) && is_string($item['mimeType']) ? $item['mimeType'] : null
                    );
                }

                $marker = isset($result['marker']) && is_string($result['marker']) && $result['marker'] !== ''
                    ? $result['marker']
                    : null;
            } while ($marker !== null);
        } catch (Throwable $exception) {
            throw UnableToListContents::atLocation($path, $deep, $exception);
        }
    }

    #[\Override]
    public function move(string $source, string $destination, Config $config): void
    {
        try {
            [, $error] = $this->bucketManager()->rename(
                $this->bucket,
                $this->prefixedPath($source),
                $this->prefixedPath($destination)
            );
        } catch (Throwable $exception) {
            throw UnableToMoveFile::fromLocationTo($source, $destination, $exception);
        }

        if ($error instanceof Error) {
            throw UnableToMoveFile::fromLocationTo($source, $destination, new \RuntimeException($error->message()));
        }
    }

    #[\Override]
    public function copy(string $source, string $destination, Config $config): void
    {
        try {
            [, $error] = $this->bucketManager()->copy(
                $this->bucket,
                $this->prefixedPath($source),
                $this->bucket,
                $this->prefixedPath($destination)
            );
        } catch (Throwable $exception) {
            throw UnableToCopyFile::fromLocationTo($source, $destination, $exception);
        }

        if ($error instanceof Error) {
            throw UnableToCopyFile::fromLocationTo($source, $destination, new \RuntimeException($error->message()));
        }
    }

    #[\Override]
    public function publicUrl(string $path, Config $config): string
    {
        return $this->getUrl($path);
    }

    public function getUrl(string $path): string
    {
        try {
            $key = $this->encodeKey($this->prefixedPath($path));
            $domain = rtrim($this->domain, '/');

            return str_starts_with($domain, 'http://') || str_starts_with($domain, 'https://')
                ? $domain.'/'.$key
                : $this->scheme.'://'.$domain.'/'.$key;
        } catch (Throwable $exception) {
            throw UnableToGeneratePublicUrl::dueToError($path, $exception);
        }
    }

    #[\Override]
    public function temporaryUrl(string $path, DateTimeInterface $expiresAt, Config $config): string
    {
        return $this->getTemporaryUrl($path, $expiresAt);
    }

    public function getTemporaryUrl(string $path, DateTimeInterface|int|string $expiration): string
    {
        try {
            $now = time();
            if ($expiration instanceof DateTimeInterface) {
                $expires = $expiration->getTimestamp() - $now;
            } elseif (is_string($expiration)) {
                $timestamp = strtotime($expiration);
                $expires = $timestamp === false ? 3600 : $timestamp - $now;
            } else {
                $expires = $expiration > $now ? $expiration - $now : $expiration;
            }

            return $this->privateDownloadUrl($path, $expires > 0 ? $expires : 3600);
        } catch (Throwable $exception) {
            throw UnableToGenerateTemporaryUrl::dueToError($path, $exception);
        }
    }

    public function privateDownloadUrl(string $path, int $expires = 3600): string
    {
        return $this->auth()->privateDownloadUrl($this->getUrl($path), $expires);
    }

    public function cdnManager(): CdnManager
    {
        return new CdnManager($this->auth());
    }

    public function auth(): Auth
    {
        return $this->auth ?? $this->auth = new Auth($this->accessKey, $this->secretKey);
    }

    public function uploadManager(): UploadManager
    {
        return $this->uploadManager ?? $this->uploadManager = new UploadManager(self::buildQiniuConfig());
    }

    public function bucketManager(): BucketManager
    {
        return $this->bucketManager ?? $this->bucketManager = new BucketManager($this->auth(), self::buildQiniuConfig());
    }

    public function bucket(): string
    {
        return $this->bucket;
    }

    private function upload(string $path, string $body, Config $config): void
    {
        $key = $this->prefixedPath($path);

        try {
            $token = $this->auth()->uploadToken($this->bucket, $key, $this->tokenExpires);
            $mime = $config->get('mimetype') ?? $config->get('mime') ?? 'application/octet-stream';

            [, $error] = $this->uploadManager()->put(
                $token,
                $key,
                $body,
                null,
                is_string($mime) && $mime !== '' ? $mime : 'application/octet-stream',
                $key
            );
        } catch (Throwable $exception) {
            throw UnableToWriteFile::atLocation($path, $exception->getMessage(), $exception);
        }

        if ($error instanceof Error) {
            throw UnableToWriteFile::atLocation($path, $error->message());
        }
    }

    private function fetchMetadata(string $path): FileAttributes
    {
        try {
            [$stat, $error] = $this->bucketManager()->stat($this->bucket, $this->prefixedPath($path));
        } catch (Throwable $exception) {
            throw UnableToRetrieveMetadata::create($path, 'metadata', $exception->getMessage(), $exception);
        }

        if ($error instanceof Error) {
            throw UnableToRetrieveMetadata::create($path, 'metadata', $error->message());
        }

        $putTime = $stat['putTime'] ?? null;

        return new FileAttributes(
            $path,
            isset($stat['fsize']) ? (int) $stat['fsize'] : null,
            null,
            is_numeric($putTime) ? (int) floor((float) $putTime / 10000000) : null,
            isset($stat['mimeType']) && is_string($stat['mimeType']) ? $stat['mimeType'] : null
        );
    }

    private static function buildQiniuConfig(): QiniuConfig
    {
        return new QiniuConfig();
    }

    private function prefixedPath(string $path): string
    {
        return $this->prefixer->prefixPath($path);
    }

    private function encodeKey(string $key): string
    {
        $segments = array_map(
            rawurlencode(...),
            array_filter(explode('/', $key), static fn (string $segment): bool => $segment !== '')
        );

        return implode('/', $segments);
    }

    /** @param array<string, mixed> $config */
    private static function resolveScheme(array $config): string
    {
        if (array_key_exists('use_https', $config)) {
            return $config['use_https'] ? 'https' : 'http';
        }

        $scheme = strtolower((string) ($config['scheme'] ?? 'https'));

        return in_array($scheme, ['http', 'https'], true) ? $scheme : 'https';
    }

    /** @return list<mixed> */
    private static function normalizeList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_is_list($value) ? $value : [$value];
    }
}
