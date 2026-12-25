<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\Storage;

use League\Flysystem\Config;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\PathPrefixer;
use League\Flysystem\UrlGeneration\PublicUrlGenerator;
use League\Flysystem\UrlGeneration\TemporaryUrlGenerator;

/** 对象存储 Flysystem 适配器的公共工具：路径前缀、key 编码、列举归一化与 URL 拼接。 */
abstract class ObjectStorageAdapter implements FilesystemAdapter, PublicUrlGenerator, TemporaryUrlGenerator
{
    protected PathPrefixer $prefixer;

    protected string $scheme = 'https';

    /** @param array<string, mixed> $config */
    protected function initObjectStorage(array $config): void
    {
        $prefix = $config['prefix'] ?? $config['root'] ?? '';
        $this->prefixer = new PathPrefixer(is_string($prefix) ? $prefix : '');
        $this->scheme = self::resolveScheme($config);
    }

    protected function prefixedPath(string $path): string
    {
        return $this->prefixer->prefixPath($path);
    }

    protected static function encodeKey(string $key): string
    {
        $segments = array_map(
            rawurlencode(...),
            array_filter(explode('/', $key), static fn (string $segment): bool => $segment !== '')
        );

        return implode('/', $segments);
    }

    /** @return list<mixed> */
    protected static function normalizeList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        return array_is_list($value) ? $value : [$value];
    }

    /** @param array<string, mixed> $config */
    protected static function resolveScheme(array $config): string
    {
        if (array_key_exists('use_https', $config)) {
            return $config['use_https'] ? 'https' : 'http';
        }

        $scheme = strtolower((string) ($config['scheme'] ?? 'https'));

        return in_array($scheme, ['http', 'https'], true) ? $scheme : 'https';
    }

    protected static function resolveMimeType(Config $config): string
    {
        $mime = $config->get('mimetype') ?? $config->get('mime') ?? 'application/octet-stream';

        return is_string($mime) && $mime !== '' ? $mime : 'application/octet-stream';
    }

    protected function concatDomainUrl(string $domain, string $key): string
    {
        $domain = rtrim($domain, '/');

        return str_starts_with($domain, 'http://') || str_starts_with($domain, 'https://')
            ? $domain.'/'.$key
            : $this->scheme.'://'.$domain.'/'.$key;
    }
}
