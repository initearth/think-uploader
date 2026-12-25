<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\Validation;

use finfo;
use Initearth\ThinkUploader\Value\SecurityPolicy;
use think\File;
use think\file\UploadedFile;

/**
 * 文件内容安全校验：扩展名白名单、可执行后缀拦截与文件头 MIME 嗅探。
 */
final class FileInspector
{
    /** 默认允许的扩展名（不含脚本、HTML、SVG 等高风险类型） */
    private const array ALLOWED_EXTENSIONS = [
        'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp', 'ico', 'heic', 'heif',
        'pdf', 'zip', 'rar', '7z', 'gz', 'tar',
        'txt', 'csv', 'json', 'md', 'xml', 'rtf',
        'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx',
        'mp3', 'wav', 'ogg', 'flac', 'm4a',
        'mp4', 'webm', 'mov', 'avi', 'mkv',
    ];

    private const array FORBIDDEN_EXTENSIONS = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'phps',
        'cgi', 'fcgi', 'pl', 'py', 'rb', 'sh', 'bash', 'zsh', 'ps1', 'jsp', 'jspx', 'asp',
        'aspx', 'asmx', 'cer', 'asa', 'exe', 'dll', 'bat', 'cmd', 'com', 'scr', 'msi', 'app',
        'jar', 'war', 'htaccess', 'html', 'htm', 'xhtml', 'shtml', 'svg', 'js', 'mjs', 'cjs',
    ];

    /** 扩展名到可信 MIME 的映射，用于检测「后缀与内容不符」的伪装文件 */
    private const array EXTENSION_MIMES = [
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'],
        'png' => ['image/png'], 'gif' => ['image/gif'],
        'webp' => ['image/webp'], 'avif' => ['image/avif'],
        'bmp' => ['image/bmp'], 'ico' => ['image/x-icon', 'image/vnd.microsoft.icon'],
        'heic' => ['image/heic'], 'heif' => ['image/heif'],
        'pdf' => ['application/pdf'],
        'zip' => ['application/zip', 'application/x-zip-compressed', 'application/octet-stream'],
        'rar' => ['application/x-rar-compressed', 'application/vnd.rar', 'application/octet-stream'],
        '7z' => ['application/x-7z-compressed', 'application/octet-stream'],
        'gz' => ['application/gzip', 'application/x-gzip', 'application/octet-stream'],
        'tar' => ['application/x-tar', 'application/octet-stream'],
        'txt' => ['text/plain'], 'csv' => ['text/plain', 'text/csv', 'application/csv'],
        'json' => ['text/plain', 'application/json', 'text/json'],
        'md' => ['text/plain', 'text/markdown'], 'xml' => ['text/plain', 'text/xml', 'application/xml'],
        'rtf' => ['application/rtf', 'text/rtf'],
        'doc' => ['application/msword', 'application/octet-stream'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'xls' => ['application/vnd.ms-excel', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        'ppt' => ['application/vnd.ms-powerpoint', 'application/octet-stream'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/octet-stream'],
        'mp3' => ['audio/mpeg', 'audio/mp3', 'audio/x-mpeg-3', 'application/octet-stream'],
        'wav' => ['audio/wav', 'audio/x-wav', 'audio/wave'],
        'ogg' => ['audio/ogg', 'video/ogg', 'application/ogg'],
        'flac' => ['audio/flac', 'audio/x-flac'],
        'm4a' => ['audio/mp4', 'audio/x-m4a', 'application/octet-stream'],
        'mp4' => ['video/mp4', 'application/mp4', 'application/octet-stream'],
        'webm' => ['video/webm', 'audio/webm'],
        'mov' => ['video/quicktime', 'application/octet-stream'],
        'avi' => ['video/x-msvideo', 'video/avi', 'application/octet-stream'],
        'mkv' => ['video/x-matroska', 'application/octet-stream'],
    ];

    /** 即便扩展名在白名单内，内容命中这些 MIME 也必须拒绝 */
    private const array DANGEROUS_MIMES = [
        'text/x-php', 'application/x-httpd-php', 'application/x-php', 'text/html',
        'application/xhtml+xml', 'application/javascript', 'text/javascript',
        'application/x-sh', 'text/x-shellscript', 'application/x-perl', 'text/x-python',
        'application/x-msdownload', 'application/x-dosexec', 'application/x-executable',
        'application/x-msdos-program', 'image/svg+xml',
    ];

    /** @return list<string> */
    public static function defaultExtensions(): array
    {
        return self::ALLOWED_EXTENSIONS;
    }

    /** @return list<string> */
    public static function forbiddenExtensions(): array
    {
        return self::FORBIDDEN_EXTENSIONS;
    }

    /** 返回校验失败原因，通过时返回 null。 */
    public function inspect(File $file, SecurityPolicy $policy): ?string
    {
        $extension = strtolower($file instanceof UploadedFile
            ? $file->getOriginalExtension()
            : $file->getExtension());

        if ($extension === '') {
            return '无法识别文件扩展名';
        }

        if ($policy->forbidExecutable && in_array($extension, self::FORBIDDEN_EXTENSIONS, true)) {
            return '禁止上传该类型文件';
        }

        if (!in_array($extension, $policy->allowedExtensions, true)) {
            return '不允许上传该扩展名文件';
        }

        if (!$policy->sniffMagic) {
            return null;
        }

        $detected = (new finfo(FILEINFO_MIME_TYPE))->file($file->getPathname());
        if (!is_string($detected) || $detected === '') {
            return '无法读取文件内容类型';
        }

        if (in_array($detected, self::DANGEROUS_MIMES, true)) {
            return '文件内容类型不被允许';
        }

        if ($file->getSize() === 0 && in_array($detected, ['application/x-empty', 'inode/x-empty'], true)) {
            return null;
        }

        $expected = self::EXTENSION_MIMES[$extension] ?? null;
        if ($expected !== null && !in_array($detected, $expected, true)) {
            return '文件扩展名与内容类型不一致';
        }

        return null;
    }
}
