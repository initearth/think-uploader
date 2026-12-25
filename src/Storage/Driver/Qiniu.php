<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\Storage\Driver;

use Initearth\ThinkUploader\Storage\Adapter;
use Initearth\ThinkUploader\Storage\Qiniu\KodoAdapter;
use League\Flysystem\FilesystemAdapter;
use Qiniu\Auth;

/** 七牛云 Kodo 驱动（直接基于 initearth/qiniu-php-sdk） */
class Qiniu extends Adapter
{
    public const string DRIVER = 'qiniu';

    public const string PACKAGE = 'initearth/qiniu-php-sdk';

    protected function createAdapter(): FilesystemAdapter
    {
        $this->requireAdapter(Auth::class);

        return new KodoAdapter($this->config);
    }
}
