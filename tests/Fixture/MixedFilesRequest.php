<?php

declare(strict_types=1);

namespace Tests\Fixture;

use think\File;
use think\Request;

/** 测试用：返回混入非法元素的上传文件数组。 */
final class MixedFilesRequest extends Request
{
    /** @param array<string, mixed> $files */
    public function __construct(array $files)
    {
        parent::__construct();
        $this->file = $files;
    }

    /** @return list<mixed>|null */
    #[\Override]
    public function file(string $name = '')
    {
        if ($name === 'images') {
            return [
                new File($this->file['images']['tmp_name']),
                'invalid-entry',
            ];
        }

        return null;
    }
}
