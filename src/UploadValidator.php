<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader;

use think\file\UploadedFile;
use think\File;

/**
 * 上传文件校验：返回字段 => 错误描述的映射，空数组表示通过。
 */
final class UploadValidator
{
    /**
     * @param array<string, mixed> $rules
     * @return array<string, string>
     */
    public function validate(File $file, array $rules): array
    {
        $errors = [];

        if ($file instanceof UploadedFile && PHP_SAPI !== 'cli' && !$file->isValid()) {
            $errors['file'] = '上传文件无效，请重试';

            return $errors;
        }

        $size = (int) ($rules['size'] ?? 0);
        if ($size > 0 && $file->getSize() > $size) {
            $errors['size'] = sprintf('文件大小不能超过 %s', $this->formatSize($size));
        }

        $extWhitelist = $this->normalizeList($rules['ext'] ?? '');
        if ($extWhitelist !== []) {
            $extension = strtolower($file instanceof UploadedFile ? $file->getOriginalExtension() : $file->getExtension());
            if ($extension === '' || !in_array($extension, $extWhitelist, true)) {
                $errors['ext'] = sprintf('仅允许上传以下后缀：%s', implode(', ', $extWhitelist));
            }
        }

        $mimeWhitelist = $this->normalizeList($rules['mime'] ?? '');
        if ($mimeWhitelist !== []) {
            $mime = strtolower($file->getMime());
            if ($mime === '' || !in_array($mime, $mimeWhitelist, true)) {
                $errors['mime'] = sprintf('仅允许上传以下 MIME 类型：%s', implode(', ', $mimeWhitelist));
            }
        }

        return $errors;
    }

    /** @param mixed $value */
    private function normalizeList($value): array
    {
        if (is_string($value)) {
            $value = explode(',', $value);
        }

        if (!is_array($value)) {
            return [];
        }

        $list = [];
        foreach ($value as $item) {
            if (is_string($item) || is_int($item)) {
                $normalized = strtolower(trim((string) $item));
                if ($normalized !== '') {
                    $list[] = $normalized;
                }
            }
        }

        return array_values(array_unique($list));
    }

    private function formatSize(int $bytes): string
    {
        if ($bytes >= 1024 * 1024) {
            return rtrim(rtrim(number_format($bytes / 1024 / 1024, 2), '0'), '.') . 'MB';
        }

        if ($bytes >= 1024) {
            return rtrim(rtrim(number_format($bytes / 1024, 2), '0'), '.') . 'KB';
        }

        return $bytes . 'B';
    }
}
