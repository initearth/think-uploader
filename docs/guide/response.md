# 统一响应

本包依赖 `initearth/think-response`，`Uploader::upload()`、`uploadMany()`、`delete()` 均返回 `Initearth\ThinkResponse\http\JsonResponse`，与宿主项目的统一响应格式保持一致。

## 响应结构

`think-response` 的输出统一包含 `status`、`code`、`message`、`data`、`error` 五个字段：

```json
{
  "status": "success",
  "code": 200,
  "message": "上传成功",
  "data": {},
  "error": {}
}
```

## 成功响应

由 `Response::success()` 生成，`status` 为 `success`，`code` 为 `200`：

```json
{
  "status": "success",
  "code": 200,
  "message": "上传成功",
  "data": {
    "path": "images/avatar.png",
    "url": "/storage/images/avatar.png",
    "name": "avatar.png",
    "origin_name": "avatar.png",
    "size": 20480,
    "mime": "image/png",
    "disk": "initearth"
  },
  "error": {}
}
```

`data` 字段说明：

| 字段 | 说明 |
| --- | --- |
| `path` | 相对于磁盘根目录的存储路径（`putFile()` 返回值，统一使用 `/` 分隔） |
| `url` | 文件访问 URL；由 `include_url` 控制，无法生成时为 `null` |
| `name` | 生成后的文件名（`basename(path)`） |
| `origin_name` | 原始文件名，仅上传 `UploadedFile` 时存在 |
| `size` / `mime` | 文件元数据；由 `include_meta` 控制 |
| `disk` | 当前磁盘名称 |

多文件上传时 `data` 为 `{"files": [ ... ], "count": 2}`。

## 校验失败响应

校验由 ThinkPHP 原生 `validate()` 完成，失败时由 `Response::error()` 生成 HTTP 400 响应：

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

`error` 的键为表单字段名，值是 `ValidateException` 的提示信息；支持的规则见 [配置](/guide/config)。

## 存储失败与配置错误响应

- 写入失败（`putFile()` 返回 `false` 或其他异常）由 `Response::fail()` 返回 HTTP 500、`status: fail`；
- 磁盘不存在等配置错误返回 HTTP 400、`status: error`，`error.disk` 给出说明。

## 异常处理器集成

`Initearth\ThinkUploader\exception\UploadException` 实现了 `Initearth\ThinkResponse\contract\ResponsiveException`，提供 `responseCode()`、`responseMessage()` 与 `errors()`。

在宿主 `config/think_response.php` 中开启异常处理后，`UploadException` 会被统一格式化：

```php
'exception' => [
    'enable' => true,
    'handler' => 'auto',
    'json_mode' => 'negotiate',
],
```

此时 `UploadException::diskNotFound('unknown')` 将输出：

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

业务码规则、HTTP 状态映射等仍由 `initearth/think-response` 统一管理。
