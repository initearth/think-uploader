# 阿里云 OSS（aliyun）

> 返回 [驱动总览](../drivers)

`aliyun` 驱动直接基于阿里云官方 [`alibabacloud/oss-v2`](https://github.com/aliyun/alibabacloud-oss-php-sdk-v2) SDK，由本包内置的 `Initearth\ThinkUploader\Storage\Oss\OssV2Adapter` 实现 Flysystem 标准接口，对应驱动类 `Initearth\ThinkUploader\Storage\Driver\Aliyun`。依赖已随本包安装，开箱即用，无需额外的 Flysystem 第三方 OSS 适配层。

## 安装

```bash
# 已随 initearth/think-uploader 安装，无需重复执行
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
| `access_key_id` | — | 必填，阿里云 AccessKey ID；也兼容 `access_key` |
| `access_key_secret` | — | 必填，阿里云 AccessKey Secret；也兼容 `secret_key` |
| `bucket` | — | 必填，OSS Bucket 名称 |
| `region` | `cn-hangzhou` | OSS 地域，如 `cn-shanghai` |
| `endpoint` | 按 `region` 推导 | 自定义 Endpoint，如 `oss-cn-hangzhou.aliyuncs.com` |
| `domain` / `cdn_domain` | `null` | 绑定域名或 CDN 域名，用于生成公开访问 URL；可为完整 `https://...` 地址 |
| `prefix` / `root` | `''` | 对象 key 前缀（如 `uploads/`） |
| `cname` / `is_cname` / `isCName` | `false` | 是否使用 CNAME 访问域名；`isCName` 会兼容映射为 `cname` |
| `internal` / `use_internal_endpoint` | `false` | 是否使用内网 Endpoint |
| `use_path_style` | `false` | 是否使用 path-style 访问 |
| `ssl` / `schema` | `true` / `https` | 是否使用 HTTPS |
| `security_token` | `null` | STS 临时凭证 Token |
| `signature_version` | SDK 默认 | 签名版本（如 `v4`、`v1`） |
| `connect_timeout` / `read_write_timeout` | `null` | SDK 连接与读写超时（秒） |
| `url` | — | 覆盖访问直链（如 CDN 地址），优先级高于适配器生成的 URL |
| `signed` / `expire` | `false` / `1800` | 未配置 `url` 且 `signed => true` 时，生成 OSS 预签名 URL（有效期秒数） |
| `visibility` | `public` | 默认可见性，由 `Driver` 基类透传给 Flysystem |

## URL 生成

优先级为 `url` > `signed => true` 时的临时签名 URL（直接调用 `Client::presign()`，默认 1800 秒） > 适配器 `getUrl()`（基于 `domain` / `endpoint` 生成公开地址，对象 key 按 `/` 分段编码） > 无法生成时 `Uploader` 返回 `url: null`。配置 `domain` 为 CDN 或自定义域名即可直接返回公开直链；私有桶可设置 `signed => true` 获取 OSS 预签名地址。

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

- `access_key_id`、`access_key_secret`、`bucket`、`region` 四项缺一不可，缺失时 `OssV2Adapter` 会抛出 `InvalidArgumentException`。
- 存储桶如使用自定义域名访问，请将 `cname` 设为 `true` 并配置 `domain`（或 `endpoint`）；`domain` 为完整 URL 时会保留其协议。
- 若 OSS 为私有桶，建议配置只读 CDN 域名或 `url`，避免把签名直链暴露给前端。
- `Aliyun` 驱动使用 `alibabacloud/oss-v2` 原生 SDK 的 V2 模型（`PutObjectRequest`、`GetObjectRequest`、`HeadObjectRequest`、`ListObjectsV2Request`、`presign()` 等），不再依赖 `overtrue/flysystem-oss`。
