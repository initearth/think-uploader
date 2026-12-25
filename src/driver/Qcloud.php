<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\driver;

use Initearth\ThinkUploader\Driver;
use League\Flysystem\FilesystemAdapter;
use Overtrue\Flysystem\Cos\CosAdapter;

class Qcloud extends Driver
{
    protected function createAdapter(): FilesystemAdapter
    {
        $this->requirePackage('qcloud', 'overtrue/flysystem-cos', CosAdapter::class);

        return new CosAdapter($this->config);
    }
}
