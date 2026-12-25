# 腾讯云 COS（qcloud）

> 返回 [驱动总览](../drivers)

`qcloud` 直接基于 [`qcloud/cos-sdk-v5`](https://github.com/tencentyun/cos-php-sdk-v5) 官方 SDK，由 `Initearth\ThinkUploader\Storage\Cos\CosV5Adapter` 实现 Flysystem 接口，驱动类为 `Initearth\ThinkUploader\Storage\Driver\Qcloud`。依赖已随本包安装。

## 安装

```bash
# 已随 initearth/think-uploader 安装
composer require qcloud/cos-sdk-v5:^2.6.17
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
| `secret_id` | — | 必填，API 密钥 SecretId；兼容 `secretId` |
| `secret_key` | — | 必填，API 密钥 SecretKey；兼容 `secretKey` |
| `app_id` | — | 必填，腾讯云 APPID；兼容 `appId` |
| `bucket` | — | 必填，Bucket 短名（不含 `-appid`；已包含时不会重复拼接） |
| `region` | `ap-guangzhou` | 存储桶地域 |
| `prefix` / `root` | `''` | 对象 key 前缀 |
| `cdn` | `''` | CDN / 自定义访问域名，可为完整 `https://...` 地址 |
| `domain` / `endpoint` | `null` | 自定义 API 请求域名 / Endpoint，透传 SDK |
| `scheme` / `use_https` | `https` | 请求与默认公开 URL 的协议 |
| `token` | `null` | 临时安全凭证 Token |
| `timeout` / `connect_timeout` | SDK 默认 | 请求与连接超时（秒） |
| `proxy` / `retry` / `pathStyle` / `signHost` | SDK 默认 | 其他透传至 `Qcloud\Cos\Client` 的选项 |
| `url` | — | 覆盖访问直链，优先级最高 |
| `signed` / `expire` | `false` / `1800` | 驱动级临时签名 URL 开关与有效期（秒） |
| `signed_url` | `false` | 未配置 `cdn` 时是否返回签名 URL |
| `visibility` | `public` | 默认可见性，透传给 Flysystem |

## URL 生成

优先级为 `url` > `signed => true` 时的 `Client::getObjectUrl()` 签名 URL > `cdn` > `signed_url` > COS 默认对象域名（`{bucket}-{app_id}.cos.{region}.myqcloud.com`）。私有桶建议配置 `cdn` / `url`，或启用 `signed`。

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

- `secret_id`、`secret_key`、`app_id`、`bucket` 缺一不可，缺失时 `CosV5Adapter` 抛出 `InvalidArgumentException`。
- 适配器与官方 SDK 会按 `{bucket}-{app_id}` 组装请求 Host 与公开访问域名，`bucket` 填短名即可。
