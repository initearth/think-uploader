<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\Storage\Qiniu;

use DateTimeInterface;
use InvalidArgumentException;
use League\Flysystem\Config;
use League\Flysystem\DirectoryAttributes;
use League\Flysystem\FileAttributes;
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
use Initearth\ThinkUploader\Storage\MetadataProvider;
use Initearth\ThinkUploader\Storage\ObjectStorageAdapter;
use Qiniu\Auth;
use Qiniu\Cdn\CdnManager;
use Qiniu\Config as QiniuConfig;
use Qiniu\Http\Client as QiniuHttpClient;
use Qiniu\Http\Error;
use Qiniu\Storage\BucketManager;
use Qiniu\Storage\ResumeUploader;
use Qiniu\Storage\UploadManager;
use RuntimeException;
use Throwable;

/**
 * 基于 initearth/qiniu-php-sdk 原生 SDK 的 Flysystem 适配器。
 */
final class KodoAdapter extends ObjectStorageAdapter implements MetadataProvider
{
    private readonly string $accessKey;

    private readonly string $secretKey;

    private readonly string $bucket;

    private readonly string $domain;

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
        $this->initObjectStorage($config);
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
        if (! is_resource($contents)) {
            throw UnableToWriteFile::atLocation($path, 'Expected a readable stream resource.');
        }

        $meta = stream_get_meta_data($contents);
        $stat = fstat($contents);
        $size = is_array($stat) ? (int) $stat['size'] : 0;

        if ($meta['seekable'] === true && $size > QiniuConfig::BLOCK_SIZE) {
            $this->uploadStreamDirect($path, $contents, $size, $config);

            return;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'think-uploader-');
        if ($tmp === false) {
            throw UnableToWriteFile::atLocation($path, 'Could not create temporary file.');
        }

        try {
            $target = fopen($tmp, 'wb');
            if (! is_resource($target)) {
                throw UnableToWriteFile::atLocation($path, 'Could not open temporary file.');
            }

            while (! feof($contents)) {
                $chunk = fread($contents, 8192);
                if ($chunk === false) {
                    fclose($target);

                    throw UnableToWriteFile::atLocation($path, 'Could not read upload stream.');
                }
                if (fwrite($target, $chunk) === false) {
                    fclose($target);

                    throw UnableToWriteFile::atLocation($path, 'Could not write temporary file.');
                }
            }
            fclose($target);

            $this->uploadFile($path, $tmp, $config);
        } finally {
            @unlink($tmp);
        }
    }

    #[\Override]
    public function read(string $path): string
    {
        $response = $this->download($path);

        return is_string($response->body()) ? $response->body() : '';
    }

    #[\Override]
    public function readStream(string $path)
    {
        $response = $this->download($path);
        $stream = fopen('php://temp', 'r+');
        if (! is_resource($stream)) {
            throw UnableToReadFile::fromLocation($path, 'Could not create temporary stream.');
        }

        $body = $response->body();
        if (is_string($body) && $body !== '') {
            fwrite($stream, $body);
        }
        rewind($stream);

        return $stream;
    }

    private function download(string $path): \Qiniu\Http\Response
    {
        try {
            $response = QiniuHttpClient::get($this->privateDownloadUrl($path));
        } catch (Throwable $exception) {
            throw UnableToReadFile::fromLocation($path, $exception->getMessage(), $exception);
        }

        if (!$response->ok()) {
            $reason = (string) ($response->error ?? 'HTTP '.$response->statusCode);
            $previous = new RuntimeException($reason, (int) $response->statusCode);
            throw UnableToReadFile::fromLocation($path, $reason, $previous);
        }

        return $response;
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
            throw UnableToDeleteFile::atLocation(
                $path,
                $error->message(),
                new \RuntimeException($error->message(), $error->code())
            );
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

                $operations = [];
                foreach (self::normalizeList($result['items'] ?? []) as $item) {
                    if (is_array($item) && isset($item['key']) && is_string($item['key'])) {
                        $operations[] = 'delete/'.\Qiniu\entry($this->bucket, $item['key']);
                    }
                }

                foreach (array_chunk($operations, 1000) as $chunk) {
                    [$batchResult, $batchError] = $this->bucketManager()->batch($chunk);
                    if ($batchError instanceof Error) {
                        throw UnableToDeleteDirectory::atLocation($path, $batchError->message());
                    }

                    foreach (self::normalizeList($batchResult) as $entry) {
                        if (is_array($entry) && isset($entry['code']) && (int) $entry['code'] !== 200) {
                            throw UnableToDeleteDirectory::atLocation(
                                $path,
                                is_string($entry['desc'] ?? null) ? $entry['desc'] : '批量删除失败'
                            );
                        }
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

            [, $error] = $this->uploadManager()->put(
                $token,
                $key,
                $body,
                null,
                self::resolveMimeType($config),
                $key
            );
        } catch (Throwable $exception) {
            throw UnableToWriteFile::atLocation($path, $exception->getMessage(), $exception);
        }

        if ($error instanceof Error) {
            throw UnableToWriteFile::atLocation($path, $error->message());
        }
    }

    /** 可寻址的大流直接交由 SDK 分片读取，避免先落盘到临时文件造成双重 IO
     * @param resource $contents
     */
    private function uploadStreamDirect(string $path, $contents, int $size, Config $config): void
    {
        $key = $this->prefixedPath($path);

        try {
            $token = $this->auth()->uploadToken($this->bucket, $key, $this->tokenExpires);
            $uploader = new ResumeUploader(
                $token,
                $key,
                $contents,
                $size,
                [],
                self::resolveMimeType($config),
                self::buildQiniuConfig()
            );
            [, $error] = $uploader->upload($key);
        } catch (Throwable $exception) {
            throw UnableToWriteFile::atLocation($path, $exception->getMessage(), $exception);
        }

        if ($error instanceof Error) {
            throw UnableToWriteFile::atLocation($path, $error->message());
        }
    }

    private function uploadFile(string $path, string $filePath, Config $config): void
    {
        $key = $this->prefixedPath($path);

        try {
            $token = $this->auth()->uploadToken($this->bucket, $key, $this->tokenExpires);

            // SDK 的 PHPDoc 将 $mime 误标为 boolean 且返回值误标为关联数组，实际返回 [ret, error]
            $response = $this->uploadManager()->putFile(
                $token,
                $key,
                $filePath,
                null,
                /** @phpstan-ignore argument.type */
                self::resolveMimeType($config)
            );
            /** @var array{0: array<string, mixed>|null, 1: Error|null} $response */
            $error = $response[1] ?? null;
        } catch (Throwable $exception) {
            throw UnableToWriteFile::atLocation($path, $exception->getMessage(), $exception);
        }

        if ($error instanceof Error) {
            throw UnableToWriteFile::atLocation($path, $error->message());
        }
    }

    #[\Override]
    public function metadata(string $path): FileAttributes
    {
        return $this->fetchMetadata($path);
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

}
