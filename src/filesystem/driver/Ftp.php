<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\filesystem\driver;

use Initearth\ThinkUploader\filesystem\Driver;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\Ftp\FtpAdapter;
use League\Flysystem\Ftp\FtpConnectionOptions;

/** FTP 驱动（依赖 league/flysystem-ftp 与 ext-ftp） */
class Ftp extends Driver
{
    public const string DRIVER = 'ftp';

    public const string PACKAGE = 'league/flysystem-ftp';

    protected function createAdapter(): FilesystemAdapter
    {
        $this->requireAdapter(FtpAdapter::class);

        if (!extension_loaded('ftp')) {
            throw new \RuntimeException('FTP 驱动需要启用 PHP ext-ftp 扩展');
        }

        $this->config['root'] ??= '';

        return new FtpAdapter(FtpConnectionOptions::fromArray($this->config));
    }
}
