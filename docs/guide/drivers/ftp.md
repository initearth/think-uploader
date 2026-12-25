# FTP（ftp）

> 返回 [驱动总览](../drivers)

`ftp` 驱动基于 [`league/flysystem-ftp`](https://github.com/thephpleague/flysystem-ftp) 的 `FtpAdapter`，对应类 `Initearth\ThinkUploader\Storage\Driver\Ftp`。需要同时启用 PHP 的 `ext-ftp` 扩展。

## 安装

```bash
composer require league/flysystem-ftp
```

确保 PHP 已启用 `ext-ftp`（`php -m | grep ftp`）；未启用时驱动会抛出 `RuntimeException`。

## 配置

```php
// config/filesystem.php
'ftp' => [
    'type' => 'ftp',
    'host' => env('FTP_HOST'),
    'port' => (int) env('FTP_PORT', 21),
    'username' => env('FTP_USERNAME'),
    'password' => env('FTP_PASSWORD'),
    'root' => '/uploads',
    'passive' => true,
    'ssl' => false,
    'timeout' => 30,
    'url' => env('FTP_PUBLIC_URL', ''),
],
```

## 配置项

| 配置项 | 默认值 | 说明 |
| --- | --- | --- |
| `host` | — | 必填，FTP 服务器地址 |
| `username` / `password` | — | 登录凭据（也支持匿名登录） |
| `port` | `21` | FTP 端口；FTPS 通常为 `21` 或 `990` |
| `root` | `''` | 服务器上的根目录 |
| `passive` | `true` | 是否使用被动模式（推荐） |
| `ssl` | `false` | 是否启用 FTPS 隐式/显式加密 |
| `timeout` | `30` | 连接超时（秒） |
| `utf8` | `false` | 是否启用 UTF-8 文件名支持 |
| `transferMode` | `FTP_BINARY` | 传输模式（二进制/ASCII） |
| `url` | — | 公开访问域名，用于 `url()` 生成文件地址 |

配置项由 `FtpConnectionOptions::fromArray()` 透传，更多选项可参考 `league/flysystem-ftp` 文档。

## URL 生成

FTP 协议本身不提供 HTTP 访问地址，适配器也没有 `getUrl()`。如需在上传响应中返回 `url`，请配置指向该 FTP 根目录的 Web 静态域名（如 `https://static.example.com`）；未配置时 `Uploader` 返回 `url: null`。

## 使用示例

```php
use Initearth\ThinkUploader\facade\Uploader;

return Uploader::upload('file', 'ftp', [
    'fileSize' => 10 * 1024 * 1024,
], [
    'directory' => 'images',
]);

return Uploader::delete('images/20261225/abc.png', 'ftp');
```

## 注意事项

- 未安装 `league/flysystem-ftp` 时，实例化驱动会抛出 `UploadException`，`Uploader` 返回 `error.driver=ftp`、`error.package=league/flysystem-ftp`。
- FTP 为明文协议（除非启用 `ssl`），生产环境建议优先使用 [SFTP](./sftp) 或云对象存储。
- 确保 FTP 账号对 `root` 目录有读写及删除权限，且目录已存在。
