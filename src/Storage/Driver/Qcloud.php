<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\Storage\Driver;

use Initearth\ThinkUploader\Storage\Adapter;
use Initearth\ThinkUploader\Storage\Cos\CosV5Adapter;
use League\Flysystem\FilesystemAdapter;
use Qcloud\Cos\Client;

/** 腾讯云 COS 驱动（直接基于 qcloud/cos-sdk-v5 官方 SDK） */
class Qcloud extends Adapter
{
    public const string DRIVER = 'qcloud';

    public const string PACKAGE = 'qcloud/cos-sdk-v5';

    protected function createAdapter(): FilesystemAdapter
    {
        $this->requireAdapter(Client::class);

        return new CosV5Adapter($this->config);
    }
}
