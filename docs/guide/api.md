# API 参考

## 门面 `Initearth\ThinkUploader\facade\Uploader`

| 方法 | 返回类型 | 说明 |
| --- | --- | --- |
| `upload(string $field = 'file', ?string $disk = null, array\|string $rules = [], array $options = []): JsonResponse` | `JsonResponse` | 从当前请求读取单/多文件，校验后保存并返回统一响应 |
| `uploadMany(string $field = 'file', ?string $disk = null, array\|string $rules = [], array $options = []): JsonResponse` | `JsonResponse` | 要求多文件，返回 `data.files` 列表 |
| `delete(string\|array $paths, ?string $disk = null): JsonResponse` | `JsonResponse` | 删除文件并返回统一响应；任一路径不存在或删除失败时返回 `error` |

### `upload()` / `uploadMany()` 参数

```php
Uploader::upload(
    string $field = 'file',         // 表单字段名
    ?string $disk = null,           // 磁盘名称，null 使用 config/uploader.php 的 default
    array|string $rules = [],       // ThinkPHP 原生文件校验规则，留空使用配置 rules
    array $options = []             // directory / name_rule / write / validate
): JsonResponse
```

`$options` 支持：

| 键 | 说明 |
| --- | --- |
| `directory` | 保存子目录，如 `'images/2026'` |
| `name_rule` | 透传给官方 `Filesystem::putFile()` 的命名规则，支持 hash 算法名或闭包 |
| `write` | 透传给 `putFile()` 的写入选项数组 |
| `validate` | 单次上传的校验规则，优先于 `$rules` |

`$options` 由 `Initearth\ThinkUploader\Value\UploadOptions` 值对象解析，包含未知键或无效的 `name_rule` 会返回 400 错误（`error.options`）。多文件写入中途失败时会自动删除已写入文件并回滚。

`Uploader` 构造函数支持注入 `Psr\Log\LoggerInterface`（容器默认绑定 `think\Log`）：上传、删除、URL 生成及回滚失败时记录日志，未知异常的原始消息不会返回给客户端。

### 响应数据

- 单文件：`data` 包含 `path`、`url`、`name`、`origin_name`、`size`、`mime`、`disk`；
- 多文件：`data` 包含 `files`（每项结构同上）与 `count`；
- 删除：`data` 包含 `deleted` 路径数组。

可通过 `config/uploader.php` 的 `response.include_url` / `include_meta` 控制字段。

## 异常 `Initearth\ThinkUploader\exception\UploadException`

继承 `RuntimeException`，实现 `Initearth\ThinkResponse\contract\ResponsiveException`：

| 方法 | 说明 |
| --- | --- |
| `responseCode(): int` | 统一响应业务码（默认 `500`） |
| `responseMessage(): ?string` | 对外展示的消息 |
| `errors(): mixed` | 错误明细 |

静态构造器：`writeFailed(?Throwable $previous = null)`、`diskNotFound(string $disk)`、`missingDriverPackage(string $driver, string $package)`、`invalidOptions(array $keys)`、`invalidFiles(string $field)`。

4xx 异常映射为 `error` 响应，5xx 异常映射为 `fail` 响应，与 `initearth/think-response` 异常处理器保持一致。

## 底层服务类 `Initearth\ThinkUploader\Uploader`

可通过容器注入使用，方法签名与门面一致：

```php
use Initearth\ThinkUploader\Uploader;

public function store(Uploader $uploader)
{
    return $uploader->upload('image');
}
```
