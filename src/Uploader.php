<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader;

use Initearth\ThinkResponse\facade\Response;
use Initearth\ThinkResponse\http\JsonResponse;
use Initearth\ThinkUploader\exception\UploadException;
use Initearth\ThinkUploader\Value\UploadOptions;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use think\Config;
use think\exception\ValidateException;
use think\facade\Filesystem;
use think\File;
use think\file\UploadedFile;
use think\filesystem\Driver as FilesystemDriver;
use think\Request;
use Throwable;

/**
 * 基于官方 think-filesystem 与 validate 的上传服务。
 */
final class Uploader
{
    public function __construct(
        private readonly Config $config,
        private readonly Request $request,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * 上传单个或多个文件并返回统一响应。
     *
     * @param array<string, mixed>|string $rules   ThinkPHP 原生文件校验规则，留空使用 config/uploader.php 的 rules
     * @param array<string, mixed>        $options directory / name_rule / write / validate
     */
    public function upload(
        string $field = 'file',
        ?string $disk = null,
        array|string $rules = [],
        array $options = []
    ): JsonResponse {
        return $this->handleUpload($this->request->file($field), $field, $disk, $rules, $options, false);
    }

    /**
     * 多文件上传，返回 data.files 列表。
     *
     * @param array<string, mixed>|string $rules
     * @param array<string, mixed>        $options
     */
    public function uploadMany(
        string $field = 'file',
        ?string $disk = null,
        array|string $rules = [],
        array $options = []
    ): JsonResponse {
        return $this->handleUpload($this->request->file($field), $field, $disk, $rules, $options, true);
    }

    /**
     * 删除文件并返回统一响应。
     *
     * @param string|array<int, string> $paths
     */
    public function delete(string|array $paths, ?string $disk = null): JsonResponse
    {
        try {
            $resolvedDisk = $disk ?? $this->defaultDisk();
            $filesystem = $this->resolveDisk($resolvedDisk);
            $deleted = [];
            $failed = [];

            foreach ((array) $paths as $path) {
                try {
                    if (!$filesystem->fileExists($path)) {
                        $failed[$path] = '文件不存在';

                        continue;
                    }

                    $filesystem->delete($path);
                    $deleted[] = $path;
                } catch (Throwable $e) {
                    $this->logFailure('文件删除失败', $e, ['path' => $path, 'disk' => $resolvedDisk]);
                    $failed[$path] = '删除失败';
                }
            }

            if ($failed !== []) {
                return Response::error(['failed' => $failed], '文件删除失败', 400);
            }

            return Response::success(['deleted' => $deleted], '删除成功');
        } catch (UploadException $e) {
            return $this->renderException($e, '文件删除失败');
        }
    }

    /**
     * @param array<string, mixed>|string $rules
     * @param array<string, mixed>        $options
     */
    private function handleUpload(
        mixed $files,
        string $field,
        ?string $disk,
        array|string $rules,
        array $options,
        bool $requireMultiple
    ): JsonResponse {
        try {
            $opts = UploadOptions::fromArray($options);

            if ($requireMultiple && (!is_array($files) || $files === [])) {
                return Response::error([$field => '请选择多个上传文件'], $this->message('error_message'), 400);
            }

            $normalized = $this->normalizeFiles($files);
            if ($normalized === []) {
                return Response::error(
                    [$field => $requireMultiple ? '请选择多个上传文件' : '请选择上传文件'],
                    $this->message('error_message'),
                    400
                );
            }

            if (is_array($files) && count($normalized) !== count($files)) {
                throw UploadException::invalidFiles($field);
            }

            $error = $this->validate(
                is_array($files) || count($normalized) > 1 ? $normalized : $normalized[0],
                $field,
                $opts->validate ?? $rules
            );
            if ($error !== null) {
                return Response::error([$field => $error], $this->message('error_message'), 400);
            }

            $resolvedDisk = $disk ?? $this->defaultDisk();
            $filesystem = $this->resolveDisk($resolvedDisk);
            $data = is_array($files)
                ? $this->storeMany($normalized, $filesystem, $resolvedDisk, $opts)
                : $this->storeOne($normalized[0], $filesystem, $resolvedDisk, $opts);

            return Response::success($data, $this->message('success_message'));
        } catch (UploadException $e) {
            return $this->renderException($e, $this->message('fail_message'));
        } catch (Throwable $e) {
            $this->logFailure('文件上传失败', $e, ['field' => $field]);

            return Response::fail(null, $this->message('fail_message'), 500);
        }
    }

    /** @return list<File> */
    private function normalizeFiles(mixed $files): array
    {
        if ($files instanceof File) {
            return [$files];
        }

        if (!is_array($files)) {
            return [];
        }

        $result = [];
        foreach ($files as $file) {
            if ($file instanceof File) {
                $result[] = $file;
            }
        }

        return $result;
    }

    /**
     * @param list<File>|File      $files
     * @param array<string, mixed>|string $rule
     */
    private function validate(File|array $files, string $field, array|string $rule): ?string
    {
        if ($rule === [] || $rule === '') {
            $rule = $this->config->get('uploader.rules', []);
        }

        if ($rule === [] || $rule === null || $rule === '') {
            return null;
        }

        try {
            validate([$field => $rule])->check([$field => $files]);
        } catch (ValidateException $e) {
            return $e->getMessage();
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function storeOne(
        File $file,
        FilesystemDriver $filesystem,
        string $disk,
        UploadOptions $options
    ): array {
        $path = $filesystem->putFile(
            $options->directory,
            $file,
            $options->nameRule,
            $options->write
        );

        if (!is_string($path) || $path === '') {
            throw UploadException::writeFailed();
        }

        return $this->payload($filesystem, str_replace('\\', '/', $path), $file, $disk);
    }

    /**
     * @param list<File> $files
     * @return array<string, mixed>
     */
    private function storeMany(array $files, FilesystemDriver $filesystem, string $disk, UploadOptions $options): array
    {
        $items = [];
        $paths = [];

        try {
            foreach ($files as $file) {
                $item = $this->storeOne($file, $filesystem, $disk, $options);
                $items[] = $item;
                $paths[] = $item['path'];
            }
        } catch (Throwable $e) {
            foreach ($paths as $path) {
                try {
                    $filesystem->delete($path);
                } catch (Throwable $cleanupError) {
                    $this->logFailure('回滚已上传文件失败', $cleanupError, ['path' => $path, 'disk' => $disk]);
                }
            }

            throw $e;
        }

        return ['files' => $items, 'count' => count($items)];
    }

    /** @return array<string, mixed> */
    private function payload(FilesystemDriver $filesystem, string $path, File $file, string $disk): array
    {
        $responseConfig = (array) $this->config->get('uploader.response', []);
        $data = ['path' => $path];

        if (($responseConfig['include_url'] ?? true) !== false) {
            try {
                $data['url'] = $filesystem->url($path);
            } catch (Throwable $e) {
                $this->logFailure('生成文件 URL 失败', $e, ['path' => $path, 'disk' => $disk]);
                $data['url'] = null;
            }
        }

        $data['name'] = basename($path);
        if ($file instanceof UploadedFile) {
            $data['origin_name'] = $file->getOriginalName();
        }

        if (($responseConfig['include_meta'] ?? true) !== false) {
            if ($this->config->get('uploader.verify_remote_meta', false)) {
                try {
                    $data['size'] = $filesystem->fileSize($path);
                } catch (Throwable) {
                    $data['size'] = $file->getSize();
                }

                try {
                    $data['mime'] = $filesystem->mimeType($path) ?: $file->getMime();
                } catch (Throwable) {
                    $data['mime'] = $file->getMime();
                }
            } else {
                $data['size'] = $file->getSize();
                $data['mime'] = $file->getMime();
            }
        }

        $data['disk'] = $disk;

        return $data;
    }

    private function resolveDisk(string $disk): FilesystemDriver
    {
        try {
            return Filesystem::disk($disk);
        } catch (InvalidArgumentException $e) {
            throw UploadException::diskNotFound($disk);
        }
    }

    private function defaultDisk(): string
    {
        return (string) ($this->config->get('uploader.default') ?: $this->config->get('filesystem.default') ?: '');
    }

    private function renderException(UploadException $e, string $fallbackMessage): JsonResponse
    {
        $message = $e->responseMessage() ?? $fallbackMessage;

        return $e->responseCode() >= 500
            ? Response::fail($e->errors(), $message, $e->responseCode())
            : Response::error($e->errors(), $message, $e->responseCode());
    }

    /** @param array<string, mixed> $context */
    private function logFailure(string $message, Throwable $e, array $context = []): void
    {
        $this->logger?->error($message, $context + ['exception' => $e]);
    }

    private function message(string $key): string
    {
        $response = (array) $this->config->get('uploader.response', []);

        return (string) ($response[$key] ?? '');
    }
}
