<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\filesystem\driver;

use Google\Cloud\Storage\StorageClient;
use Initearth\ThinkUploader\filesystem\Driver;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\GoogleCloudStorage\GoogleCloudStorageAdapter;

/** Google Cloud Storage 驱动（依赖 league/flysystem-google-cloud-storage） */
class Google extends Driver
{
    public const string DRIVER = 'google';

    public const string PACKAGE = 'league/flysystem-google-cloud-storage';

    protected function createAdapter(): FilesystemAdapter
    {
        $this->requireAdapter(GoogleCloudStorageAdapter::class);

        $client = new StorageClient(['projectId' => $this->config['project_id'] ?? null]);
        $bucket = $client->bucket((string) ($this->config['bucket'] ?? ''));

        return new GoogleCloudStorageAdapter($bucket, (string) ($this->config['prefix'] ?? ''));
    }
}
