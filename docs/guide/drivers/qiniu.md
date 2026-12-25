# 七牛云 Kodo（qiniu）

> 返回 [驱动总览](../drivers)

`qiniu` 驱动直接基于 [`initearth/qiniu-php-sdk`](https://github.com/initearth/qiniu-php-sdk)（七牛云 PHP SDK 的 PHP 8.4 兼容分支，沿用 `Qiniu\` 命名空间并修复隐式可空参数弃用），由本包内置的 `Initearth\ThinkUploader\Storage\Qiniu\KodoAdapter` 实现 Flysystem 标准接口，对应驱动类 `Initearth\ThinkUploader\Storage\Driver\Qiniu`。依赖已随本包安装，开箱即用，无需额外的 Flysystem 第三方七牛适配层。

## 安装

```bash
# 已随 initearth/think-uploader 安装，无需重复执行
composer require initearth/qiniu-php-sdk:dev-main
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
| `domain` | — | 必填，绑定在存储空间上的 CDN / 测试域名，用于生成访问 URL |
| `prefix` / `root` | `''` | 对象 key 前缀 |
| `scheme` / `use_https` | `https` | `domain` 未带协议时使用的协议 |
| `token_expires` | `3600` | 上传凭证有效期（秒） |
| `url` | — | 覆盖访问直链，优先级高于适配器 `getUrl()` |
| `signed` / `expire` | `false` / `1800` | 驱动级私有下载签名 URL 开关与有效期（秒） |
| `visibility` | `public` | 默认可见性，由 `Driver` 基类透传给 Flysystem；七牛对象级 ACL 不支持单独设置 |

## URL 生成

优先级为 `url` > `signed => true` 时的私有下载签名 URL（`expire` 秒，默认 1800，调用 `Auth::privateDownloadUrl()`） > 适配器 `getUrl()`（按 `domain` 拼接，默认 `https://` 并对路径片段做 URL 编码） > 无法生成时 `Uploader` 返回 `url: null`。建议 `domain` 直接填写带协议的地址，如 `https://cdn.example.com`；私有空间可启用 `signed`。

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

- `access_key`、`secret_key`、`bucket`、`domain` 四项缺一不可，缺失时 `KodoAdapter` 会抛出 `InvalidArgumentException`。
- `domain` 必须是已绑定到该 Bucket 的域名（CDN 域名或七牛测试域名），否则生成的 URL 无法访问。
- `initearth/qiniu-php-sdk` 已修复原版 `qiniu/php-sdk` 在 PHP 8.4 下的隐式可空参数弃用警告，无需屏蔽 `E_DEPRECATED`。
- 私有空间如需临时下载链接，可直接使用 `Filesystem::disk('qiniu')->getTemporaryUrl()`（由底层适配器提供）。
- `Qiniu` 驱动使用 `initearth/qiniu-php-sdk` 原生 SDK（`Auth`、`UploadManager`、`BucketManager`、`CdnManager` 等），不再依赖 `overtrue/flysystem-qiniu`。
