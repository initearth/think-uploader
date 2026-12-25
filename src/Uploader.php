<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader;

use Closure;
use Initearth\ThinkResponse\facade\Response;
use Initearth\ThinkResponse\http\JsonResponse;
use Initearth\ThinkUploader\exception\UploadException;
use think\Container;
use think\helper\Arr;
use think\helper\Str;
use think\Manager;
use think\Request;

/**
 * 上传管理器：按磁盘读取配置并驱动对应的存储驱动。
 *
 * @method bool exists(string $path)
 * @method bool missing(string $path)
 * @method bool fileExists(string $path)
 * @method string|false mimeType(string $path)
 * @method int size(string $path)
 * @method string url(string $path)
 * @method array<int, string> files(?string $directory = null, bool $recursive = false)
 * @method array<int, string> allFiles(?string $directory = null)
 * @method bool delete(string|array $paths)
 * @method JsonResponse deleteResponse(string|array $paths)
 */
class Uploader extends Manager
{
    protected $namespace = '\\Initearth\\ThinkUploader\\driver\\';

    /** @var array<string, Closure> */
    protected array $customCreators = [];

    public function disk(?string $name = null): Driver
    {
        return $this->driver($name);
    }

    public function cloud(?string $name = null): Driver
    {
        return $this->driver($name);
    }

    /**
     * 从当前请求读取上传文件，校验后保存并返回统一响应。
     *
     * @param array<string, mixed> $rules   本次上传的校验规则（覆盖配置）
     * @param array<string, mixed> $options directory / name / name_rule / visibility / write / validate
     */
    public function upload(string $field, ?string $disk = null, array $rules = [], array $options = []): JsonResponse
    {
        try {
            $driver = $this->disk($disk);
            $request = Container::getInstance()->make('request');
            if (!$request instanceof Request) {
                return Response::error([$field => '请求对象不可用'], '上传参数校验失败', 400);
            }

            $file = $request->file($field);
            if (!$file instanceof \think\File) {
                return Response::error([$field => '请选择上传文件'], '上传参数校验失败', 400);
            }

            $options['validate'] = array_merge($rules, $options['validate'] ?? []);

            return $driver->upload($file, (string) ($options['directory'] ?? ''), $options['name'] ?? null, $options);
        } catch (UploadException $e) {
            return $e->responseCode() >= 500
                ? Response::fail($e->errors(), $e->responseMessage(), $e->responseCode())
                : Response::error($e->errors(), $e->responseMessage(), $e->responseCode());
        }
    }

    public function getConfig(?string $name = null, mixed $default = null): mixed
    {
        if ($name === null) {
            $config = $this->app->config->get('uploader', []);

            return is_array($config) ? $config : [];
        }

        return $this->app->config->get('uploader.' . $name, $default);
    }

    public function getDiskConfig(string $disk, ?string $name = null, mixed $default = null): mixed
    {
        $config = $this->getConfig('disks.' . $disk);
        if (!is_array($config) || $config === []) {
            throw UploadException::diskNotFound($disk);
        }

        return $name === null ? $config : Arr::get($config, $name, $default);
    }

    public function getDefaultDriver(): string
    {
        return (string) ($this->getConfig('default', 'local'));
    }

    public function extend(string $driver, Closure $callback): static
    {
        $this->customCreators[$driver] = $callback;

        return $this;
    }

    /** @param array<int, mixed> $parameters */
    public function __call($method, $parameters): mixed
    {
        return $this->driver()->$method(...$parameters);
    }

    protected function resolveType(string $name): string
    {
        return (string) $this->getDiskConfig($name, 'type', 'local');
    }

    /** @return array<string, mixed> */
    protected function resolveConfig(string $name): array
    {
        $config = (array) $this->getDiskConfig($name);
        $global = $this->getConfig();
        $globalValidate = is_array($global['validate'] ?? null) ? $global['validate'] : [];
        $globalResponse = is_array($global['response'] ?? null) ? $global['response'] : [];
        $diskValidate = is_array($config['validate'] ?? null) ? $config['validate'] : [];
        $diskResponse = is_array($config['response'] ?? null) ? $config['response'] : [];

        $config['name'] = $name;
        $config['validate'] = array_merge($globalValidate, $diskValidate);
        $config['response'] = array_merge($globalResponse, $diskResponse);

        return $config;
    }

    protected function createDriver(string $name): Driver
    {
        $type = $this->resolveType($name);
        $config = $this->resolveConfig($name);

        foreach ([$type, $name] as $key) {
            if (isset($this->customCreators[$key])) {
                $driver = ($this->customCreators[$key])($this->app, $config);
                if (!$driver instanceof Driver) {
                    throw new UploadException('自定义驱动必须返回 ' . Driver::class . ' 实例', 500, '存储驱动配置错误');
                }

                return $driver;
            }
        }

        $class = $this->namespace . Str::studly($type);
        if (!class_exists($class)) {
            throw new UploadException(sprintf('Unsupported upload driver [%s].', $type), 500, '不支持的存储驱动');
        }

        return $this->app->invokeClass($class, [$config]);
    }
}
