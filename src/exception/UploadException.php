<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\exception;

use Initearth\ThinkResponse\contract\ResponsiveException;
use RuntimeException;
use Throwable;

/**
 * 上传异常：实现 think-response 的 ResponsiveException 契约，
 * 宿主启用 initearth/think-response 异常处理器后可自动转换为统一响应。
 */
class UploadException extends RuntimeException implements ResponsiveException
{
    public function __construct(
        string $message = '',
        private readonly int $responseCode = 400,
        private readonly ?string $responseMessage = null,
        private readonly mixed $errors = null,
        int $code = 0,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }

    /** @param array<string, mixed> $errors */
    public static function validationFailed(array $errors, string $message = '上传参数校验失败'): self
    {
        return new self($message, 400, $message, $errors);
    }

    public static function diskNotFound(string $disk): self
    {
        $message = sprintf('Disk [%s] not found.', $disk);

        return new self($message, 400, $message, ['disk' => $message]);
    }

    public static function missingDriverPackage(string $driver, string $package): self
    {
        $message = sprintf('磁盘驱动 [%s] 需要安装依赖包：composer require %s', $driver, $package);

        return new self($message, 500, '存储驱动未安装', ['driver' => $driver, 'package' => $package]);
    }

    public static function writeFailed(string $message = '文件上传失败', ?Throwable $previous = null): self
    {
        return new self($message, 500, $message, null, 0, $previous);
    }

    #[\Override]
    public function responseCode(): int
    {
        return $this->responseCode;
    }

    #[\Override]
    public function responseMessage(): ?string
    {
        return $this->responseMessage ?? $this->getMessage();
    }

    public function errors(): mixed
    {
        return $this->errors;
    }
}
