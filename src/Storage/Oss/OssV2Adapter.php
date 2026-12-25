<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\Storage\Oss;

use AlibabaCloud\Oss\V2\Client;
use AlibabaCloud\Oss\V2\Config as SdkConfig;
use AlibabaCloud\Oss\V2\Credentials\StaticCredentialsProvider;
use AlibabaCloud\Oss\V2\Exception\OperationException;
use AlibabaCloud\Oss\V2\Exception\ServiceException;
use AlibabaCloud\Oss\V2\Models;
use AlibabaCloud\Oss\V2\Utils;
use DateTime;
use DateTimeInterface;
use Initearth\ThinkUploader\Storage\MetadataProvider;
use Initearth\ThinkUploader\Storage\ObjectStorageAdapter;
use InvalidArgumentException;
use League\Flysystem\Config;
use League\Flysystem\DirectoryAttributes;
use League\Flysystem\FileAttributes;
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
use League\Flysystem\Visibility;
use Psr\Http\Message\StreamInterface;
use Throwable;

/**
 * 基于 alibabacloud/oss-v2 原生 SDK 的 Flysystem 适配器。
 */
final class OssV2Adapter extends ObjectStorageAdapter implements MetadataProvider
{
    private readonly string $bucket;

    private readonly string $region;

    private readonly Client $client;

    /** @var array<string, mixed> */
    private readonly array $config;

    /** @param array<string, mixed> $config */
    public function __construct(array $config, ?Client $client = null)
    {
        $this->config = self::normalizeConfig($config);
        $this->bucket = (string) $this->config['bucket'];
        $this->region = (string) $this->config['region'];
        $this->initObjectStorage($this->config);
        $this->client = $client ?? new Client(self::buildSdkConfig($this->config));
    }

