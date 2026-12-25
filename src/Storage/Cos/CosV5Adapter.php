<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\Storage\Cos;

use DateTimeInterface;
use GuzzleHttp\Command\ResultInterface;
use GuzzleHttp\Psr7\Utils;
use InvalidArgumentException;
use League\Flysystem\Config;
use League\Flysystem\DirectoryAttributes;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\PathPrefixer;
use League\Flysystem\UnableToCheckDirectoryExistence;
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
use League\Flysystem\Visibility;
use Psr\Http\Message\StreamInterface;
use Qcloud\Cos\Client;
use Throwable;

/**
 * 基于 qcloud/cos-sdk-v5 官方 SDK 的 Flysystem 适配器。
 */
final class CosV5Adapter implements FilesystemAdapter, PublicUrlGenerator, TemporaryUrlGenerator
{
    private readonly string $bucket;

    private readonly string $region;

    private readonly string $scheme;

    private readonly PathPrefixer $prefixer;

    private readonly Client $client;

    /** @var array<string, mixed> */
    private readonly array $config;

    /** @param array<string, mixed> $config */
    public function __construct(array $config, ?Client $client = null)
    {
        $this->config = self::normalizeConfig($config);
        $this->bucket = (string) $this->config['bucket'];
        $this->region = (string) $this->config['region'];
        $this->scheme = (string) $this->config['scheme'];
        $this->prefixer = new PathPrefixer((string) $this->config['prefix']);
        $this->client = $client ?? new Client(self::buildSdkConfig($this->config));
    }

    #[\Override]
    public function fileExists(string $path): bool
    {
        try {
            $this->call('HeadObject', ['Key' => $this->prefixedPath($path)]);

            return true;
        } catch (Throwable $exception) {
            if ($this->isNotFound($exception)) {
                return false;
            }

            throw UnableToCheckFileExistence::forLocation($path, $exception);
        }
    }

    #[\Override]
    public function directoryExists(string $path): bool
    {
        $prefix = $this->prefixer->prefixDirectoryPath($path);

        try {
            $this->call('HeadObject', ['Key' => rtrim($prefix, '/')]);

            return true;
        } catch (Throwable $exception) {
            if (! $this->isNotFound($exception)) {
                throw UnableToCheckDirectoryExistence::forLocation($path, $exception);
            }
        }

        try {
            $result = $this->call('ListObjects', [
                'Prefix' => $prefix,
                'Delimiter' => '/',
                'MaxKeys' => 1,
            ]);

            return ! empty($result['Contents']) || ! empty($result['CommonPrefixes']);
        } catch (Throwable $exception) {
            throw UnableToCheckDirectoryExistence::forLocation($path, $exception);
        }
    }

    #[\Override]
    public function write(string $path, string $contents, Config $config): void
    {
        $this->putObject($path, $contents, $config);
    }

    #[\Override]
    public function writeStream(string $path, $contents, Config $config): void
    {
        $this->putObject($path, Utils::streamFor($contents), $config);
    }

    #[\Override]
    public function read(string $path): string
    {
        try {
            $result = $this->call('GetObject', ['Key' => $this->prefixedPath($path)]);
        } catch (Throwable $exception) {
            throw UnableToReadFile::fromLocation($path, $exception->getMessage(), $exception);
        }

        $body = $result['Body'] ?? null;

        return $body === null ? '' : (string) $body;
    }

    #[\Override]
    public function readStream(string $path)
    {
        try {
            $result = $this->call('GetObject', ['Key' => $this->prefixedPath($path)]);
        } catch (Throwable $exception) {
            throw UnableToReadFile::fromLocation($path, $exception->getMessage(), $exception);
        }

        $body = $result['Body'] ?? null;

        if ($body === null) {
            $stream = fopen('php://memory', 'r+');
            if (! is_resource($stream)) {
                throw UnableToReadFile::fromLocation($path, 'Could not create empty memory stream.');
            }

            return $stream;
        }

        if (is_resource($body)) {
            return $body;
        }

        if (is_object($body) && method_exists($body, 'detach')) {
            $stream = $body->detach();
            if (is_resource($stream)) {
                return $stream;
            }
        }

        $stream = fopen('php://temp', 'r+');
        if (! is_resource($stream)) {
            throw UnableToReadFile::fromLocation($path, 'Could not create temporary stream.');
        }
        fwrite($stream, (string) $body);
        rewind($stream);

        return $stream;
    }

