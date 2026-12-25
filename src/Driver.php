<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader;

use Initearth\ThinkResponse\facade\Response;
use Initearth\ThinkResponse\http\JsonResponse;
use Initearth\ThinkUploader\exception\UploadException;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\Ftp\FtpAdapter;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\PathPrefixer;
use League\Flysystem\PathPrefixing\PathPrefixedAdapter;
use League\Flysystem\PhpseclibV3\SftpAdapter;
use League\Flysystem\ReadOnly\ReadOnlyFilesystemAdapter;
use League\Flysystem\StorageAttributes;
use League\Flysystem\UnableToCopyFile;
use League\Flysystem\UnableToCreateDirectory;
use League\Flysystem\UnableToDeleteDirectory;
use League\Flysystem\UnableToDeleteFile;
use League\Flysystem\UnableToMoveFile;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToRetrieveMetadata;
use League\Flysystem\UnableToSetVisibility;
use League\Flysystem\UnableToWriteFile;
use League\Flysystem\Visibility;
use Psr\Http\Message\StreamInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;
use think\file\UploadedFile;
use think\File;
use think\helper\Arr;
use Throwable;
use voku\helper\ASCII;

/**
 * 存储驱动基类：封装 Flysystem 文件操作，并提供基于 think-response 的统一上传响应。
 */
abstract class Driver
{
    /** @var array<string, mixed> */
    protected array $config = [];

    protected FilesystemAdapter $adapter;

    protected Filesystem $filesystem;

    protected PathPrefixer $prefixer;

    /** @param array<string, mixed> $config */
    public function __construct(array $config = [])
    {
        $this->config = array_replace_recursive($this->config, $config);

        $separator = (string) ($config['directory_separator'] ?? DIRECTORY_SEPARATOR);
        $this->prefixer = new PathPrefixer((string) ($config['root'] ?? ''), $separator);

        if (isset($config['prefix'])) {
            $this->prefixer = new PathPrefixer($this->prefixer->prefixPath((string) $config['prefix']), $separator);
        }

        $this->adapter = $this->createAdapter();
        $this->filesystem = $this->createFilesystem($this->adapter, $this->config);
    }

    abstract protected function createAdapter(): FilesystemAdapter;

    /** @param array<string, mixed> $config */
    protected function createFilesystem(FilesystemAdapter $adapter, array $config): Filesystem
    {
        if (($config['read_only'] ?? false) === true && class_exists(ReadOnlyFilesystemAdapter::class)) {
            $adapter = new ReadOnlyFilesystemAdapter($adapter);
        }

        if (!empty($config['path_prefix']) && class_exists(PathPrefixedAdapter::class)) {
            $adapter = new PathPrefixedAdapter($adapter, (string) $config['path_prefix']);
        }

        return new Filesystem($adapter, Arr::only($config, [
            'directory_visibility',
            'disable_asserts',
            'temporary_url',
            'url',
            'visibility',
        ]));
    }

    public function path(string $path): string
    {
        return $this->prefixer->prefixPath($path);
    }

    protected function concatPathToUrl(string $url, string $path): string
    {
        return rtrim($url, '/') . '/' . ltrim($path, '/');
    }

    public function exists(string $path): bool
    {
        return $this->filesystem->has($path);
    }

    public function missing(string $path): bool
    {
        return !$this->exists($path);
    }

    public function fileExists(string $path): bool
    {
        return $this->filesystem->fileExists($path);
    }

    public function fileMissing(string $path): bool
    {
        return !$this->fileExists($path);
    }

    public function directoryExists(string $path): bool
    {
        return $this->filesystem->directoryExists($path);
    }

    public function directoryMissing(string $path): bool
    {
        return !$this->directoryExists($path);
    }

    public function get(string $path): ?string
    {
        try {
            return $this->filesystem->read($path);
        } catch (UnableToReadFile $e) {
            throw_if($this->throwsExceptions(), $e);
        }

        return null;
    }

    /**
     * @param array<string, string> $headers
     */
    public function response(string $path, ?string $name = null, array $headers = [], string $disposition = 'inline'): StreamedResponse
    {
        $response = new StreamedResponse();

        if (!array_key_exists('Content-Type', $headers)) {
            $headers['Content-Type'] = (string) $this->mimeType($path);
        }

        if (!array_key_exists('Content-Length', $headers)) {
            $headers['Content-Length'] = (string) $this->size($path);
        }

        if (!array_key_exists('Content-Disposition', $headers)) {
            $filename = $name ?? basename($path);
            $headers['Content-Disposition'] = $response->headers->makeDisposition(
                $disposition,
                $filename,
                $this->fallbackName($filename)
            );
        }

        $response->headers->replace($headers);
        $response->setCallback(function () use ($path): void {
            $stream = $this->readStream($path);
            if (is_resource($stream)) {
                fpassthru($stream);
                fclose($stream);
            }
        });

        return $response;
    }

