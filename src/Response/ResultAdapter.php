<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\Response;

use Initearth\ThinkResponse\http\JsonResponse;
use Initearth\ThinkUploader\Value\UploadResult;

/** 将业务结果转换为宿主框架响应。 */
interface ResultAdapter
{
    public function toResponse(UploadResult $result): JsonResponse;
}
