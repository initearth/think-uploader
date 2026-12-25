<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\filesystem\driver;

use Initearth\ThinkUploader\filesystem\Driver;
use League\Flysystem\FilesystemAdapter;
use Overtrue\Flysystem\Cos\CosAdapter;

/** 腾讯云 COS 驱动（依赖 overtrue/flysystem-cos） */
class Qcloud extends Driver
{
    public const string DRIVER = 'qcloud';

    public const string PACKAGE = 'overtrue/flysystem-cos';

    protected function createAdapter(): FilesystemAdapter
    {
        $this->requireAdapter(CosAdapter::class);

        return new CosAdapter($this->config);
    }
}