    /** @param array<string, string> $headers */
    public function download(string $path, ?string $name = null, array $headers = []): StreamedResponse
    {
        return $this->response($path, $name, $headers, 'attachment');
    }

    protected function fallbackName(string $name): string
    {
        if (class_exists(ASCII::class)) {
            return str_replace('%', '', ASCII::to_ascii($name, 'en'));
        }

        return preg_replace('/[^a-zA-Z0-9._-]/', '', $name) ?: 'file';
    }

    public function getVisibility(string $path): string
    {
        return $this->filesystem->visibility($path) === Visibility::PUBLIC ? 'public' : 'private';
    }

    public function setVisibility(string $path, string $visibility): bool
    {
        try {
            $this->filesystem->setVisibility($path, $visibility);
        } catch (UnableToSetVisibility $e) {
            throw_if($this->throwsExceptions(), $e);

            return false;
        }

        return true;
    }

    public function prepend(string $path, string $data, string $separator = PHP_EOL): bool
    {
        return $this->put(
            $path,
            $this->fileExists($path) ? $data . $separator . $this->get($path) : $data
        );
    }

    public function append(string $path, string $data, string $separator = PHP_EOL): bool
    {
        return $this->put(
            $path,
            $this->fileExists($path) ? $this->get($path) . $separator . $data : $data
        );
    }

    /** @param string|array<int, string> $paths */
    public function delete(string|array $paths): bool
    {
        $paths = is_array($paths) ? $paths : func_get_args();
        $success = true;

        foreach ($paths as $path) {
            try {
                $this->filesystem->delete($path);
            } catch (UnableToDeleteFile $e) {
                throw_if($this->throwsExceptions(), $e);
                $success = false;
            }
        }

        return $success;
    }

    public function copy(string $from, string $to): bool
    {
        try {
            $this->filesystem->copy($from, $to);
        } catch (UnableToCopyFile $e) {
            throw_if($this->throwsExceptions(), $e);

            return false;
        }

        return true;
    }

    public function move(string $from, string $to): bool
    {
        try {
            $this->filesystem->move($from, $to);
        } catch (UnableToMoveFile $e) {
            throw_if($this->throwsExceptions(), $e);

            return false;
        }

        return true;
    }

    public function size(string $path): int
    {
        return $this->filesystem->fileSize($path);
    }

    public function mimeType(string $path): string|false
    {
        try {
            return $this->filesystem->mimeType($path);
        } catch (UnableToRetrieveMetadata $e) {
            throw_if($this->throwsExceptions(), $e);
        }

        return false;
    }

    public function lastModified(string $path): int
    {
        return $this->filesystem->lastModified($path);
    }

    /** @return resource|null */
    public function readStream(string $path)
    {
        try {
            return $this->filesystem->readStream($path);
        } catch (UnableToReadFile $e) {
            throw_if($this->throwsExceptions(), $e);
        }

        return null;
    }

    /**
     * @param resource $resource
     * @param array<string, mixed> $options
     */
    public function writeStream(string $path, $resource, array $options = []): bool
    {
        try {
            $this->filesystem->writeStream($path, $resource, $options);
        } catch (UnableToWriteFile | UnableToSetVisibility $e) {
            throw_if($this->throwsExceptions(), $e);

            return false;
        }

        return true;
    }

    protected function getLocalUrl(string $path): string
    {
        return isset($this->config['url'])
            ? $this->concatPathToUrl((string) $this->config['url'], $path)
            : $path;
    }

    public function url(string $path): string
    {
        $adapter = $this->adapter;

        if (method_exists($adapter, 'getUrl')) {
            return (string) $adapter->getUrl($path);
        }

        if (method_exists($this->filesystem, 'getUrl')) {
            return (string) $this->filesystem->getUrl($path);
        }

        if ($adapter instanceof SftpAdapter || $adapter instanceof FtpAdapter) {
            return $this->getFtpUrl($path);
        }

        if ($adapter instanceof LocalFilesystemAdapter) {
            return $this->getLocalUrl($path);
        }

        if (method_exists($this, 'getUrl')) {
            return $this->getUrl($path);
        }

        throw new UploadException('当前存储驱动不支持获取文件 URL', 500, '存储驱动不支持 URL');
    }

