<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\Value;

use Throwable;

/** 与传输层/响应格式无关的上传业务结果。 */
final readonly class UploadResult
{
    /** @param array<string, mixed> $data */
    private function __construct(
        public bool $success,
        public int $code,
        public string $message,
        public array $data = [],
        public mixed $errors = null,
        public ?Throwable $exception = null,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function success(array $data, string $message = '上传成功'): self
    {
        return new self(true, 200, $message, $data);
    }

    public static function error(mixed $errors, string $message = '上传参数校验失败', int $code = 400): self
    {
        return new self(false, $code, $message, [], $errors);
    }

    public static function fail(string $message = '文件上传失败', int $code = 500, ?Throwable $exception = null): self
    {
        return new self(false, $code, $message, [], null, $exception);
    }
}
