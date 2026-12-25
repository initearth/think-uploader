# 存储磁盘

磁盘统一在官方 `config/filesystem.php` 的 `disks.*` 中配置。本包通过 `Initearth\ThinkUploader\Filesystem` 扩展官方 `think\Filesystem`：优先解析本包内置的远程驱动，未命中时自动回退到官方 `think\filesystem\driver\*`（如 `local`）。

## 本地磁盘

```php
return [
    'default' => 'public',
    'disks' => [
        'public' => [
            'type' => 'local',
            'root' => public_path('storage'),
            'url'  => '/storage',
            'visibility' => 'public',
        ],
    ],
];
```

默认本地存储位于 `runtime/storage`；使用 `disk('public')` 并运行 `php think storage:link` 后即可通过 `/storage/...` 访问。

## 远程驱动一览

| `type` | 存储服务 | 可选依赖包 | 主要配置项 |
| --- | --- | --- | --- |
| `aliyun` | 阿里云 OSS | `yzh52521/flysystem-oss` | `access_id`、`access_secret`、`bucket`、`endpoint`、`isCName` |
| `qiniu` | 七牛云 Kodo | `overtrue/flysystem-qiniu` | `access_key`、`secret_key`、`bucket`、`domain` |
| `qcloud` | 腾讯云 COS | `overtrue/flysystem-cos` | `region`、`app_id`、`secret_id`、`secret_key`、`bucket` |
| `obs` | 华为云 OBS | `yzh52521/flysystem-obs` | `key`、`secret`、`bucket`、`endpoint`、`is_cname` |
| `s3` | AWS S3 / 兼容 S3 | `league/flysystem-aws-s3-v3` | `credentials`、`region`、`version`、`bucket`、`endpoint` |
| `google` | Google Cloud Storage | `league/flysystem-google-cloud-storage` | `project_id`、`bucket`、`prefix` |
| `ftp` | FTP | `league/flysystem-ftp` | `host`、`username`、`password`、`root`、`passive`（需 `ext-ftp`） |
| `sftp` | SFTP | `league/flysystem-sftp-v3` | `host`、`username`、`password` 或 `privateKey`、`root`、`port` |
| `web` | 自定义 HTTP 上传接口 | `hulang/filesystem-web` | `domain`、`url`、`secret_id`、`secret_key`、`bucket` |

未安装对应 SDK 时，实例化驱动会抛出 `UploadException`，`Uploader::upload()` 会将其转换为统一失败响应（`error.driver` 与 `error.package` 给出安装提示）。

## 配置示例

```bash
composer require yzh52521/flysystem-oss league/flysystem-aws-s3-v3
```

```php
'disks' => [
    'public' => [
        'type' => 'local',
        'root' => public_path('storage'),
        'url'  => '/storage',
    ],
    'aliyun' => [
        'type' => 'aliyun',
        'access_id' => env('OSS_ACCESS_ID'),
        'access_secret' => env('OSS_ACCESS_SECRET'),
        'bucket' => env('OSS_BUCKET'),
        'endpoint' => env('OSS_ENDPOINT'),
        'isCName' => true,
        'url' => env('OSS_CDN_URL', ''),
    ],
    's3' => [
        'type' => 's3',
        'credentials' => ['key' => env('S3_KEY'), 'secret' => env('S3_SECRET')],
        'region' => env('S3_REGION'),
        'version' => 'latest',
        'bucket' => env('S3_BUCKET'),
        'url' => env('S3_CDN_URL', ''),
        'expire' => 1800, // 未配置 url 时生成临时签名 URL 的有效期（秒）
    ],
],
```

URL 解析优先级：磁盘配置的 `url`（CDN / 公开直链） > 适配器的 `getUrl()`（或 S3 临时签名 URL） > `null`。

上传时指定磁盘名即可：

```php
use Initearth\ThinkUploader\facade\Uploader;

return Uploader::upload('file', 'aliyun');
```

## 直接使用官方 Filesystem

`Uploader` 负责「上传 + 统一响应」。下载、读取、复制、列目录等操作直接使用 `think\facade\Filesystem`：

```php
use think\facade\Filesystem;

$disk = Filesystem::disk('public');
$path = $disk->putFile('topic', request()->file('image'));
$url  = $disk->url($path);
$disk->fileExists($path);
$disk->fileSize($path);
$disk->delete($path);
```