    protected function getFtpUrl(string $path): string
    {
        return isset($this->config['url'])
            ? $this->concatPathToUrl((string) $this->config['url'], $path)
            : $path;
    }

    protected function replaceBaseUrl(object $uri, string $url): object
    {
        $parsed = parse_url($url);
        if (!is_array($parsed)) {
            return $uri;
        }

        return $uri
            ->withScheme($parsed['scheme'] ?? null)
            ->withHost($parsed['host'] ?? null)
            ->withPort($parsed['port'] ?? null);
    }

    public function getDriver(): Filesystem
    {
        return $this->filesystem;
    }

    public function getAdapter(): FilesystemAdapter
    {
        return $this->adapter;
    }

    /** @param array<string, mixed> $options */
    public function putFile(string $path, File|string $file, string|\Closure|null $rule = null, array $options = []): string|false
    {
        $file = is_string($file) ? new File($file) : $file;

        return $this->putFileAs($path, $file, $this->normalizePath($file->hashName($rule)), $options);
    }

    /** @param array<string, mixed> $options */
    public function putFileAs(string $path, File $file, string $name, array $options = []): string|false
    {
        $stream = fopen($file->getRealPath(), 'r');
        if ($stream === false) {
            return false;
        }

        $target = $this->normalizePath(trim($path . '/' . $name, '/'));

        try {
            return $this->put($target, $stream, $options) ? $target : false;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /** @param array<string, mixed>|string $options */
    public function put(string $path, mixed $contents, array|string $options = []): bool
    {
        $options = is_string($options) ? ['visibility' => $options] : $options;

        if ($contents instanceof File) {
            $directory = dirname($path);

            return $this->putFileAs($directory === '.' ? '' : $directory, $contents, basename($path), $options) !== false;
        }

        try {
            if ($contents instanceof StreamInterface) {
                return $this->writeStream($path, $contents->detach(), $options);
            }

            $result = is_resource($contents)
                ? $this->writeStream($path, $contents, $options)
                : $this->write($path, (string) $contents, $options);

            if ($result === false) {
                return false;
            }
        } catch (UnableToWriteFile | UnableToSetVisibility $e) {
            throw_if($this->throwsExceptions(), $e);

            return false;
        }

        return true;
    }

    /** @param array<string, mixed> $options */
    public function write(string $path, string $contents, array $options = []): bool
    {
        try {
            $this->filesystem->write($path, $contents, $options);
        } catch (UnableToWriteFile | UnableToSetVisibility $e) {
            throw_if($this->throwsExceptions(), $e);

            return false;
        }

        return true;
    }

    /** @return array<int, string> */
    public function files(?string $directory = null, bool $recursive = false): array
    {
        return $this->filesystem->listContents($directory ?? '', $recursive)
            ->filter(static fn (StorageAttributes $attributes): bool => $attributes->isFile())
            ->sortByPath()
            ->map(static fn (StorageAttributes $attributes): string => $attributes->path())
            ->toArray();
    }

    /** @return array<int, string> */
    public function allFiles(?string $directory = null): array
    {
        return $this->files($directory, true);
    }

    /** @return array<int, string> */
    public function directories(?string $directory = null, bool $recursive = false): array
    {
        return $this->filesystem->listContents($directory ?? '', $recursive)
            ->filter(static fn (StorageAttributes $attributes): bool => $attributes->isDir())
            ->map(static fn (StorageAttributes $attributes): string => $attributes->path())
            ->toArray();
    }

    /** @return array<int, string> */
    public function allDirectories(?string $directory = null): array
    {
        return $this->directories($directory, true);
    }

    public function makeDirectory(string $path): bool
    {
        try {
            $this->filesystem->createDirectory($path);
        } catch (UnableToCreateDirectory | UnableToSetVisibility $e) {
            throw_if($this->throwsExceptions(), $e);

            return false;
        }

        return true;
    }

    public function deleteDirectory(string $directory): bool
    {
        try {
            $this->filesystem->deleteDirectory($directory);
        } catch (UnableToDeleteDirectory $e) {
            throw_if($this->throwsExceptions(), $e);

            return false;
        }

        return true;
    }

    /**
     * 上传文件并通过 initearth/think-response 返回统一响应。
     *
     * @param array<string, mixed> $options validate / name_rule / visibility / write
     */
    public function upload(File|UploadedFile|string $file, string $directory = '', ?string $name = null, array $options = []): JsonResponse
    {
        $responseConfig = $this->config['response'] ?? [];
        $successMessage = (string) ($responseConfig['success_message'] ?? '上传成功');
        $errorMessage = (string) ($responseConfig['error_message'] ?? '上传参数校验失败');
        $failMessage = (string) ($responseConfig['fail_message'] ?? '文件上传失败');

        try {
            if (is_string($file)) {
                if (!is_file($file)) {
                    return Response::error(['file' => '文件不存在'], $errorMessage, 400);
                }

                $file = new File($file);
            }

            $rules = array_merge($this->config['validate'] ?? [], $options['validate'] ?? []);
            $errors = (new UploadValidator())->validate($file, $rules);
            if ($errors !== []) {
                return Response::error($errors, $errorMessage, 400);
            }

            $filename = $name ?? $this->generateFilename($file, $options['name_rule'] ?? null);
            $path = $this->normalizePath(trim($directory . '/' . $filename, '/'));

            $writeOptions = (array) ($options['write'] ?? []);
            if (isset($options['visibility'])) {
                $writeOptions['visibility'] = $options['visibility'];
            }

            $stream = fopen($file->getRealPath(), 'r');
            if ($stream === false) {
                return Response::fail(['file' => '无法读取上传文件'], $failMessage, 500);
            }

            try {
                $written = $this->put($path, $stream, $writeOptions);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            if (!$written) {
                return Response::fail(['path' => $path], $failMessage, 500);
            }

            return Response::success($this->buildUploadPayload($path, $file, $responseConfig), $successMessage);
        } catch (UploadException $e) {
            if ($this->throwsExceptions()) {
                throw $e;
            }

            return $e->responseCode() >= 500
                ? Response::fail($e->errors(), $e->responseMessage() ?? $failMessage, $e->responseCode())
                : Response::error($e->errors(), $e->responseMessage() ?? $errorMessage, $e->responseCode());
        } catch (Throwable $e) {
            if ($this->throwsExceptions()) {
                throw $e;
            }

            return Response::fail(['error' => $e->getMessage()], $failMessage, 500);
        }
    }

    /**
     * 删除文件并通过 initearth/think-response 返回统一响应。
     *
     * @param string|array<int, string> $paths
     */
    public function deleteResponse(string|array $paths): JsonResponse
    {
        $deleted = [];
        $failed = [];

        foreach ((array) $paths as $path) {
            try {
                if (!$this->fileExists($path)) {
                    $failed[$path] = '文件不存在';

                    continue;
                }

                if ($this->delete($path)) {
                    $deleted[] = $path;
                } else {
                    $failed[$path] = '文件删除失败';
                }
            } catch (Throwable $e) {
                $failed[$path] = $e->getMessage();
            }
        }

        if ($failed !== []) {
            return Response::error(['failed' => $failed], '文件删除失败', 400);
        }

        return Response::success(['deleted' => $deleted], '删除成功');
    }

    /** @param array<string, mixed> $responseConfig */
    protected function buildUploadPayload(string $path, File $file, array $responseConfig): array
    {
        $payload = ['path' => $path];

        if (($responseConfig['include_url'] ?? true) !== false) {
            try {
                $payload['url'] = $this->url($path);
            } catch (Throwable) {
                $payload['url'] = null;
            }
        }

        $payload['name'] = basename($path);
        if ($file instanceof UploadedFile) {
            $payload['origin_name'] = $file->getOriginalName();
        }

        if (($responseConfig['include_meta'] ?? true) !== false) {
            try {
                $payload['size'] = $this->size($path);
            } catch (Throwable) {
                $payload['size'] = $file->getSize();
            }

            try {
                $payload['mime'] = $this->mimeType($path) ?: $file->getMime();
            } catch (Throwable) {
                $payload['mime'] = $file->getMime();
            }
        }

        if (isset($this->config['name']) && is_string($this->config['name'])) {
            $payload['disk'] = $this->config['name'];
        }

        return $payload;
    }

    protected function generateFilename(File $file, string|\Closure|null $rule = null): string
    {
        return $this->normalizePath($file->hashName($rule));
    }

    protected function normalizePath(string $path): string
    {
        return str_replace('\\', '/', $path);
    }

    protected function throwsExceptions(): bool
    {
        return (bool) ($this->config['throw'] ?? false);
    }

    protected function requirePackage(string $driver, string $package, string $class): void
    {
        if (!class_exists($class)) {
            throw UploadException::missingDriverPackage($driver, $package);
        }
    }

    /** @param array<int, mixed> $parameters */
    public function __call(string $method, array $parameters): mixed
    {
        return $this->filesystem->$method(...$parameters);
    }
}
