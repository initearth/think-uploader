<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\driver;

use Initearth\ThinkUploader\Driver;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\PhpseclibV3\SftpAdapter;
use League\Flysystem\PhpseclibV3\SftpConnectionProvider;
use League\Flysystem\UnixVisibility\PortableVisibilityConverter;

class Sftp extends Driver
{
    protected function createAdapter(): FilesystemAdapter
    {
        $this->requirePackage('sftp', 'league/flysystem-sftp-v3', SftpAdapter::class);

        $provider = SftpConnectionProvider::fromArray($this->config);
        $root = (string) ($this->config['root'] ?? '/');
        $visibility = PortableVisibilityConverter::fromArray($this->config['permissions'] ?? []);

        return new SftpAdapter($provider, $root, $visibility);
    }
}
