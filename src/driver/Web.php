<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\driver;

use hulang\web\WebAdapter;
use Initearth\ThinkUploader\Driver;
use Initearth\ThinkUploader\exception\UploadException;
use League\Flysystem\FilesystemAdapter;

class Web extends Driver
{
    /** @var array<string, mixed> */
    protected array $config = [
        // 上传/操作接口地址（POST {ops, path, content} / {ops, action, path}）
        'domain' => '',
        // 公开访问直链根地址（必填，read/fileExists/元数据等读取类操作依赖它）
        'url' => '',
        'secret_id' => '',
        'secret_key' => '',
        'bucket' => 'file',
    ];

    protected function createAdapter(): FilesystemAdapter
    {
        $this->requirePackage('web', 'hulang/filesystem-web', WebAdapter::class);

        return new WebAdapter($this->config);
    }

    public function getUrl(string $path): string
    {
        if (!empty($this->config['url'])) {
            return $this->concatPathToUrl((string) $this->config['url'], $path);
        }

        throw new UploadException('web 磁盘未配置访问直链 url，无法生成文件访问地址', 500, '存储配置错误');
    }
}
