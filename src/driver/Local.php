<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\driver;

use Initearth\ThinkUploader\Driver;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\PathPrefixer;
use League\Flysystem\UnixVisibility\PortableVisibilityConverter;
use League\Flysystem\Visibility;
use think\App;
use think\Container;

class Local extends Driver
{
    /** @var array<string, mixed> */
    protected array $config = [
        'root' => '',
    ];

    protected function createAdapter(): FilesystemAdapter
    {
        $root = (string) ($this->config['root'] ?? '');
        if ($root === '') {
            $app = Container::getInstance()->bound('app') ? Container::getInstance()->make('app') : null;
            $root = $app instanceof App
                ? rtrim($app->getRootPath(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads'
                : sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'think-uploader';
        }

        $this->config['root'] = $root;
        $separator = (string) ($this->config['directory_separator'] ?? DIRECTORY_SEPARATOR);
        $this->prefixer = new PathPrefixer($root, $separator);

        $visibility = PortableVisibilityConverter::fromArray(
            $this->config['permissions'] ?? [],
            $this->config['visibility'] ?? Visibility::PRIVATE
        );

        $links = ($this->config['links'] ?? null) === 'skip'
            ? LocalFilesystemAdapter::SKIP_LINKS
            : LocalFilesystemAdapter::DISALLOW_LINKS;

        return new LocalFilesystemAdapter(
            $root,
            $visibility,
            $this->config['lock'] ?? LOCK_EX,
            $links
        );
    }
}
