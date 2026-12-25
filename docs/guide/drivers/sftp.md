# SFTP（sftp）

> 返回 [驱动总览](../drivers)

`sftp` 驱动基于 [`league/flysystem-sftp-v3`](https://github.com/thephpleague/flysystem-sftp-v3) 的 `SftpAdapter`，对应类 `Initearth\ThinkUploader\Storage\Driver\Sftp`。相比 FTP，SFTP 基于 SSH 加密传输，更适合生产环境。

## 安装

```bash
composer require league/flysystem-sftp-v3
```

## 配置

密码登录：

```php
// config/filesystem.php
'sftp' => [
    'type' => 'sftp',
    'host' => env('SFTP_HOST'),
    'port' => (int) env('SFTP_PORT', 22),
    'username' => env('SFTP_USERNAME'),
    'password' => env('SFTP_PASSWORD'),
    'root' => '/uploads',
    'url' => env('SFTP_PUBLIC_URL', ''),
],
```

密钥登录：

```php
'sftp' => [
    'type' => 'sftp',
    'host' => env('SFTP_HOST'),
    'port' => (int) env('SFTP_PORT', 22),
    'username' => env('SFTP_USERNAME'),
    'privateKey' => env('SFTP_PRIVATE_KEY'), // 私钥内容或文件路径
    'passphrase' => env('SFTP_PASSPHRASE'),
    'root' => '/uploads',
    'url' => env('SFTP_PUBLIC_URL', ''),
],
```

## 配置项

| 配置项 | 默认值 | 说明 |
| --- | --- | --- |
| `host` | — | 必填，SSH 服务器地址 |
| `port` | `22` | SSH 端口 |
| `username` | — | 登录用户名 |
| `password` | — | 密码登录时使用 |
| `privateKey` | — | 密钥登录时使用，支持私钥字符串或文件路径；可搭配 `passphrase` |
| `root` | `/` | 服务器上的根目录 |
| `timeout` | `10` | 连接超时（秒） |
| `permissions` | `[]` | `PortableVisibilityConverter::fromArray()` 的 Unix 权限映射（如 `file_public`、`directory_public`） |
| `url` | — | 公开访问域名，用于 `url()` 生成文件地址 |

连接参数由 `SftpConnectionProvider::fromArray()` 透传，更多选项可参考 `league/flysystem-sftp-v3` 文档。

## URL 生成

SFTP 不提供 HTTP 访问地址，适配器也没有 `getUrl()`。需要返回可访问 URL 时，请配置指向该 `root` 目录的 Web 静态域名；未配置时 `Uploader` 返回 `url: null`。

## 使用示例

```php
use Initearth\ThinkUploader\facade\Uploader;

return Uploader::upload('file', 'sftp', [
    'fileSize' => 10 * 1024 * 1024,
], [
    'directory' => 'images',
]);

return Uploader::delete('images/20261225/abc.png', 'sftp');
```

## 注意事项

- 未安装 `league/flysystem-sftp-v3` 时，实例化驱动会抛出 `UploadException`，`Uploader` 返回 `error.driver=sftp`、`error.package=league/flysystem-sftp-v3`。
- 使用密钥登录时，建议通过环境变量注入私钥内容，避免将私钥文件提交到代码仓库。
- `permissions` 用于设置新建文件/目录的 Unix 权限，需与 Web 服务器运行用户配合，保证公开可读。
