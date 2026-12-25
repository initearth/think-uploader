<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader;

use Closure;
use Initearth\ThinkResponse\http\JsonResponse;
use Initearth\ThinkUploader\exception\UploadException;
use Initearth\ThinkUploader\Response\ResultAdapter;
use Initearth\ThinkUploader\Response\ThinkResponseAdapter;
use Initearth\ThinkUploader\Storage\Adapter as StorageAdapter;
use Initearth\ThinkUploader\Storage\MetadataProvider;
use Initearth\ThinkUploader\Validation\FileInspector;
use Initearth\ThinkUploader\Value\SecurityPolicy;
use Initearth\ThinkUploader\Value\StoragePath;
use Initearth\ThinkUploader\Value\UploadOptions;
use Initearth\ThinkUploader\Value\UploadResult;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use RuntimeException;
use think\Config;
use think\Container;
use think\exception\ValidateException;
use think\File;
use think\file\UploadedFile;
use think\filesystem\driver\Local;
use think\filesystem\Driver as FilesystemDriver;
use think\Filesystem as FilesystemManager;
use think\Request;
use think\Validate;
use Throwable;

/**
 * 基于官方 think-filesystem 与 validate 的上传服务。
 * 业务结果由 *Result() 方法返回，响应格式由 ResultAdapter 负责转换。
 */
final class Uploader
{
    public function __construct(
        private readonly Config $config,
        private readonly Request $request,
        private readonly ?LoggerInterface $logger = null,
        private readonly ?FileInspector $inspector = null,
        private readonly ?ResultAdapter $adapter = null,
        private readonly ?FilesystemManager $filesystem = null,
    ) {
    }

    /**
     * 上传单个或多个文件并返回统一响应。
     *
     * @param array<string, mixed>|string $rules   ThinkPHP 原生文件校验规则，留空使用 config/uploader.php 的 rules
     * @param array<string, mixed>        $options directory / name_rule / write / validate / overwrite
     */
    public function upload(
        string $field = 'file',
        ?string $disk = null,
        array|string $rules = [],
        array $options = []
    ): JsonResponse {
        return $this->adapter()->toResponse($this->uploadResult($field, $disk, $rules, $options));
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
        return $this->adapter()->toResponse($this->uploadManyResult($field, $disk, $rules, $options));
    }

    /**
     * 删除文件并返回统一响应。
     *
     * @param string|array<int, string> $paths
     */
    public function delete(string|array $paths, ?string $disk = null): JsonResponse
    {
        return $this->adapter()->toResponse($this->deleteResult($paths, $disk));
    }

    /**
     * @param array<string, mixed>|string $rules
     * @param array<string, mixed>        $options
     */
    public function uploadResult(
        string $field = 'file',
        ?string $disk = null,
        array|string $rules = [],
        array $options = []
    ): UploadResult {
        return $this->handleUpload($this->request->file($field), $field, $disk, $rules, $options, false);
    }

    /**
     * @param array<string, mixed>|string $rules
     * @param array<string, mixed>        $options
     */
    public function uploadManyResult(
        string $field = 'file',
        ?string $disk = null,
        array|string $rules = [],
        array $options = []
    ): UploadResult {
        return $this->handleUpload($this->request->file($field), $field, $disk, $rules, $options, true);
    }

