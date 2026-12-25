<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\filesystem\driver;

use hulang\web\WebAdapter;
use Initearth\ThinkUploader\exception\UploadException;
use Initearth\ThinkUploader\filesystem\Driver;
use League\Flysystem\FilesystemAdapter;

/** 自定义 HTTP 上传接口驱动（依赖 hulang/filesystem-web） */
class Web extends Driver
{
    public const string DRIVER = 'web';

    public const string PACKAGE = 'hulang/filesystem-web';

    /** @var array<string, mixed> */
    protected $config = [
        'domain' => '',
        'url' => '',
        'secret_id' => '',
        'secret_key' => '',
        'bucket' => 'file',
    ];

    protected function createAdapter(): FilesystemAdapter
    {
        $this->requireAdapter(WebAdapter::class);

        return new WebAdapter($this->config);
    }

    #[\Override]
    public function url(string $path): string
    {
        if (!empty($this->config['url'])) {
            return $this->concatPathToUrl((string) $this->config['url'], $path);
        }

        throw new UploadException('web 磁盘未配置访问直链 url，无法生成文件访问地址', 500, '存储配置错误');
    }
}
