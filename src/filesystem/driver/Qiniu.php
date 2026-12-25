<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\filesystem\driver;

use Initearth\ThinkUploader\filesystem\Driver;
use League\Flysystem\FilesystemAdapter;
use Overtrue\Flysystem\Qiniu\QiniuAdapter;

/** 七牛云 Kodo 驱动（依赖 overtrue/flysystem-qiniu） */
class Qiniu extends Driver
{
    public const string DRIVER = 'qiniu';

    public const string PACKAGE = 'overtrue/flysystem-qiniu';

    protected function createAdapter(): FilesystemAdapter
    {
        $this->requireAdapter(QiniuAdapter::class);

        return new QiniuAdapter(
            (string) ($this->config['access_key'] ?? ''),
            (string) ($this->config['secret_key'] ?? ''),
            (string) ($this->config['bucket'] ?? ''),
            (string) ($this->config['domain'] ?? '')
        );
    }
}
