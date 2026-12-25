<?php

declare(strict_types=1);

namespace Tests\Fixture;

use Initearth\ThinkUploader\Storage\Driver\Initearth;
use think\File;

/** 测试用：第二次写入失败，用于验证多文件上传回滚。 */
final class FlakyDisk extends Initearth
{
    public static int $putCalls = 0;

    /** @var list<string> */
    public static array $deleted = [];

    public static function reset(): void
    {
        self::$putCalls = 0;
        self::$deleted = [];
    }

    /** @param array<string, mixed> $options */
    public function putFile(string $path, File $file, $rule = null, array $options = [])
    {
        ++self::$putCalls;
        if (self::$putCalls > 1) {
            return false;
        }

        return parent::putFile($path, $file, $rule, $options);
    }

    public function delete(string $path): void
    {
        self::$deleted[] = $path;

        $this->filesystem->delete($path);
    }
}
