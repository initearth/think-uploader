<?php

declare(strict_types=1);

namespace Tests\Fixture;

use Initearth\ThinkUploader\Storage\Driver\Initearth;
use RuntimeException;
use think\File;

/** 测试用：写入时抛出含敏感信息的异常，用于验证日志与响应脱敏。 */
final class ThrowingDisk extends Initearth
{
    /** @param array<string, mixed> $options */
    public function putFile(string $path, File $file, $rule = null, array $options = [])
    {
        throw new RuntimeException('SECRET_SDK_CREDENTIAL_SHOULD_NOT_LEAK');
    }
}
