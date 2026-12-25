<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\filesystem\driver;

use Aws\S3\S3Client;
use Initearth\ThinkUploader\filesystem\Driver;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use League\Flysystem\AwsS3V3\PortableVisibilityConverter as AwsS3PortableVisibilityConverter;
use League\Flysystem\Config;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\Visibility;
use think\helper\Arr;

/** AWS S3 / 兼容 S3 驱动（依赖 league/flysystem-aws-s3-v3） */
class S3 extends Driver
{
    public const string DRIVER = 's3';

    public const string PACKAGE = 'league/flysystem-aws-s3-v3';

    protected function createAdapter(): FilesystemAdapter
    {
        $this->requireAdapter(AwsS3V3Adapter::class);

        $s3Config = $this->formatS3Config($this->config);
        $visibility = new AwsS3PortableVisibilityConverter($this->config['visibility'] ?? Visibility::PUBLIC);

        return new AwsS3V3Adapter(
            new S3Client($s3Config),
            (string) $s3Config['bucket'],
            (string) ($s3Config['root'] ?? ''),
            $visibility,
            null,
            $this->config['options'] ?? [],
            (bool) ($s3Config['stream_reads'] ?? false)
        );
    }

    #[\Override]
    public function url(string $path): string
    {
        if (isset($this->config['url']) && is_string($this->config['url']) && $this->config['url'] !== '') {
            return $this->concatPathToUrl($this->config['url'], $path);
        }

        if (!$this->adapter instanceof AwsS3V3Adapter) {
            return parent::url($path);
        }

        $expireAt = new \DateTimeImmutable();
        $expireAt = $expireAt->add(\DateInterval::createFromDateString(($this->config['expire'] ?? 1800) . ' seconds'));

        return $this->adapter->temporaryUrl($path, $expireAt, new Config());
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
}
