<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\driver;

use Initearth\ThinkUploader\Driver;
use League\Flysystem\FilesystemAdapter;
use Overtrue\Flysystem\Qiniu\QiniuAdapter;

class Qiniu extends Driver
{
    protected function createAdapter(): FilesystemAdapter
    {
        $this->requirePackage('qiniu', 'overtrue/flysystem-qiniu', QiniuAdapter::class);

        return new QiniuAdapter(
            (string) ($this->config['access_key'] ?? ''),
            (string) ($this->config['secret_key'] ?? ''),
            (string) ($this->config['bucket'] ?? ''),
            (string) ($this->config['domain'] ?? '')
        );
    }
}