    /**
     * @param string|array<int, string> $paths
     */
    public function deleteResult(string|array $paths, ?string $disk = null): UploadResult
    {
        try {
            $resolvedDisk = $disk ?? $this->defaultDisk();
            $filesystem = $this->resolveDisk($resolvedDisk);
            $isLocal = $filesystem instanceof Local;
            $deleted = [];
            $failed = [];

            foreach ((array) $paths as $path) {
                try {
                    $path = StoragePath::normalize($path, 'delete');

                    // 本地驱动对不存在的文件静默跳过，需先判存在；远程驱动直接 DELETE，按 404 判定
                    if ($isLocal && !$filesystem->fileExists($path)) {
                        $failed[$path] = '文件不存在';

                        continue;
                    }

                    $filesystem->delete($path);
                    $deleted[] = $path;
                } catch (UploadException $e) {
                    $failed[$path] = $e->responseMessage() ?? '文件路径不合法';
                } catch (Throwable $e) {
                    $this->logFailure('文件删除失败', $e, ['path' => $path, 'disk' => $resolvedDisk]);
                    $failed[$path] = $this->isNotFound($e) ? '文件不存在' : '删除失败';
                }
            }

            if ($failed !== []) {
                return UploadResult::error(['failed' => $failed], '文件删除失败', 400);
            }

            return UploadResult::success(['deleted' => $deleted], '删除成功');
        } catch (UploadException $e) {
            return $this->exceptionResult($e, '文件删除失败');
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
    ): UploadResult {
        try {
            $opts = UploadOptions::fromArray($options);

            if ($requireMultiple && (!is_array($files) || $files === [])) {
                return UploadResult::error(
                    [$field => '请选择多个上传文件'],
                    $this->message('error_message'),
                    400
                );
            }

            $normalized = $this->normalizeFiles($files);
            if ($normalized === []) {
                return UploadResult::error(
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
                return UploadResult::error([$field => $error], $this->message('error_message'), 400);
            }

            $securityError = $this->inspectFiles($normalized, $field);
            if ($securityError !== null) {
                return UploadResult::error([$field => $securityError], $this->message('error_message'), 400);
            }

            $resolvedDisk = $disk ?? $this->defaultDisk();
            $filesystem = $this->resolveDisk($resolvedDisk);
            $data = ($requireMultiple || is_array($files))
                ? $this->storeMany($normalized, $filesystem, $resolvedDisk, $opts)
                : $this->storeOne($normalized[0], $filesystem, $resolvedDisk, $opts);

            return UploadResult::success($data, $this->message('success_message'));
        } catch (UploadException $e) {
            return $this->exceptionResult($e, $this->message('fail_message'));
        } catch (Throwable $e) {
            $this->logFailure('文件上传失败', $e, ['field' => $field]);

            return UploadResult::fail($this->message('fail_message'), 500, $e);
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
     * @param list<File>|File           $files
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
            (new Validate())->failException()->check([$field => $files], [$field => $rule]);
        } catch (ValidateException $e) {
            return $e->getMessage();
        }

        return null;
    }

    /**
     * @param list<File> $files
     */
    private function inspectFiles(array $files, string $field): ?string
    {
        $policy = $this->securityPolicy();
        $inspector = $this->inspector ?? new FileInspector();

        foreach ($files as $file) {
            $error = $inspector->inspect($file, $policy);
            if ($error !== null) {
                $this->logFailure('上传文件安全校验未通过', new RuntimeException($error), [
                    'field' => $field,
                    'origin_name' => $file instanceof UploadedFile ? $file->getOriginalName() : $file->getBasename(),
                ]);

                return $error;
            }
        }

        return null;
    }

    private function securityPolicy(): SecurityPolicy
    {
        $config = $this->config->get('uploader', []);

        return SecurityPolicy::fromConfig(is_array($config) ? $config : []);
    }

    /**
     * @param array<string, bool> $used 本次请求内已分配的命名，用于避免同批覆盖
     * @return array<string, mixed>
     */
    private function storeOne(
        File $file,
        FilesystemDriver $filesystem,
        string $disk,
        UploadOptions $options,
        ?array &$used = null
    ): array {
        $nameRule = static function (File $current) use ($filesystem, $options, &$used): string {
            $base = self::baseName($current, $options->nameRule);
            $extension = self::extension($current);
            $candidate = $base;
            $suffix = 2;

            while (
                ($used !== null && isset($used[$candidate]))
                || (!$options->overwrite && self::pathExists(
                    $filesystem,
                    self::objectPath($options->directory, $candidate, $extension)
                ))
            ) {
                $candidate = $base.'-'.$suffix++;
            }

            if ($used !== null) {
                $used[$candidate] = true;
            }

            return $candidate;
        };

        $path = $filesystem->putFile($options->directory, $file, $nameRule, $options->write);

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
        $used = [];

        try {
            foreach ($files as $file) {
                $item = $this->storeOne($file, $filesystem, $disk, $options, $used);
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

    /** 复刻官方 File::hashName() 的主文件名计算，避免提前调用导致其缓存未去重的名称 */
    private static function baseName(File $file, string|Closure|null $rule): string
    {
        if ($rule instanceof Closure) {
            return StoragePath::normalizeName((string) $rule($file));
        }

        if (is_string($rule) && in_array($rule, hash_algos(), true)) {
            $hash = $file->hash($rule);
            if ($hash !== '') {
                return StoragePath::normalizeName(substr($hash, 0, 2).'/'.substr($hash, 2));
            }
        }

        if (is_string($rule) && is_callable($rule)) {
            return StoragePath::normalizeName((string) $rule());
        }

        return date('Ymd').'/'.md5(microtime(true).$file->getPathname());
    }

    private static function extension(File $file): string
    {
        $extension = $file instanceof UploadedFile ? $file->getOriginalExtension() : $file->getExtension();

        return str_replace('\\', '/', $extension);
    }

    private static function objectPath(string $directory, string $name, string $extension): string
    {
        $path = $directory === '' ? $name : $directory.'/'.$name;

        return $extension === '' ? $path : $path.'.'.$extension;
    }

    private static function pathExists(FilesystemDriver $filesystem, string $path): bool
    {
        try {
            return $filesystem->fileExists($path);
        } catch (Throwable) {
            return false;
        }
    }

    private function isNotFound(Throwable $e): bool
    {
        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            if ($current->getCode() === 404) {
                return true;
            }

            if (method_exists($current, 'getStatusCode') && $current->getStatusCode() === 404) {
                return true;
            }
        }

        return false;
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
                $attributes = null;
                if ($filesystem instanceof StorageAdapter) {
                    $objectAdapter = $filesystem->objectAdapter();
                    if ($objectAdapter instanceof MetadataProvider) {
                        try {
                            $attributes = $objectAdapter->metadata($path);
                        } catch (Throwable $e) {
                            $this->logFailure('读取远程文件元数据失败', $e, ['path' => $path, 'disk' => $disk]);
                        }
                    }
                }

                if ($attributes !== null) {
                    $data['size'] = $attributes->fileSize() ?? $file->getSize();
                    $data['mime'] = $attributes->mimeType() ?: $file->getMime();
                } else {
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
            $manager = $this->filesystem ?? Container::getInstance()->make(FilesystemManager::class);

            return $manager->disk($disk);
        } catch (InvalidArgumentException $e) {
            throw UploadException::diskNotFound($disk);
        }
    }

    private function defaultDisk(): string
    {
        return (string) ($this->config->get('uploader.default') ?: $this->config->get('filesystem.default') ?: '');
    }

    private function exceptionResult(UploadException $e, string $fallbackMessage): UploadResult
    {
        $message = $e->responseMessage() ?? $fallbackMessage;

        return $e->responseCode() >= 500
            ? UploadResult::fail($message, $e->responseCode(), $e)
            : UploadResult::error($e->errors(), $message, $e->responseCode());
    }

    private function adapter(): ResultAdapter
    {
        if ($this->adapter !== null) {
            return $this->adapter;
        }

        $adapter = Container::getInstance()->make(ResultAdapter::class);

        return $adapter instanceof ResultAdapter ? $adapter : new ThinkResponseAdapter();
    }

    /** @param array<string, mixed> $context */
    private function logFailure(string $message, Throwable $e, array $context = []): void
    {
        try {
            $this->logger?->error($message, $context + ['exception' => $e]);
        } catch (Throwable) {
            // 日志写入失败不应影响统一响应
        }
    }

    private function message(string $key): string
    {
        $response = (array) $this->config->get('uploader.response', []);
        $value = $response[$key] ?? null;

        if (is_string($value) && $value !== '') {
            return $value;
        }

        return match ($key) {
            'success_message' => '上传成功',
            'error_message'   => '上传参数校验失败',
            'fail_message'    => '文件上传失败',
            default           => '',
        };
    }
}