    #[\Override]
    public function delete(string $path): void
    {
        try {
            $this->call('DeleteObject', ['Key' => $this->prefixedPath($path)]);
        } catch (Throwable $exception) {
            throw UnableToDeleteFile::atLocation($path, $exception->getMessage(), $exception);
        }
    }

    #[\Override]
    public function deleteDirectory(string $path): void
    {
        try {
            foreach ($this->listObjectKeys($this->prefixer->prefixDirectoryPath($path)) as $keys) {
                if ($keys === []) {
                    continue;
                }

                $this->call('DeleteObjects', [
                    'Objects' => array_map(static fn (string $key): array => ['Key' => $key], $keys),
                    'Quiet' => true,
                ]);
            }
        } catch (Throwable $exception) {
            throw UnableToDeleteDirectory::atLocation($path, $exception->getMessage(), $exception);
        }
    }

    #[\Override]
    public function createDirectory(string $path, Config $config): void
    {
        $this->putObject(rtrim($path, '/').'/', '', $config);
    }

    #[\Override]
    public function setVisibility(string $path, string $visibility): void
    {
        try {
            $this->call('PutObjectAcl', [
                'Key' => $this->prefixedPath($path),
                'ACL' => $this->normalizeVisibility($visibility),
            ]);
        } catch (Throwable $exception) {
            throw UnableToSetVisibility::atLocation($path, $exception->getMessage(), $exception);
        }
    }

