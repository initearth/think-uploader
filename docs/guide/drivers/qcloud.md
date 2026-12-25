# 腾讯云 COS（qcloud）

> 返回 [驱动总览](../drivers)

`qcloud` 驱动基于 [`overtrue/flysystem-cos`](https://github.com/overtrue/flysystem-cos) 的 `CosAdapter`，对应类 `Initearth\ThinkUploader\Storage\Driver\Qcloud`。依赖已随本包安装，开箱即用。

## 安装

```bash
# 已随 initearth/think-uploader 安装，无需重复执行
composer require overtrue/flysystem-cos
```

## 配置

```php
// config/filesystem.php
'qcloud' => [
    'type' => 'qcloud',
    'secret_id' => env('COS_SECRET_ID'),
    'secret_key' => env('COS_SECRET_KEY'),
    'app_id' => env('COS_APP_ID'),
    'bucket' => env('COS_BUCKET'),
    'region' => env('COS_REGION', 'ap-guangzhou'),
    'prefix' => '',
    'cdn' => env('COS_CDN_URL', ''),
],
```

## 配置项

| 配置项 | 默认值 | 说明 |
| --- | --- | --- |
| `secret_id` | — | 必填，腾讯云 API 密钥 SecretId |
| `secret_key` | — | 必填，腾讯云 API 密钥 SecretKey |
| `app_id` | — | 必填，腾讯云 APPID（与 `bucket` 共同确定存储桶） |
| `bucket` | — | 必填，COS Bucket 名称（不含 `-appid` 后缀） |
| `region` | `ap-guangzhou` | 存储桶地域，如 `ap-shanghai`、`ap-beijing` |
| `prefix` | `''` | 对象 key 前缀 |
| `cdn` | `''` | CDN 域名，配置后 `getUrl()` 优先使用 |
| `signed_url` | `false` | 未配置 `cdn` 时是否返回签名 URL |
| `url` | — | 覆盖访问直链，优先级高于适配器生成的 URL |
| `visibility` | `public` | 默认可见性，由 `Driver` 基类透传给 Flysystem |

## URL 生成

优先级为 `url` > 驱动级 `signed => true`（临时签名 URL，`expire` 秒，默认 1800） > `cdn` > `signed_url`（签名临时链接） > COS 默认对象域名（`{bucket}-{app_id}.cos.{region}.myqcloud.com`）。私有桶建议配置 `cdn` / `url`，或启用 `signed`。

## 使用示例

```php
use Initearth\ThinkUploader\facade\Uploader;

return Uploader::upload('file', 'qcloud', [
    'fileSize' => 10 * 1024 * 1024,
    'fileExt' => 'jpg,jpeg,png,webp',
], [
    'directory' => 'images',
]);

return Uploader::delete('images/20261225/abc.png', 'qcloud');
```

## 注意事项

- `bucket` 填写短名即可，`CosAdapter` 会按 `{bucket}-{app_id}` 组装访问域名。
- 使用 CDN 回源时，建议将 `cdn` 设为 `https://cdn.example.com`，并开启 COS 静态网站或回源配置。
- 私有读存储桶可将 `signed_url` 设为 `true` 获取临时签名地址，但 `Uploader` 响应中的 URL 会随签名过期而失效。
