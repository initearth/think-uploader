# Google Cloud Storage（google）

> 返回 [驱动总览](../drivers)

`google` 驱动基于 [`league/flysystem-google-cloud-storage`](https://github.com/thephpleague/flysystem-google-cloud-storage) 的 `GoogleCloudStorageAdapter`，对应类 `Initearth\ThinkUploader\Storage\Driver\Google`。

## 安装

```bash
composer require league/flysystem-google-cloud-storage
```

## 配置

```php
// config/filesystem.php
'google' => [
    'type' => 'google',
    'project_id' => env('GCP_PROJECT_ID'),
    'bucket' => env('GCS_BUCKET'),
    'prefix' => '',
    'url' => env('GCS_PUBLIC_URL', 'https://storage.googleapis.com/' . env('GCS_BUCKET')),
],
```

认证由 Google Cloud SDK 的应用默认凭证（ADC）提供，通常通过环境变量 `GOOGLE_APPLICATION_CREDENTIALS` 指向服务账号 JSON 文件：

```bash
export GOOGLE_APPLICATION_CREDENTIALS=/path/to/service-account.json
```

## 配置项

| 配置项 | 默认值 | 说明 |
| --- | --- | --- |
| `project_id` | `null` | GCP 项目 ID，透传给 `StorageClient` |
| `bucket` | — | 必填，GCS Bucket 名称 |
| `prefix` | `''` | 对象 key 前缀 |
| `url` | — | 公开访问域名，用于 `url()` 生成文件地址 |
| `visibility` | `public` | 默认可见性，由 `Driver` 基类透传给 Flysystem |

## URL 生成

适配器本身不提供 `getUrl()`，因此**必须配置 `url`**（例如 `https://storage.googleapis.com/your-bucket` 或自定义 CDN 域名），否则 `Uploader` 响应中的 `url` 为 `null`。

## 使用示例

```php
use Initearth\ThinkUploader\facade\Uploader;

return Uploader::upload('file', 'google', [
    'fileSize' => 20 * 1024 * 1024,
], [
    'directory' => 'media',
]);

return Uploader::delete('media/20261225/abc.png', 'google');
```

## 注意事项

- 未安装 `league/flysystem-google-cloud-storage` 时，实例化驱动会抛出 `UploadException`，`Uploader` 返回 `error.driver=google`、`error.package=league/flysystem-google-cloud-storage`。
- 服务账号需具备 `roles/storage.objectAdmin` 或等效的读写删权限。
- 若 Bucket 为私有访问，请为前端签发访问链接或接入 CDN，不要直接暴露公开 `url`。
