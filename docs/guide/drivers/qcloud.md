# 腾讯云 COS（qcloud）

> 返回 [驱动总览](../drivers)

`qcloud` 驱动直接基于腾讯云官方 [`qcloud/cos-sdk-v5`](https://github.com/tencentyun/cos-php-sdk-v5) SDK，由本包内置的 `Initearth\ThinkUploader\Storage\Cos\CosV5Adapter` 实现 Flysystem 标准接口，对应驱动类 `Initearth\ThinkUploader\Storage\Driver\Qcloud`。依赖已随本包安装，开箱即用，无需额外的 Flysystem 第三方 COS 适配层。

## 安装

```bash
# 已随 initearth/think-uploader 安装，无需重复执行
composer require qcloud/cos-sdk-v5:^2.6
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
| `secret_id` | — | 必填，腾讯云 API 密钥 SecretId；也兼容 `secretId` |
| `secret_key` | — | 必填，腾讯云 API 密钥 SecretKey；也兼容 `secretKey` |
| `app_id` | — | 必填，腾讯云 APPID（与 `bucket` 共同确定存储桶）；也兼容 `appId` |
| `bucket` | — | 必填，COS Bucket 名称（不含 `-appid` 后缀；如已包含则不会重复拼接） |
| `region` | `ap-guangzhou` | 存储桶地域，如 `ap-shanghai`、`ap-beijing` |
| `prefix` / `root` | `''` | 对象 key 前缀 |
| `cdn` | `''` | CDN / 自定义访问域名，配置后 `getUrl()` 优先使用；可为完整 `https://...` 地址 |
| `domain` | `null` | 自定义 API 请求域名（透传 SDK `domain`） |
| `endpoint` | `null` | 自定义 Endpoint（透传 SDK `endpoint`） |
| `scheme` / `use_https` | `https` | 请求与默认公开 URL 的协议 |
| `token` | `null` | 临时安全凭证 Token |
| `timeout` / `connect_timeout` | SDK 默认 | 请求与连接超时（秒） |
| `proxy` / `retry` / `pathStyle` / `signHost` | SDK 默认 | 其他透传至 `Qcloud\Cos\Client` 的 SDK 选项 |
| `signed_url` | `false` | 未配置 `cdn` 时是否返回签名 URL |
| `url` | — | 覆盖访问直链，优先级高于适配器生成的 URL |
| `signed` / `expire` | `false` / `1800` | 驱动级临时签名 URL 开关与有效期（秒） |
| `visibility` | `public` | 默认可见性，由 `Driver` 基类透传给 Flysystem |

## URL 生成

优先级为 `url` > 驱动级 `signed => true`（临时签名 URL，`expire` 秒，默认 1800，调用 `Client::getObjectUrl()`） > `cdn` > `signed_url`（签名临时链接） > COS 默认对象域名（`{bucket}-{app_id}.cos.{region}.myqcloud.com`）。私有桶建议配置 `cdn` / `url`，或启用 `signed`。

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

- `secret_id`、`secret_key`、`app_id`、`bucket` 四项缺一不可，缺失时 `CosV5Adapter` 会抛出 `InvalidArgumentException`。
- `bucket` 填写短名即可，适配器与官方 SDK 会按 `{bucket}-{app_id}` 组装访问域名与请求 Host。
- 使用 CDN 回源时，建议将 `cdn` 设为 `https://cdn.example.com`，并开启 COS 静态网站或回源配置。
- 私有读存储桶可将 `signed_url` 设为 `true` 获取临时签名地址，但 `Uploader` 响应中的 URL 会随签名过期而失效。
- `Qcloud` 驱动使用 `qcloud/cos-sdk-v5` 原生 SDK（`PutObject`、`GetObject`、`HeadObject`、`ListObjects`、`DeleteObjects`、`CopyObject`、`getObjectUrl()` 等），不再依赖 `overtrue/flysystem-cos`。
