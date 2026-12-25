<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\Storage;

use League\Flysystem\FileAttributes;

/** 单次请求返回 size/mime 等完整对象元数据的能力，避免逐项 HEAD 造成 N+1 请求。 */
interface MetadataProvider
{
    public function metadata(string $path): FileAttributes;
}
