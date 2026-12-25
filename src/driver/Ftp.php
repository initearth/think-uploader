<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\driver;

use Initearth\ThinkUploader\Driver;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\Ftp\FtpAdapter;
use League\Flysystem\Ftp\FtpConnectionOptions;

class Ftp extends Driver
{
    protected function createAdapter(): FilesystemAdapter
    {
        $this->requirePackage('ftp', 'league/flysystem-ftp', FtpAdapter::class);

        $this->config['root'] ??= '';

        return new FtpAdapter(FtpConnectionOptions::fromArray($this->config));
    }
}
