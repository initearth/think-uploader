<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\Storage\Driver;

use League\Flysystem\Visibility;
use think\Cache;
use think\Container;
use think\filesystem\driver\Local;

/**
 * 公开本地磁盘驱动（type=initearth）：继承官方 Local，
 * 默认落盘到 public_path('storage')，支持 domain 生成绝对访问地址。
 */
class Initearth extends Local
{
    public const string DRIVER = 'initearth';

    /** @var array<string, mixed> */
    protected $config = [
        'root' => '',
        'url' => '/storage',
        'domain' => '',
        'visibility' => Visibility::PUBLIC,
    ];

    /** @param array<string, mixed> $config */
    public function __construct(Cache $cache, array $config)
    {
        $config['root'] ??= Container::getInstance()->get('app')->getRootPath()
            .'public'.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR;

        parent::__construct($cache, $config);
    }

    #[\Override]
    public function url(string $path): string
    {
        $path = $this->normalizer()->normalizePath($path);
        $url = (string) ($this->config['url'] ?? '/storage');
        $domain = rtrim((string) ($this->config['domain'] ?? ''), '/');

        if ($domain !== '' && !str_starts_with($url, 'http://') && !str_starts_with($url, 'https://')) {
            $url = $domain.'/'.ltrim($url, '/');
        }

        return $this->concatPathToUrl($url, $path);
    }
}
