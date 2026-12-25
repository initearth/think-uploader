<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\filesystem\driver;

use Initearth\ThinkUploader\filesystem\Driver;
use League\Flysystem\FilesystemAdapter;
use yzh52521\Flysystem\Oss\OssAdapter;

/** 阿里云 OSS 驱动（依赖 yzh52521/flysystem-oss） */
class Aliyun extends Driver
{
    public const string DRIVER = 'aliyun';

    public const string PACKAGE = 'yzh52521/flysystem-oss';

    protected function createAdapter(): FilesystemAdapter
    {
        $this->requireAdapter(OssAdapter::class);

        $this->config['isCName'] ??= false;

        return new OssAdapter($this->config);
    }
}
