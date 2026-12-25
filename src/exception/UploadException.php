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
        private readonly int $responseCode = 500,
        private readonly ?string $responseMessage = null,
        private readonly mixed $errors = null,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function writeFailed(?Throwable $previous = null): self
    {
        return new self('文件上传失败', 500, '文件上传失败', null, $previous);
    }

    public static function diskNotFound(string $disk): self
    {
        return new self(sprintf('Disk [%s] not found.', $disk), 400, '存储磁盘不存在');
    }

    public static function missingDriverPackage(string $driver, string $package): self
    {
        $message = sprintf('磁盘驱动 [%s] 需要安装依赖包：composer require %s', $driver, $package);

        return new self($message, 500, '存储驱动未安装');
    }

    public static function invalidPath(string $context): self
    {
        $message = sprintf('Invalid storage path in [%s].', $context);

        return new self($message, 400, '存储路径不合法', [$context => '路径包含非法字符或越界跳转']);
    }

    /** @param list<string> $keys */
    public static function invalidOptions(array $keys): self
    {
        return new self(
            '未知的上传选项：'.implode(', ', $keys),
            400,
            '上传参数错误',
            ['options' => '未知选项：'.implode(', ', $keys)]
        );
    }

    public static function invalidFiles(string $field): self
    {
        return new self(
            sprintf('上传字段 [%s] 包含无效的文件数据', $field),
            400,
            '上传参数校验失败',
            [$field => '上传文件数据格式无效']
        );
    }

    #[\Override]
    public function responseCode(): int
    {
        return $this->responseCode;
    }

    #[\Override]
    public function responseMessage(): ?string
    {
        return $this->responseMessage;
    }

    public function errors(): mixed
    {
        return $this->errors;
    }
}
