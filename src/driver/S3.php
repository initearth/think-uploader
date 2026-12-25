<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\driver;

use Aws\S3\S3Client;
use Initearth\ThinkUploader\Driver;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use League\Flysystem\AwsS3V3\PortableVisibilityConverter as AwsS3PortableVisibilityConverter;
use League\Flysystem\Config;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\Visibility;
use think\helper\Arr;

class S3 extends Driver
{
    protected function createAdapter(): FilesystemAdapter
    {
        $this->requirePackage('s3', 'league/flysystem-aws-s3-v3', AwsS3V3Adapter::class);

        $s3Config = $this->formatS3Config($this->config);
        $root = (string) ($s3Config['root'] ?? '');
        $visibility = new AwsS3PortableVisibilityConverter($this->config['visibility'] ?? Visibility::PUBLIC);
        $streamReads = (bool) ($s3Config['stream_reads'] ?? false);
        $client = new S3Client($s3Config);

        return new AwsS3V3Adapter(
            $client,
            (string) $s3Config['bucket'],
            $root,
            $visibility,
            null,
            $this->config['options'] ?? [],
            $streamReads
        );
    }

    /** @param array<string, mixed> $config */
    protected function formatS3Config(array $config): array
    {
        $config += ['version' => 'latest'];

        if (!empty($config['key']) && !empty($config['secret'])) {
            $config['credentials'] = Arr::only($config, ['key', 'secret', 'token']);
        }

        return Arr::except($config, ['token']);
    }

    protected function getUrl(string $path): string
    {
        $expireAt = new \DateTime();
        $expireAt->add(\DateInterval::createFromDateString(($this->config['expire'] ?? 1800) . ' seconds'));

        return $this->adapter->temporaryUrl($path, $expireAt, new Config());
    }
}
