# 七牛云 Kodo（qiniu）

> 返回 [驱动总览](../drivers)

`qiniu` 直接基于 [`initearth/qiniu-php-sdk`](https://github.com/initearth/qiniu-php-sdk)（沿用 `Qiniu\` 命名空间并修复 PHP 8.4 隐式可空参数弃用的七牛 SDK 版本），由 `Initearth\ThinkUploader\Storage\Qiniu\KodoAdapter` 实现 Flysystem 接口，驱动类为 `Initearth\ThinkUploader\Storage\Driver\Qiniu`。依赖已随本包安装。

## 安装

```bash
# 已随 initearth/think-uploader 安装
composer require initearth/qiniu-php-sdk:^8.4
```

## 配置

```php
// config/filesystem.php
'qiniu' => [
    'type' => 'qiniu',
    'access_key' => env('QINIU_ACCESS_KEY'),
    'secret_key' => env('QINIU_SECRET_KEY'),
    'bucket' => env('QINIU_BUCKET'),
    'domain' => env('QINIU_DOMAIN'),
],
```

## 配置项

| 配置项 | 默认值 | 说明 |
| --- | --- | --- |
| `access_key` | — | 必填，七牛云 AccessKey |
| `secret_key` | — | 必填，七牛云 SecretKey |
| `bucket` | — | 必填，对象存储空间名称 |
| `domain` | — | 必填，绑定在存储空间上的 CDN / 测试域名 |
| `prefix` / `root` | `''` | 对象 key 前缀 |
| `scheme` / `use_https` | `https` | `domain` 未带协议时使用的协议 |
| `token_expires` | `3600` | 上传凭证有效期（秒） |
| `url` | — | 覆盖访问直链，优先级最高 |
| `signed` / `expire` | `false` / `1800` | 驱动级私有下载签名 URL 开关与有效期（秒） |
| `visibility` | `public` | 默认可见性；Kodo 不支持对象级 ACL 单独设置 |

## URL 生成

优先级为 `url` > `signed => true` 时的 `Auth::privateDownloadUrl()` 私有下载签名 URL > 适配器 `getUrl()`（按 `domain` 拼接，默认 `https://`，路径片段 URL 编码） > `null`。私有空间可启用 `signed`，或使用 `Filesystem::disk('qiniu')->getTemporaryUrl()` 手动签发。

## 使用示例

```php
use Initearth\ThinkUploader\facade\Uploader;

return Uploader::upload('file', 'qiniu', [
    'fileSize' => 10 * 1024 * 1024,
    'fileExt' => 'jpg,jpeg,png,webp',
], [
    'directory' => 'images',
]);

return Uploader::delete('images/20261225/abc.png', 'qiniu');
```

## 注意事项

- `access_key`、`secret_key`、`bucket`、`domain` 缺一不可，缺失时 `KodoAdapter` 抛出 `InvalidArgumentException`。
- `domain` 必须是已绑定到该 Bucket 的域名（CDN 或七牛测试域名），否则生成的 URL 无法访问。
- `initearth/qiniu-php-sdk` 已修复原版 `qiniu/php-sdk` 在 PHP 8.4 下的隐式可空参数弃用警告，无需屏蔽 `E_DEPRECATED`。
- 流式写入会先落盘到系统临时文件，再由 `UploadManager::putFile()` 按文件大小走表单或分片上传，避免将整个文件读入内存；删除目录使用 `BucketManager::batch()` 每批 1000 个 key。
