<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\Storage\Driver;

use Initearth\ThinkUploader\Storage\Adapter;
use League\Flysystem\FilesystemAdapter;
use Overtrue\Flysystem\Oss\OssAdapter;

/** 阿里云 OSS 驱动（依赖 overtrue/flysystem-oss） */
class Aliyun extends Adapter
{
    public const string DRIVER = 'aliyun';

    public const string PACKAGE = 'overtrue/flysystem-oss';

    protected function createAdapter(): FilesystemAdapter
    {
        $this->requireAdapter(OssAdapter::class);

        if (!empty($this->config['isCName']) && !isset($this->config['cname'])) {
            $this->config['cname'] = (bool) $this->config['isCName'];
        }

        return new OssAdapter($this->config);
    }
}
