<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\filesystem\driver;

use Initearth\ThinkUploader\filesystem\Driver;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\PhpseclibV3\SftpAdapter;
use League\Flysystem\PhpseclibV3\SftpConnectionProvider;
use League\Flysystem\UnixVisibility\PortableVisibilityConverter;

/** SFTP 驱动（依赖 league/flysystem-sftp-v3） */
class Sftp extends Driver
{
    public const string DRIVER = 'sftp';

    public const string PACKAGE = 'league/flysystem-sftp-v3';

    protected function createAdapter(): FilesystemAdapter
    {
        $this->requireAdapter(SftpAdapter::class);

        return new SftpAdapter(
            SftpConnectionProvider::fromArray($this->config),
            (string) ($this->config['root'] ?? '/'),
            PortableVisibilityConverter::fromArray($this->config['permissions'] ?? [])
        );
    }
}
