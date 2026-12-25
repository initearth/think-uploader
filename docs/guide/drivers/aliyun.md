# 阿里云 OSS（aliyun）

> 返回 [驱动总览](../drivers)

`aliyun` 直接基于 [`alibabacloud/oss-v2`](https://github.com/aliyun/alibabacloud-oss-php-sdk-v2) 官方 SDK，由 `Initearth\ThinkUploader\Storage\Oss\OssV2Adapter` 实现 Flysystem 接口，驱动类为 `Initearth\ThinkUploader\Storage\Driver\Aliyun`。依赖已随本包安装。

## 安装

```bash
# 已随 initearth/think-uploader 安装
composer require alibabacloud/oss-v2:^0.4
```

## 配置

```php
// config/filesystem.php
'aliyun' => [
    'type' => 'aliyun',
    'access_key_id' => env('OSS_ACCESS_KEY_ID'),
    'access_key_secret' => env('OSS_ACCESS_KEY_SECRET'),
    'bucket' => env('OSS_BUCKET'),
    'region' => env('OSS_REGION', 'cn-hangzhou'),
    'endpoint' => env('OSS_ENDPOINT'),
    'domain' => env('OSS_CDN_DOMAIN', ''),
    'prefix' => '',
],
```

## 配置项

| 配置项 | 默认值 | 说明 |
| --- | --- | --- |
| `access_key_id` | — | 必填，AccessKey ID；兼容 `access_key` |
| `access_key_secret` | — | 必填，AccessKey Secret；兼容 `secret_key` |
| `bucket` | — | 必填，Bucket 名称 |
| `region` | `cn-hangzhou` | OSS 地域标识 |
| `endpoint` | 按 `region` 推导 | 自定义 Endpoint，如 `oss-cn-hangzhou.aliyuncs.com` |
| `domain` / `cdn_domain` | `null` | 绑定域名或 CDN 域名，可为完整 `https://...` 地址 |
| `prefix` / `root` | `''` | 对象 key 前缀 |
| `cname` / `is_cname` / `isCName` | `false` | 是否使用 CNAME 访问域名 |
| `internal` / `use_internal_endpoint` | `false` | 是否使用内网 Endpoint |
| `use_path_style` | `false` | 是否使用 path-style 访问 |
| `ssl` / `schema` | `true` / `https` | 请求与默认公开 URL 的协议 |
| `security_token` | `null` | STS 临时凭证 Token |
| `signature_version` | SDK 默认 | 签名版本（如 `v4`、`v1`） |
| `connect_timeout` / `read_write_timeout` | `null` | SDK 连接与读写超时（秒） |
| `url` | — | 覆盖访问直链，优先级最高 |
| `signed` / `expire` | `false` / `1800` | 临时签名 URL 开关与有效期（秒） |
| `visibility` | `public` | 默认可见性，透传给 Flysystem |

## URL 生成

优先级为 `url` > `signed => true` 时的 `Client::presign()` 预签名 URL > 适配器 `getUrl()`（基于 `domain` / `endpoint` 生成，对象 key 按 `/` 分段编码） > `null`。私有桶建议配置只读 CDN 域名或 `url`，避免把签名直链暴露给前端。

## 使用示例

```php
use Initearth\ThinkUploader\facade\Uploader;

return Uploader::upload('file', 'aliyun', [
    'fileSize' => 10 * 1024 * 1024,
    'fileExt' => 'jpg,jpeg,png,webp',
], [
    'directory' => 'images',
]);

return Uploader::delete('images/20261225/abc.png', 'aliyun');
```

## 注意事项

- `access_key_id`、`access_key_secret`、`bucket`、`region` 缺一不可，缺失时 `OssV2Adapter` 抛出 `InvalidArgumentException`。
- 使用自定义域名访问时设置 `cname => true` 并配置 `domain`（或 `endpoint`）；`domain` 为完整 URL 时保留其协议。
