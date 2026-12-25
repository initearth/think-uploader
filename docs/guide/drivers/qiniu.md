# 七牛云 Kodo（qiniu）

> 返回 [驱动总览](../drivers)

`qiniu` 驱动基于 [`overtrue/flysystem-qiniu`](https://github.com/overtrue/flysystem-qiniu) 的 `QiniuAdapter`，对应类 `Initearth\ThinkUploader\Storage\Driver\Qiniu`。依赖已随本包安装，开箱即用。

## 安装

```bash
# 已随 initearth/think-uploader 安装，无需重复执行
composer require overtrue/flysystem-qiniu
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
| `domain` | — | 绑定在存储空间上的 CDN / 测试域名，用于生成访问 URL |
| `url` | — | 覆盖访问直链，优先级高于适配器 `getUrl()` |
| `visibility` | `public` | 默认可见性，由 `Driver` 基类透传给 Flysystem |

## URL 生成

优先级为 `url` > `signed => true` 时的私有下载签名 URL（`expire` 秒，默认 1800） > 适配器 `getUrl()`（按 `domain` 拼接，默认补 `http://` 并对路径片段做 URL 编码） > 无法生成时 `Uploader` 返回 `url: null`。建议 `domain` 直接填写带协议的地址，如 `https://cdn.example.com`；私有空间可启用 `signed`。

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

- `domain` 必须是已绑定到该 Bucket 的域名（CDN 域名或七牛测试域名），否则生成的 URL 无法访问。
- 七牛云 SDK 在 PHP 8.4 下可能对隐式可空参数发出弃用提示，不影响上传功能；可通过 `error_reporting` 屏蔽vendor目录的 `E_DEPRECATED`。
- 私有空间如需临时下载链接，可直接使用 `Filesystem::disk('qiniu')->getTemporaryUrl()`（由底层适配器提供）。
