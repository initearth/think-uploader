<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\driver;

use Initearth\ThinkUploader\Driver;
use League\Flysystem\FilesystemAdapter;
use yzh52521\Flysystem\Oss\OssAdapter;

class Aliyun extends Driver
{
    protected function createAdapter(): FilesystemAdapter
    {
        $this->requirePackage('aliyun', 'yzh52521/flysystem-oss', OssAdapter::class);

        $this->config['isCName'] ??= false;

        return new OssAdapter($this->config);
    }
}
