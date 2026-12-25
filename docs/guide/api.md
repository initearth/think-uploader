# API 参考

## 门面 `Initearth\ThinkUploader\facade\Uploader`

| 方法 | 返回类型 | 说明 |
| --- | --- | --- |
| `disk(?string $name = null)` | `Driver` | 获取指定磁盘驱动，默认使用 `uploader.default` |
| `cloud(?string $name = null)` | `Driver` | `disk()` 的别名 |
| `upload(string $field, ?string $disk = null, array $rules = [], array $options = [])` | `JsonResponse` | 从当前请求读取上传文件并返回统一响应 |
| `extend(string $driver, Closure $callback)` | `static` | 注册自定义驱动创建器 |
| `getConfig(?string $name = null, mixed $default = null)` | `mixed` | 读取 `uploader` 配置 |
| `getDiskConfig(string $disk, ?string $name = null, mixed $default = null)` | `mixed` | 读取指定磁盘配置 |
| `getDefaultDriver()` | `string` | 默认磁盘名称 |

门面未列出的方法会透传到当前默认磁盘的 `Driver` 实例。

### `upload()` 参数

```php
Uploader::upload(
    string $field,          // 表单字段名，如 'image'
    ?string $disk = null,   // 磁盘名称，null 使用默认磁盘
    array $rules = [],      // 校验规则：size / ext / mime
    array $options = []     // directory / name / name_rule / visibility / write / validate
): JsonResponse
```

`$options` 支持：

| 键 | 说明 |
| --- | --- |
| `directory` | 保存子目录，如 `'images/2026'` |
| `name` | 指定文件名，省略时按 `name_rule` 自动生成 |
| `name_rule` | `hash` 算法名、闭包或可调用对象；默认按日期目录 + MD5 生成 |
| `visibility` | 写入可见性（`public` / `private`） |
| `write` | 透传给 Flysystem 的附加写入选项 |
| `validate` | 单次上传的校验规则，可与 `$rules` 合并使用 |

## 驱动 `Initearth\ThinkUploader\Driver`

### 统一响应方法

| 方法 | 说明 |
| --- | --- |
| `upload(File\|UploadedFile\|string $file, string $directory = '', ?string $name = null, array $options = []): JsonResponse` | 校验并保存文件，返回统一上传响应 |
| `deleteResponse(string\|array $paths): JsonResponse` | 删除文件并返回统一响应；任一路径不存在或删除失败时返回 `error` |

### 文件与目录操作

| 方法 | 说明 |
| --- | --- |
| `put(string $path, mixed $contents, array\|string $options = []): bool` | 写入字符串、资源、`StreamInterface` 或 `File` |
| `putFile(string $path, File\|string $file, $rule = null, array $options = []): string\|false` | 自动命名并保存，成功返回路径 |
| `putFileAs(string $path, File $file, string $name, array $options = []): string\|false` | 指定文件名保存，成功返回路径 |
| `write(string $path, string $contents, array $options = []): bool` | 写入字符串 |
| `writeStream(string $path, $resource, array $options = []): bool` | 写入流资源 |
| `get(string $path): ?string` | 读取文件内容 |
| `readStream(string $path): resource\|null` | 获取读取流 |
| `exists(string $path): bool` / `missing(string $path): bool` | 判断路径是否存在 / 缺失 |
| `fileExists` / `fileMissing` / `directoryExists` / `directoryMissing` | 分别判断文件与目录 |
| `size(string $path): int` | 文件大小（字节） |
| `mimeType(string $path): string\|false` | MIME 类型 |
| `lastModified(string $path): int` | 最后修改时间戳 |
| `url(string $path): string` | 文件访问 URL |
| `path(string $path): string` | 带前缀的完整路径 |
| `delete(string\|array $paths): bool` | 删除一个或多个文件 |
| `copy(string $from, string $to): bool` / `move(string $from, string $to): bool` | 复制 / 移动 |
| `prepend` / `append` | 在文件开头 / 末尾追加内容 |
| `files(?string $directory = null, bool $recursive = false): array` / `allFiles` | 列出文件 |
| `directories(?string $directory = null, bool $recursive = false): array` / `allDirectories` | 列出目录 |
| `makeDirectory(string $path): bool` / `deleteDirectory(string $directory): bool` | 创建 / 删除目录 |
| `getVisibility(string $path): string` / `setVisibility(string $path, string $visibility): bool` | 可见性 |
| `response(string $path, ?string $name = null, array $headers = [], string $disposition = 'inline'): StreamedResponse` | 生成流式响应 |
| `download(string $path, ?string $name = null, array $headers = []): StreamedResponse` | 生成附件下载流式响应 |
| `getDriver(): Filesystem` / `getAdapter(): FilesystemAdapter` | 获取底层 Flysystem 实例 |

未定义的方法会透传给底层 `League\Flysystem\Filesystem`。

## 异常 `Initearth\ThinkUploader\exception\UploadException`

继承 `RuntimeException`，实现 `Initearth\ThinkResponse\contract\ResponsiveException`：

| 方法 | 说明 |
| --- | --- |
| `responseCode(): int` | 统一响应业务码（默认 `400`） |
| `responseMessage(): ?string` | 对外展示的消息 |
| `errors(): mixed` | 错误明细 |

静态构造器：

- `validationFailed(array $errors, string $message = '上传参数校验失败')`
- `diskNotFound(string $disk)`
- `missingDriverPackage(string $driver, string $package)`
- `writeFailed(string $message = '文件上传失败', ?Throwable $previous = null)`

## 校验器 `Initearth\ThinkUploader\UploadValidator`

```php
public function validate(File $file, array $rules): array
```

返回 `字段 => 错误描述` 映射，空数组表示通过。规则键：`size`（字节）、`ext`（字符串或数组）、`mime`（字符串或数组）。
