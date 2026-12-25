<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\filesystem;

use Initearth\ThinkUploader\exception\UploadException;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemAdapter;
use think\filesystem\Driver as ThinkDriver;

/**
 * 远程存储驱动公共基类：继承官方 Driver，补充可选依赖检测与 URL 解析。
 */
abstract class Driver extends ThinkDriver
{
    public const string DRIVER = '';

    public const string PACKAGE = '';

    protected ?FilesystemAdapter $adapter = null;

    #[\Override]
    protected function createFilesystem(FilesystemAdapter $adapter): Filesystem
    {
        $this->adapter = $adapter;

        return parent::createFilesystem($adapter);
    }

    protected function requireAdapter(string $class): void
    {
        if (!class_exists($class)) {
            throw UploadException::missingDriverPackage(static::DRIVER, static::PACKAGE);
        }
    }

    #[\Override]
    public function url(string $path): string
    {
        if (isset($this->config['url']) && is_string($this->config['url']) && $this->config['url'] !== '') {
            return $this->concatPathToUrl($this->config['url'], $path);
        }

        if ($this->adapter !== null && method_exists($this->adapter, 'getUrl')) {
            return (string) $this->adapter->getUrl($path);
        }

        return parent::url($path);
    }
}
