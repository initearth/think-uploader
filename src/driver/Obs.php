<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\driver;

use Initearth\ThinkUploader\Driver;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\Visibility;
use Obs\ObsClient;
use think\helper\Arr;
use yzh52521\Flysystem\Obs\ObsAdapter;
use yzh52521\Flysystem\Obs\PortableVisibilityConverter;

class Obs extends Driver
{
    protected function createAdapter(): FilesystemAdapter
    {
        $this->requirePackage('obs', 'yzh52521/flysystem-obs', ObsAdapter::class);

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

        $client = new ObsClient($config);

        return new ObsAdapter($client, (string) ($config['bucket'] ?? ''), $root, $visibilityConverter, null, $options);
    }
}
