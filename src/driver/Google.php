<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\driver;

use Google\Cloud\Storage\StorageClient;
use Initearth\ThinkUploader\Driver;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\GoogleCloudStorage\GoogleCloudStorageAdapter;

class Google extends Driver
{
    protected function createAdapter(): FilesystemAdapter
    {
        $this->requirePackage('google', 'league/flysystem-google-cloud-storage', GoogleCloudStorageAdapter::class);

        $client = new StorageClient(['projectId' => $this->config['project_id'] ?? null]);
        $bucket = $client->bucket((string) ($this->config['bucket'] ?? ''));

        return new GoogleCloudStorageAdapter($bucket, (string) ($this->config['prefix'] ?? ''));
    }
}