    #[\Override]
    public function visibility(string $path): FileAttributes
    {
        try {
            $result = $this->call('GetObjectAcl', ['Key' => $this->prefixedPath($path)]);
        } catch (Throwable $exception) {
            throw UnableToRetrieveMetadata::visibility($path, $exception->getMessage(), $exception);
        }

        $grants = $result['AccessControlList']['Grant'] ?? [];
        if (isset($grants['Grantee'])) {
            $grants = [$grants];
        }

        foreach (is_array($grants) ? $grants : [] as $grant) {
            if (! is_array($grant)) {
                continue;
            }

            $permission = $grant['Permission'] ?? null;
            $uri = $grant['Grantee']['URI'] ?? null;

            if (in_array($permission, ['READ', 'FULL_CONTROL'], true)
                && is_string($uri)
                && str_contains($uri, 'global/AllUsers')) {
                return new FileAttributes($path, null, Visibility::PUBLIC);
            }
        }

        return new FileAttributes($path, null, Visibility::PRIVATE);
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

        try {
            $marker = null;
            do {
                $args = [
                    'Prefix' => $prefix,
                    'MaxKeys' => 1000,
                ];
                if (! $deep) {
                    $args['Delimiter'] = '/';
                }
                if ($marker !== null) {
                    $args['Marker'] = $marker;
                }

                $result = $this->call('ListObjects', $args);

                foreach (self::normalizeList($result['CommonPrefixes'] ?? []) as $commonPrefix) {
                    if (is_array($commonPrefix) && isset($commonPrefix['Prefix']) && is_string($commonPrefix['Prefix'])) {
                        yield new DirectoryAttributes($this->prefixer->stripDirectoryPrefix($commonPrefix['Prefix']));
                    }
                }

                foreach (self::normalizeList($result['Contents'] ?? []) as $object) {
                    if (! is_array($object) || ! isset($object['Key']) || ! is_string($object['Key'])) {
                        continue;
                    }
                    if (str_ends_with($object['Key'], '/')) {
                        continue;
                    }

                    $lastModified = isset($object['LastModified']) && is_string($object['LastModified'])
                        ? strtotime($object['LastModified'])
                        : false;

                    yield new FileAttributes(
                        $this->prefixer->stripPrefix($object['Key']),
                        isset($object['Size']) ? (int) $object['Size'] : null,
                        null,
                        $lastModified === false ? null : $lastModified
                    );
                }

                $marker = ! empty($result['IsTruncated']) && isset($result['NextMarker']) && is_string($result['NextMarker'])
                    ? $result['NextMarker']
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
            $this->copy($source, $destination, $config);
            $this->delete($source);
        } catch (Throwable $exception) {
            throw UnableToMoveFile::fromLocationTo($source, $destination, $exception);
        }
    }

    #[\Override]
    public function copy(string $source, string $destination, Config $config): void
    {
        try {
            $this->call('CopyObject', [
                'Key' => $this->prefixedPath($destination),
                'CopySource' => $this->fullBucket().'.cos.'.$this->region.'.myqcloud.com/'.$this->encodeKey($this->prefixedPath($source)),
                'ACL' => is_string($config->get('visibility')) ? $this->normalizeVisibility((string) $config->get('visibility')) : null,
            ]);
        } catch (Throwable $exception) {
            throw UnableToCopyFile::fromLocationTo($source, $destination, $exception);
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
            return $this->buildPublicUrl($path);
        } catch (Throwable $exception) {
            throw UnableToGeneratePublicUrl::dueToError($path, $exception);
        }
    }

    #[\Override]
    public function temporaryUrl(string $path, DateTimeInterface $expiresAt, Config $config): string
    {
        return $this->getTemporaryUrl($path, $expiresAt);
    }

    public function getTemporaryUrl(string $path, DateTimeInterface|int $expiration): string
    {
        try {
            $expires = $expiration instanceof DateTimeInterface ? (string) $expiration->getTimestamp() : (string) $expiration;

            return $this->client->getObjectUrl($this->fullBucket(), $this->prefixedPath($path), $expires);
        } catch (Throwable $exception) {
            throw UnableToGenerateTemporaryUrl::dueToError($path, $exception);
        }
    }

    public function client(): Client
    {
        return $this->client;
    }

    public function bucket(): string
    {
        return $this->fullBucket();
    }

    /**
     * @param  resource|string|StreamInterface  $body
     */
    private function putObject(string $path, $body, Config $config): void
    {
        try {
            $args = [
                'Key' => $this->prefixedPath($path),
                'Body' => $body,
            ];

            $visibility = $config->get('visibility');
            if (is_string($visibility) && $visibility !== '') {
                $args['ACL'] = $this->normalizeVisibility($visibility);
            }

            $mimetype = $config->get('mimetype') ?? $config->get('Content-Type');
            if (is_string($mimetype) && $mimetype !== '') {
                $args['ContentType'] = $mimetype;
            }

            $headers = $config->get('headers');
            if (is_array($headers)) {
                $args = array_merge($headers, $args);
            }

            $this->call('PutObject', $args);
        } catch (Throwable $exception) {
            throw UnableToWriteFile::atLocation($path, $exception->getMessage(), $exception);
        }
    }

    private function fetchMetadata(string $path): FileAttributes
    {
        try {
            $result = $this->call('HeadObject', ['Key' => $this->prefixedPath($path)]);
        } catch (Throwable $exception) {
            throw UnableToRetrieveMetadata::create($path, 'metadata', $exception->getMessage(), $exception);
        }

        $lastModified = isset($result['Last-Modified']) && is_string($result['Last-Modified'])
            ? strtotime($result['Last-Modified'])
            : false;

        return new FileAttributes(
            $path,
            isset($result['Content-Length']) ? (int) $result['Content-Length'] : null,
            null,
            $lastModified === false ? null : $lastModified,
            isset($result['Content-Type']) && is_string($result['Content-Type']) ? $result['Content-Type'] : null
        );
    }

    /** @return iterable<list<string>> */
    private function listObjectKeys(string $prefix): iterable
    {
        $marker = null;

        do {
            $args = ['Prefix' => $prefix, 'MaxKeys' => 1000];
            if ($marker !== null) {
                $args['Marker'] = $marker;
            }

            $result = $this->call('ListObjects', $args);
            $keys = [];

            foreach (self::normalizeList($result['Contents'] ?? []) as $object) {
                if (is_array($object) && isset($object['Key']) && is_string($object['Key'])) {
                    $keys[] = $object['Key'];
                }
            }

            if ($keys !== []) {
                yield $keys;
            }

            $marker = ! empty($result['IsTruncated']) && isset($result['NextMarker']) && is_string($result['NextMarker'])
                ? $result['NextMarker']
                : null;
        } while ($marker !== null);
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function call(string $operation, array $args): array
    {
        $result = $this->client->{$operation}(['Bucket' => $this->bucket] + $args);

        if ($result instanceof ResultInterface) {
            return $result->toArray();
        }

        return is_array($result) ? $result : [];
    }

    /** @return list<mixed> */
    private static function normalizeList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_is_list($value) ? $value : [$value];
    }

    private function prefixedPath(string $path): string
    {
        return $this->prefixer->prefixPath($path);
    }

    private function fullBucket(): string
    {
        $bucket = $this->bucket;
        $suffix = '-'.$this->config['app_id'];

        return str_ends_with($bucket, $suffix) ? $bucket : $bucket.$suffix;
    }

    private function buildPublicUrl(string $path): string
    {
        $key = $this->encodeKey($this->prefixedPath($path));
        $cdn = $this->config['cdn'] ?? null;

        if (is_string($cdn) && $cdn !== '') {
            $cdn = rtrim($cdn, '/');

            return str_starts_with($cdn, 'http://') || str_starts_with($cdn, 'https://')
                ? $cdn.'/'.$key
                : $this->scheme.'://'.$cdn.'/'.$key;
        }

        return sprintf('%s://%s.cos.%s.myqcloud.com/%s', $this->scheme, $this->fullBucket(), $this->region, $key);
    }

    private function encodeKey(string $key): string
    {
        $segments = array_map(
            rawurlencode(...),
            array_filter(explode('/', $key), static fn (string $segment): bool => $segment !== '')
        );

        return implode('/', $segments);
    }

    private function normalizeVisibility(string $visibility): string
    {
        return match ($visibility) {
            Visibility::PUBLIC => 'public-read',
            Visibility::PRIVATE => 'private',
            default => 'default',
        };
    }

    private function isNotFound(Throwable $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, '404') || str_contains($message, 'nosuchkey');
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private static function normalizeConfig(array $config): array
    {
        $config += [
            'region' => 'ap-guangzhou',
            'prefix' => '',
            'cdn' => '',
            'scheme' => 'https',
            'token' => null,
            'domain' => null,
            'endpoint' => null,
            'timeout' => null,
            'connect_timeout' => null,
            'proxy' => null,
            'retry' => null,
            'pathStyle' => false,
            'signHost' => true,
        ];

        foreach ([
            'secretId' => 'secret_id',
            'secretKey' => 'secret_key',
            'appId' => 'app_id',
            'root' => 'prefix',
            'use_https' => 'scheme',
        ] as $alias => $target) {
            if (! empty($config[$alias]) && empty($config[$target])) {
                $config[$target] = $config[$alias];
            }
        }

        if (array_key_exists('use_https', $config)) {
            $config['scheme'] = $config['use_https'] ? 'https' : 'http';
        }

        foreach (['secret_id', 'secret_key', 'bucket', 'app_id'] as $key) {
            if (empty($config[$key])) {
                throw new InvalidArgumentException(sprintf('Missing required COS config value: %s', $key));
            }
        }

        if (! in_array($config['scheme'], ['http', 'https'], true)) {
            $config['scheme'] = 'https';
        }

        return $config;
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private static function buildSdkConfig(array $config): array
    {
        $sdkConfig = [
            'region' => (string) $config['region'],
            'scheme' => (string) $config['scheme'],
            'credentials' => [
                'appId' => (string) $config['app_id'],
                'secretId' => (string) $config['secret_id'],
                'secretKey' => (string) $config['secret_key'],
                'token' => $config['token'] !== null ? (string) $config['token'] : null,
                'anonymous' => false,
            ],
        ];

        foreach (['domain', 'endpoint', 'timeout', 'connect_timeout', 'proxy', 'retry', 'pathStyle', 'signHost'] as $key) {
            if ($config[$key] !== null) {
                $sdkConfig[$key] = $config[$key];
            }
        }

        return $sdkConfig;
    }
}
