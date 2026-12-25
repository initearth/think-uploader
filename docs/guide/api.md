# API 参考

## 门面 `Initearth\ThinkUploader\facade\Uploader`

| 方法 | 说明 |
| --- | --- |
| `upload(string $field = 'file', ?string $disk = null, array\|string $rules = [], array $options = []): JsonResponse` | 读取单/多文件，校验后写入存储并返回统一响应 |
| `uploadMany(string $field = 'file', ?string $disk = null, array\|string $rules = [], array $options = []): JsonResponse` | 要求多文件，返回 `data.files` 列表与 `data.count` |
| `delete(string\|array<int, string> $paths, ?string $disk = null): JsonResponse` | 删除一个或多个文件，任一路径不存在或删除失败返回 400 `error` |

底层服务类 `Initearth\ThinkUploader\Uploader` 的方法签名与门面一致，支持容器注入：

```php
use Initearth\ThinkUploader\Uploader;

public function store(Uploader $uploader)
{
    return $uploader->upload('image');
}
```

构造函数为 `__construct(Config $config, Request $request, ?LoggerInterface $logger = null)`。可选日志器由容器解析（默认 `think\Log`），在上传、删除、URL 生成及回滚失败时记录日志。

## 上传选项 `$options`

由 `Initearth\ThinkUploader\Value\UploadOptions` 值对象解析，仅接受以下键：

| 键 | 类型 | 说明 |
| --- | --- | --- |
| `directory` | `string` | 保存子目录，如 `'images/2026'`；前后 `/` 会自动去除，`\` 会转为 `/` |
| `name_rule` | `string\|Closure` | 透传给官方 `Filesystem::putFile()` 的命名规则，支持 hash 算法名或闭包 |
| `write` | `array` | 透传给 `putFile()` 的写入选项数组 |
| `validate` | `array\|string` | 单次上传的校验规则，优先于 `$rules` 与配置 `rules` |

包含未知键或无效的 `name_rule` 会返回 400 错误（`error.options`）。

多文件写入中途失败时，会删除本次已写入的所有路径（清理失败会记录日志），然后返回失败响应。

## 响应数据

- 单文件：`data` 包含 `path`、`url`、`name`、`origin_name`、`size`、`mime`、`disk`；
- 多文件：`data` 包含 `files`（每项结构同上）与 `count`；
- 删除：`data` 包含 `deleted` 路径数组。

`url`、`size`、`mime` 分别受 `response.include_url` 与 `response.include_meta` 控制，详见 [统一响应](/guide/response)。

## 异常 `Initearth\ThinkUploader\exception\UploadException`

继承 `RuntimeException`，实现 `Initearth\ThinkResponse\contract\ResponsiveException`：

| 方法 | 说明 |
| --- | --- |
| `responseCode(): int` | 统一响应业务码（默认 `500`） |
| `responseMessage(): ?string` | 对外展示的消息 |
| `errors(): mixed` | 错误明细 |

静态构造器：

| 方法 | 业务码 | 用途 |
| --- | --- | --- |
| `writeFailed(?Throwable $previous = null)` | 500 | 写入失败 |
| `diskNotFound(string $disk)` | 400 | 磁盘不存在 |
| `missingDriverPackage(string $driver, string $package)` | 500 | 可选驱动依赖未安装 |
| `invalidOptions(array $keys)` | 400 | 上传选项非法 |
| `invalidFiles(string $field)` | 400 | 文件数组中混入非法元素 |

在 `Uploader` 内部，4xx 异常映射为 `error` 响应，5xx 异常映射为 `fail` 响应；未知异常仅记录日志，返回通用 `fail_message`，不会把原始异常消息暴露给客户端。宿主开启 `initearth/think-response` 异常处理器后，直接抛出的 `UploadException` 也会被统一格式化。
