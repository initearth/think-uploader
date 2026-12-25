<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader;

use Initearth\ThinkResponse\facade\Response;
use Initearth\ThinkResponse\http\JsonResponse;
use Initearth\ThinkUploader\exception\UploadException;
use InvalidArgumentException;
use think\Config;
use think\exception\ValidateException;
use think\facade\Filesystem;
use think\File;
use think\file\UploadedFile;
use think\Request;
use Throwable;

/**
 * 基于官方 think-filesystem 与 validate 的上传服务。
 */
final class Uploader
{
    public function __construct(
        private readonly Config $config,
        private readonly Request $request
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
        $files = $this->request->file($field);
        if (!$this->hasFiles($files)) {
            return Response::error([$field => '请选择上传文件'], $this->message('error_message'), 400);
        }

        $rule = $options['validate'] ?? $rules;
        $error = $this->validate($files, $field, $rule);
        if ($error !== null) {
            return Response::error([$field => $error], $this->message('error_message'), 400);
        }

        try {
            $data = is_array($files)
                ? $this->storeMany($files, $disk, $options)
                : $this->storeOne($files, $disk, $options);

            return Response::success($data, $this->message('success_message'));
        } catch (UploadException $e) {
            return Response::fail($e->errors(), $e->responseMessage() ?? $this->message('fail_message'), $e->responseCode());
        } catch (InvalidArgumentException $e) {
            return Response::error(['disk' => $e->getMessage()], '存储配置错误', 400);
        } catch (Throwable $e) {
            return Response::fail(['error' => $e->getMessage()], $this->message('fail_message'), 500);
        }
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
        $files = $this->request->file($field);
        if (!is_array($files) || $files === []) {
            return Response::error([$field => '请选择多个上传文件'], $this->message('error_message'), 400);
        }

        return $this->upload($field, $disk, $rules, $options);
    }

    /**
     * 删除文件并返回统一响应。
     *
     * @param string|array<int, string> $paths
     */
    public function delete(string|array $paths, ?string $disk = null): JsonResponse
    {
        try {
            $filesystem = Filesystem::disk($disk);
        } catch (InvalidArgumentException $e) {
            return Response::error(['disk' => $e->getMessage()], '存储配置错误', 400);
        }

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
                $failed[$path] = $e->getMessage();
            }
        }

        if ($failed !== []) {
            return Response::error(['failed' => $failed], '文件删除失败', 400);
        }

        return Response::success(['deleted' => $deleted], '删除成功');
    }

    /** @param mixed $files */
    private function hasFiles(mixed $files): bool
    {
        if ($files instanceof File) {
            return true;
        }

        return is_array($files) && $files !== [] && array_reduce(
            $files,
            static fn (bool $carry, mixed $item): bool => $carry || $item instanceof File,
            false
        );
    }

    /** @param array<string, mixed>|string $rule */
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

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function storeOne(File $file, ?string $disk, array $options): array
    {
        $filesystem = Filesystem::disk($disk);
        $directory = trim(str_replace('\\', '/', (string) ($options['directory'] ?? '')), '/');
        $path = $filesystem->putFile(
            $directory,
            $file,
            $options['name_rule'] ?? null,
            (array) ($options['write'] ?? [])
        );

        if ($path === false) {
            throw UploadException::writeFailed();
        }

        return $this->payload($filesystem, str_replace('\\', '/', $path), $file, $disk);
    }

    /**
     * @param array<int, File>     $files
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function storeMany(array $files, ?string $disk, array $options): array
    {
        $items = [];
        foreach ($files as $file) {
            if (!$file instanceof File) {
                continue;
            }

            $items[] = $this->storeOne($file, $disk, $options);
        }

        return ['files' => $items, 'count' => count($items)];
    }

    /** @return array<string, mixed> */
    private function payload(object $filesystem, string $path, File $file, ?string $disk): array
    {
        $responseConfig = (array) $this->config->get('uploader.response', []);
        $data = ['path' => $path];

        if (($responseConfig['include_url'] ?? true) !== false) {
            try {
                $data['url'] = $filesystem->url($path);
            } catch (Throwable) {
                $data['url'] = null;
            }
        }

        $data['name'] = basename($path);
        if ($file instanceof UploadedFile) {
            $data['origin_name'] = $file->getOriginalName();
        }

        if (($responseConfig['include_meta'] ?? true) !== false) {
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
        }

        $data['disk'] = $disk ?? (string) $this->config->get('filesystem.default', '');

        return $data;
    }

    private function message(string $key): string
    {
        $response = (array) $this->config->get('uploader.response', []);

        return (string) ($response[$key] ?? '');
    }
}
