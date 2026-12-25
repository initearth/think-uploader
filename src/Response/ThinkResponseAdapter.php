<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\Response;

use Initearth\ThinkResponse\facade\Response;
use Initearth\ThinkResponse\http\JsonResponse;
use Initearth\ThinkUploader\Value\UploadResult;

/** 默认的 initearth/think-response 统一响应适配器。 */
final class ThinkResponseAdapter implements ResultAdapter
{
    #[\Override]
    public function toResponse(UploadResult $result): JsonResponse
    {
        if ($result->success) {
            return Response::success($result->data, $result->message);
        }

        return $result->code >= 500
            ? Response::fail($result->errors, $result->message, $result->code)
            : Response::error($result->errors, $result->message, $result->code);
    }
}
