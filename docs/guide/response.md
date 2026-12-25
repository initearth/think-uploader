# 统一响应

`Uploader::upload()`、`uploadMany()`、`delete()` 均返回 `Initearth\ThinkResponse\http\JsonResponse`，统一包含 `status`、`code`、`message`、`data`、`error` 五个字段。

## 成功响应

```json
{
  "status": "success",
  "code": 200,
  "message": "上传成功",
  "data": {
    "path": "images/20261225/abc.png",
    "url": "/storage/images/20261225/abc.png",
    "name": "abc.png",
    "origin_name": "avatar.png",
    "size": 20480,
    "mime": "image/png",
    "disk": "initearth"
  },
  "error": {}
}
```

| `data` 字段 | 说明 |
| --- | --- |
| `path` | 相对于磁盘根目录的存储路径，统一使用 `/` 分隔 |
| `url` | 文件访问 URL；由 `response.include_url` 控制，无法生成时为 `null` |
| `name` | 生成后的文件名（`basename(path)`） |
| `origin_name` | 原始文件名，仅上传 `UploadedFile` 时存在 |
| `size` / `mime` | 文件元数据；由 `response.include_meta` 控制 |
| `disk` | 当前使用的磁盘名 |

多文件响应中 `data` 为 `{"files": [{ ... }, { ... }], "count": 2}`；删除响应中 `data` 为 `{"deleted": ["images/20261225/abc.png"]}`。

## 校验与参数错误（error）

由 ThinkPHP 原生 `validate()` 或选项校验触发，HTTP 400、`status: error`：

```json
{
  "status": "error",
  "code": 400,
  "message": "上传参数校验失败",
  "data": {},
  "error": {
    "image": "image 文件大小不能超过 5MB"
  }
}
```

`error` 的键为表单字段名或 `disk` / `options`；规则见 [配置](/guide/config)。

## 存储与运行错误（fail）

- 写入失败、可选驱动依赖未安装等 5xx 异常由 `Response::fail()` 输出 HTTP 500、`status: fail`；缺少依赖时 `error.driver` 与 `error.package` 给出安装提示。
- 未知异常仅通过 `Psr\Log\LoggerInterface` 记录日志，客户端只收到 `response.fail_message`，不泄露 SDK 凭据或内部异常消息。

## 异常处理器集成

`UploadException` 实现 `Initearth\ThinkResponse\contract\ResponsiveException`，提供 `responseCode()`、`responseMessage()` 与 `errors()`。在宿主 `config/think_response.php` 中开启异常处理后可直接抛异常并返回统一格式：

```php
'exception' => [
    'enable' => true,
    'handler' => 'auto',
    'json_mode' => 'negotiate',
],
```

例如 `UploadException::diskNotFound('unknown')` 输出：

```json
{
  "status": "error",
  "code": 400,
  "message": "Disk [unknown] not found.",
  "data": {},
  "error": {
    "disk": "Disk [unknown] not found."
  }
}
```

## 文案与字段裁剪

通过 `config/uploader.php` 的 `response` 节点控制：

```php
'response' => [
    'success_message' => '文件已保存',
    'error_message'   => '上传参数校验失败',
    'fail_message'    => '文件上传失败',
    'include_url'     => false,
    'include_meta'    => false,
],
```

字段默认值、业务码与 HTTP 状态映射由 `initearth/think-response` 统一管理。
