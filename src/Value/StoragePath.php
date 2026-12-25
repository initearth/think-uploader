<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\Value;

use Initearth\ThinkUploader\exception\UploadException;

/** 统一的存储路径规范化与穿越校验。 */
final class StoragePath
{
    private function __construct()
    {
    }

    /** 规范化相对路径，拒绝绝对路径、父目录跳转与控制字符。 */
    public static function normalize(string $path, string $context = 'path'): string
    {
        if (preg_match('/[\x00-\x1F\x7F]/', $path) === 1) {
            throw UploadException::invalidPath($context);
        }

        $path = str_replace('\\', '/', $path);

        if ($path === '' || str_starts_with($path, '/') || preg_match('/^[A-Za-z]:/', $path) === 1) {
            throw UploadException::invalidPath($context);
        }

        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                throw UploadException::invalidPath($context);
            }

            $segments[] = $segment;
        }

        return implode('/', $segments);
    }

    /** 校验自定义命名规则返回值：允许含扩展名的单层文件名或带子目录的相对路径。 */
    public static function normalizeName(string $name): string
    {
        $normalized = self::normalize($name, 'name_rule');

        if ($normalized === '' || str_contains($normalized, ':')) {
            throw UploadException::invalidPath('name_rule');
        }

        return $normalized;
    }
}
