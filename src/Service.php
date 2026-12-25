<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader;

use think\Service as BaseService;

final class Service extends BaseService
{
    public function register(): void
    {
        $this->app->bind('uploader', Uploader::class);
        $this->app->bind(\think\Filesystem::class, Filesystem::class);
    }
}
