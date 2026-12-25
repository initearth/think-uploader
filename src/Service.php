<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader;

use Initearth\ThinkUploader\Response\ResultAdapter;
use Initearth\ThinkUploader\Response\ThinkResponseAdapter;
use think\Service as BaseService;

final class Service extends BaseService
{
    public function register(): void
    {
        $disks = $this->app->config->get('uploader.disks', []);
        if (is_array($disks) && $disks !== []) {
            $filesystem = (array) $this->app->config->get('filesystem', []);
            // uploader.disks 提供默认磁盘，宿主 filesystem.disks 中的同名配置优先
            $filesystem['disks'] = array_replace(
                $disks,
                is_array($filesystem['disks'] ?? null) ? $filesystem['disks'] : []
            );
            $this->app->config->set(['filesystem' => $filesystem]);
        }

        $this->app->bind('uploader', Uploader::class);
        $this->app->bind(\think\Filesystem::class, Filesystem::class);
        $this->app->bind(ResultAdapter::class, ThinkResponseAdapter::class);
    }
}
