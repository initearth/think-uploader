<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\filesystem\driver;

use Initearth\ThinkUploader\filesystem\Driver;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\Visibility;
use Obs\ObsClient;
use think\helper\Arr;
use yzh52521\Flysystem\Obs\ObsAdapter;
use yzh52521\Flysystem\Obs\PortableVisibilityConverter;

/** 华为云 OBS 驱动（依赖 yzh52521/flysystem-obs） */
class Obs extends Driver
{
    public const string DRIVER = 'obs';

    public const string PACKAGE = 'yzh52521/flysystem-obs';

    protected function createAdapter(): FilesystemAdapter
    {
        $this->requireAdapter(ObsAdapter::class);

        $config = $this->config;
        $root = (string) ($config['root'] ?? '');
        $options = is_array($config['options'] ?? null) ? $config['options'] : [];

        $visibilityConverter = new PortableVisibilityConverter(
            $config['directory_visibility'] ?? $config['visibility'] ?? Visibility::PUBLIC
        );

        $config['is_cname'] ??= false;
        $config['token'] ??= null;
        $config['bucket_endpoint'] ??= null;
        $config['security_token'] ??= null;
        $options = array_merge($options, Arr::only($config, ['url', 'temporary_url', 'endpoint', 'bucket_endpoint']));

        return new ObsAdapter(
            new ObsClient($config),
            (string) ($config['bucket'] ?? ''),
            $root,
            $visibilityConverter,
            null,
            $options
        );
    }
}
