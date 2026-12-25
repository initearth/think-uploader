<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\Storage;

use DateTimeImmutable;
use Initearth\ThinkUploader\exception\UploadException;
use League\Flysystem\Config;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\UrlGeneration\TemporaryUrlGenerator;
use League\Flysystem\WhitespacePathNormalizer;
use think\filesystem\Driver as ThinkDriver;

/**
 * 远程存储驱动公共基类：继承官方 Driver，补充可选依赖检测、路径规范化与统一 URL 解析。
 */
abstract class Adapter extends ThinkDriver
{
    public const string DRIVER = '';

    public const string PACKAGE = '';

    /** 未配置 url 时是否默认生成临时签名 URL */
    protected bool $defaultSigned = false;

    protected ?FilesystemAdapter $adapter = null;

    #[\Override]
    protected function createFilesystem(FilesystemAdapter $adapter): Filesystem
    {
        $this->adapter = $adapter;

        return parent::createFilesystem($adapter);
    }

    public function objectAdapter(): ?FilesystemAdapter
    {
        return $this->adapter;
    }

    protected function requireAdapter(string $class): void
    {
        if (!class_exists($class)) {
            throw UploadException::missingDriverPackage(static::DRIVER, static::PACKAGE);
        }
    }

    protected function normalizePath(string $path): string
    {
        return (new WhitespacePathNormalizer())->normalizePath($path);
    }

    #[\Override]
    public function url(string $path): string
    {
        $path = $this->normalizePath($path);

        if (isset($this->config['url']) && is_string($this->config['url']) && $this->config['url'] !== '') {
            return $this->concatPathToUrl($this->config['url'], $path);
        }

        $signed = (bool) ($this->config['signed'] ?? $this->defaultSigned);
        if ($signed && $this->adapter !== null) {
            $expiresAt = (new DateTimeImmutable())->modify('+'.max(1, (int) ($this->config['expire'] ?? 1800)).' seconds');

            if ($this->adapter instanceof TemporaryUrlGenerator) {
                return $this->adapter->temporaryUrl($path, $expiresAt, new Config());
            }

            if (method_exists($this->adapter, 'getTemporaryUrl')) {
                return (string) $this->adapter->getTemporaryUrl($path, $expiresAt);
            }
        }

        if ($this->adapter !== null && method_exists($this->adapter, 'getUrl')) {
            return (string) $this->adapter->getUrl($path);
        }

        return parent::url($path);
    }
}
