<?php

declare(strict_types=1);

namespace Tests\Fixture;

use Initearth\ThinkUploader\Storage\Adapter;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\UnableToDeleteFile;
use RuntimeException;

/** 测试用：模拟远程存储返回 404 的删除失败。 */
final class NotFoundRemoteDisk extends Adapter
{
    public const string DRIVER = 'notfound';

    public const string PACKAGE = '';

    protected function createAdapter(): FilesystemAdapter
    {
        return new LocalFilesystemAdapter(sys_get_temp_dir());
    }

    public function delete(string $path): void
    {
        throw UnableToDeleteFile::atLocation($path, 'missing', new RuntimeException('', 404));
    }
}
