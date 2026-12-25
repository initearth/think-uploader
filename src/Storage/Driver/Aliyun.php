<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\Storage\Driver;

use AlibabaCloud\Oss\V2\Client;
use Initearth\ThinkUploader\Storage\Adapter;
use Initearth\ThinkUploader\Storage\Oss\OssV2Adapter;
use League\Flysystem\FilesystemAdapter;

/** 阿里云 OSS 驱动（直接基于 alibabacloud/oss-v2 官方 SDK） */
class Aliyun extends Adapter
{
    public const string DRIVER = 'aliyun';

    public const string PACKAGE = 'alibabacloud/oss-v2';

    protected function createAdapter(): FilesystemAdapter
    {
        $this->requireAdapter(Client::class);

        return new OssV2Adapter($this->config);
    }
}