    #[\Override]
    public function fileExists(string $path): bool
    {
        try {
            $this->client->headObject(new Models\HeadObjectRequest($this->bucket, $this->prefixedPath($path)));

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
        $directoryKey = $this->prefixer->prefixDirectoryPath($path);

        try {
            $this->client->headObject(new Models\HeadObjectRequest($this->bucket, rtrim($directoryKey, '/')));

            return true;
        } catch (Throwable $exception) {
            if (! $this->isNotFound($exception)) {
                throw UnableToCheckDirectoryExistence::forLocation($path, $exception);
            }
        }

        try {
            $request = new Models\ListObjectsV2Request($this->bucket);
            $request->prefix = $directoryKey;
            $request->delimiter = '/';
            $request->maxKeys = 1;

            $result = $this->client->listObjectsV2($request);

            return ! empty($result->contents) || ! empty($result->commonPrefixes);
        } catch (Throwable $exception) {
            throw UnableToCheckDirectoryExistence::forLocation($path, $exception);
        }
    }

    #[\Override]
    public function write(string $path, string $contents, Config $config): void
    {
        $this->putObject($path, Utils::streamFor($contents), $config);
    }

    #[\Override]
    public function writeStream(string $path, $contents, Config $config): void
    {
        $this->putObject($path, Utils::streamFor($contents), $config);
    }

    #[\Override]
    public function read(string $path): string
    {
        $result = $this->getObject($path);

        return $result->body === null ? '' : (string) $result->body;
    }

    #[\Override]
    public function readStream(string $path)
    {
        $request = new Models\GetObjectRequest($this->bucket, $this->prefixedPath($path));

        try {
            $result = $this->client->getObject($request, ['request_options' => ['stream' => true]]);
        } catch (Throwable $exception) {
            throw UnableToReadFile::fromLocation($path, $exception->getMessage(), $exception);
        }

        if ($result->body === null) {
            $stream = fopen('php://memory', 'r+');
            if (! is_resource($stream)) {
                throw UnableToReadFile::fromLocation($path, 'Could not create empty memory stream.');
            }

            return $stream;
        }

        $stream = $result->body->detach();

        if (! is_resource($stream)) {
            throw UnableToReadFile::fromLocation($path, 'Could not detach response stream.');
        }

        return $stream;
    }

    #[\Override]
    public function delete(string $path): void
    {
        try {
            $this->client->deleteObject(new Models\DeleteObjectRequest($this->bucket, $this->prefixedPath($path)));
        } catch (Throwable $exception) {
            throw UnableToDeleteFile::atLocation($path, $exception->getMessage(), $exception);
        }
    }

    #[\Override]
    public function deleteDirectory(string $path): void
    {
        try {
            $batch = [];
            foreach ($this->listAllObjects($this->prefixer->prefixDirectoryPath($path)) as $key) {
                $batch[] = new Models\DeleteObject($key);

                if (count($batch) >= 1000) {
                    $this->client->deleteMultipleObjects(new Models\DeleteMultipleObjectsRequest(
                        $this->bucket,
                        $batch,
                        null,
                        false
                    ));
                    $batch = [];
                }
            }

            if ($batch !== []) {
                $this->client->deleteMultipleObjects(new Models\DeleteMultipleObjectsRequest(
                    $this->bucket,
                    $batch,
                    null,
                    false
                ));
            }
        } catch (Throwable $exception) {
            throw UnableToDeleteDirectory::atLocation($path, $exception->getMessage(), $exception);
        }
    }

    #[\Override]
    public function createDirectory(string $path, Config $config): void
    {
        $this->putObject(rtrim($path, '/').'/', Utils::streamFor(''), $config);
    }

    #[\Override]
    public function setVisibility(string $path, string $visibility): void
    {
        try {
            $this->client->putObjectAcl(new Models\PutObjectAclRequest(
                $this->bucket,
                $this->prefixedPath($path),
                $this->normalizeVisibility($visibility)
            ));
        } catch (Throwable $exception) {
            throw UnableToSetVisibility::atLocation($path, $exception->getMessage(), $exception);
        }
    }

    #[\Override]
    public function visibility(string $path): FileAttributes
    {
        try {
            $result = $this->client->getObjectAcl(new Models\GetObjectAclRequest($this->bucket, $this->prefixedPath($path)));
        } catch (Throwable $exception) {
            throw UnableToRetrieveMetadata::visibility($path, $exception->getMessage(), $exception);
        }

        return new FileAttributes($path, null, $this->denormalizeVisibility($result->accessControlList?->grant));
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
        $listPrefix = $path === '' ? $this->prefixer->prefixPath('') : $this->prefixer->prefixDirectoryPath($path);
        $continuationToken = null;

        try {
            do {
                $request = new Models\ListObjectsV2Request($this->bucket);
                $request->prefix = $listPrefix;
                $request->continuationToken = $continuationToken;
                $request->maxKeys = 1000;

                if (! $deep) {
                    $request->delimiter = '/';
                }

                $result = $this->client->listObjectsV2($request);

                foreach ($result->commonPrefixes ?? [] as $commonPrefix) {
                    if ($commonPrefix->prefix !== null) {
                        yield new DirectoryAttributes($this->prefixer->stripDirectoryPrefix($commonPrefix->prefix));
                    }
                }

                foreach ($result->contents ?? [] as $object) {
                    if ($object->key !== null && ! str_ends_with($object->key, '/')) {
                        yield new FileAttributes(
                            $this->prefixer->stripPrefix($object->key),
                            $object->size ?? null,
                            null,
                            $object->lastModified?->getTimestamp()
                        );
                    }
                }

                $continuationToken = ($result->isTruncated ?? false) ? $result->nextContinuationToken : null;
            } while ($continuationToken !== null);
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
            $request = new Models\CopyObjectRequest($this->bucket, $this->prefixedPath($destination));
            $request->sourceBucket = $this->bucket;
            $request->sourceKey = $this->prefixedPath($source);

            $visibility = $config->get('visibility');
            if (is_string($visibility) && $visibility !== '') {
                $request->acl = $this->normalizeVisibility($visibility);
            }

            $this->client->copyObject($request);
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
        try {
            $request = new Models\GetObjectRequest($this->bucket, $this->prefixedPath($path));
            // SDK 只识别 DateTime，DateTimeImmutable 会被静默忽略并回退默认 15 分钟
            $expiration = $expiresAt instanceof DateTime ? $expiresAt : DateTime::createFromInterface($expiresAt);
            $result = $this->client->presign($request, ['expiration' => $expiration]);

            if (! is_string($result->url) || $result->url === '') {
                throw new UnableToGenerateTemporaryUrl('OSS presign did not return a URL.', $path);
            }

            return $result->url;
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
        return $this->bucket;
    }

    private function putObject(string $path, StreamInterface $body, Config $config): void
    {
        try {
            $request = new Models\PutObjectRequest($this->bucket, $this->prefixedPath($path));
            $request->body = $body;

            $visibility = $config->get('visibility');
            if (is_string($visibility) && $visibility !== '') {
                $request->acl = $this->normalizeVisibility($visibility);
            }

            $mimetype = $config->get('mimetype') ?? $config->get('Content-Type');
            if (is_string($mimetype) && $mimetype !== '') {
                $request->contentType = $mimetype;
            }

            $metadata = $config->get('metadata');
            if (is_array($metadata)) {
                $request->metadata = $metadata;
            }

            $options = $config->get('options');
            $this->client->putObject($request, is_array($options) ? $options : []);
        } catch (Throwable $exception) {
            throw UnableToWriteFile::atLocation($path, $exception->getMessage(), $exception);
        }
    }

    private function getObject(string $path): Models\GetObjectResult
    {
        try {
            return $this->client->getObject(new Models\GetObjectRequest($this->bucket, $this->prefixedPath($path)));
        } catch (Throwable $exception) {
            throw UnableToReadFile::fromLocation($path, $exception->getMessage(), $exception);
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
            $result = $this->client->headObject(new Models\HeadObjectRequest($this->bucket, $this->prefixedPath($path)));
        } catch (Throwable $exception) {
            throw UnableToRetrieveMetadata::create($path, 'metadata', $exception->getMessage(), $exception);
        }

        return new FileAttributes(
            $path,
            $result->contentLength ?? null,
            null,
            $result->lastModified?->getTimestamp(),
            $result->contentType ?? null
        );
    }

    /** @return iterable<string> */
    private function listAllObjects(string $directoryPrefix): iterable
    {
        $continuationToken = null;

        do {
            $request = new Models\ListObjectsV2Request($this->bucket);
            $request->prefix = $directoryPrefix;
            $request->continuationToken = $continuationToken;
            $request->maxKeys = 1000;

            $result = $this->client->listObjectsV2($request);

            foreach ($result->contents ?? [] as $object) {
                if (is_string($object->key)) {
                    yield $object->key;
                }
            }

            $continuationToken = ($result->isTruncated ?? false) ? $result->nextContinuationToken : null;
        } while ($continuationToken !== null);
    }

    private function buildPublicUrl(string $path): string
    {
        $key = self::encodeKey($this->prefixedPath($path));
        $schema = $this->scheme;

        $domain = $this->publicDomain();
        if ($domain !== null) {
            return $this->concatDomainUrl($domain, $key);
        }

        $host = $this->endpointHost();

        if ((bool) $this->config['cname']) {
            return sprintf('%s://%s/%s', $schema, $host, $key);
        }

        if ((bool) $this->config['use_path_style']) {
            return sprintf('%s://%s/%s/%s', $schema, $host, rawurlencode($this->bucket), $key);
        }

        return sprintf('%s://%s.%s/%s', $schema, rawurlencode($this->bucket), $host, $key);
    }

    private function publicDomain(): ?string
    {
        foreach (['domain', 'cdn_domain'] as $key) {
            $value = $this->config[$key] ?? null;
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    private function endpointHost(): string
    {
        $endpoint = $this->config['endpoint'] ?? null;
        if (is_string($endpoint) && $endpoint !== '') {
            return preg_replace('#^https?://#i', '', rtrim($endpoint, '/')) ?? $endpoint;
        }

        $suffix = ((bool) $this->config['internal']) ? '-internal' : '';

        return sprintf('oss-%s%s.aliyuncs.com', $this->region, $suffix);
    }

    private function normalizeVisibility(string $visibility): string
    {
        return match ($visibility) {
            Visibility::PUBLIC => Models\ObjectACLType::PUBLIC_READ,
            Visibility::PRIVATE => Models\ObjectACLType::PRIVATE,
            default => Models\ObjectACLType::DEFAULT,
        };
    }

    private function denormalizeVisibility(?string $acl): string
    {
        return match ($acl) {
            Models\ObjectACLType::PUBLIC_READ, Models\ObjectACLType::PUBLIC_READ_WRITE => Visibility::PUBLIC,
            default => Visibility::PRIVATE,
        };
    }

    private function isNotFound(Throwable $exception): bool
    {
        $serviceException = $this->serviceException($exception);

        if ($serviceException === null) {
            return false;
        }

        return in_array($serviceException->getErrorCode(), ['NoSuchKey', 'Not Found'], true)
            || $serviceException->getStatusCode() === 404;
    }

    private function serviceException(Throwable $exception): ?ServiceException
    {
        if ($exception instanceof ServiceException) {
            return $exception;
        }

        if ($exception instanceof OperationException && $exception->getPrevious() instanceof ServiceException) {
            return $exception->getPrevious();
        }

        $previous = $exception->getPrevious();

        return $previous instanceof ServiceException ? $previous : null;
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private static function normalizeConfig(array $config): array
    {
        $ssl = $config['ssl'] ?? null;
        $config += [
            'region' => 'cn-hangzhou',
            'endpoint' => null,
            'internal' => false,
            'security_token' => null,
            'cname' => false,
            'domain' => null,
            'cdn_domain' => null,
            'schema' => 'https',
            'ssl' => true,
            'prefix' => '',
            'use_path_style' => false,
            'signature_version' => null,
            'connect_timeout' => null,
            'read_write_timeout' => null,
        ];

        foreach ([
            'access_key' => 'access_key_id',
            'secret_key' => 'access_key_secret',
            'root' => 'prefix',
            'cdn_domain' => 'domain',
            'is_cname' => 'cname',
            'isCName' => 'cname',
            'use_internal_endpoint' => 'internal',
        ] as $alias => $target) {
            if (! empty($config[$alias]) && empty($config[$target])) {
                $config[$target] = $config[$alias];
            }
        }

        if ($ssl !== null) {
            $config['schema'] = $ssl ? 'https' : 'http';
        }

        foreach (['access_key_id', 'access_key_secret', 'bucket', 'region'] as $key) {
            if (empty($config[$key])) {
                throw new InvalidArgumentException(sprintf('Missing required OSS config value: %s', $key));
            }
        }

        return $config;
    }

    /** @param array<string, mixed> $config */
    private static function buildSdkConfig(array $config): SdkConfig
    {
        $sdkConfig = new SdkConfig();
        $sdkConfig->setRegion((string) $config['region']);
        $sdkConfig->setCredentialsProvider(new StaticCredentialsProvider(
            (string) $config['access_key_id'],
            (string) $config['access_key_secret'],
            $config['security_token'] !== null ? (string) $config['security_token'] : null
        ));

        if (is_string($config['endpoint']) && $config['endpoint'] !== '') {
            $sdkConfig->setEndpoint(preg_replace('#^https?://#i', '', rtrim($config['endpoint'], '/')) ?? $config['endpoint']);
        }

        if (is_string($config['signature_version']) && $config['signature_version'] !== '') {
            $sdkConfig->setSignatureVersion($config['signature_version']);
        }

        $sdkConfig->setDisableSSL(self::schemaFromConfig($config) === 'http');
        $sdkConfig->setUseCname((bool) $config['cname']);
        $sdkConfig->setUsePathStyle((bool) $config['use_path_style']);
        $sdkConfig->setUseInternalEndpoint((bool) $config['internal']);

        if ($config['connect_timeout'] !== null) {
            $sdkConfig->setConnectTimeout((float) $config['connect_timeout']);
        }

        if ($config['read_write_timeout'] !== null) {
            $sdkConfig->setReadwriteTimeout((float) $config['read_write_timeout']);
        }

        return $sdkConfig;
    }

    /** @param array<string, mixed> $config */
    private static function schemaFromConfig(array $config): string
    {
        $schema = (string) $config['schema'];

        return in_array($schema, ['http', 'https'], true) ? $schema : 'https';
    }
}
