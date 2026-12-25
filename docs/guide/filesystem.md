# 存储磁盘

磁盘统一在官方 `config/filesystem.php` 的 `disks.*` 中配置。本包通过 `Initearth\ThinkUploader\Filesystem` 扩展官方 `think\Filesystem`：优先解析本包内置驱动，未命中时自动回退到官方 `think\filesystem\driver\*`（如 `local`）。

## 公开磁盘（initearth）

`type=initearth` 由 `Initearth\ThinkUploader\Storage\Driver\Initearth` 实现，继承官方 `Local`，默认 `root = public_path('storage')`、`url = '/storage'`、`visibility = 'public'`。完整说明见 [initearth 公开磁盘驱动](/guide/drivers/initearth)，全部驱动见 [驱动总览](/guide/drivers)：

```php
return [
    'default' => 'initearth',
    'disks' => [
        'initearth' => [
            'type' => 'initearth',
            'domain' => env('APP_URL', ''), // 可选：配置后 url() 返回绝对地址
        ],
    ],
];
```

- `domain` 为空时返回 `/storage/...` 相对路径；配置后返回 `https://example.com/storage/...`。
- `url` 本身为绝对地址（`http://` / `https://`）时忽略 `domain`；`root`、`url`、`visibility` 均可按需覆盖。

`type=local` 仍回退官方 `Local` 实现，默认本地存储位于 `runtime/storage`；运行 `php think storage:link` 后可通过 `/storage/...` 访问。

## 驱动一览

| `type` | 存储服务 | 依赖包 | 主要配置项 |
| --- | --- | --- | --- |
| `initearth` | 公开本地磁盘 | 已内置（`Initearth`） | `root`、`url`、`domain`、`visibility` |
| `aliyun` | 阿里云 OSS | `overtrue/flysystem-oss`（已内置） | `access_key_id`、`access_key_secret`、`bucket`、`region`、`endpoint`、`domain`、`prefix` |
| `qiniu` | 七牛云 Kodo | `overtrue/flysystem-qiniu`（已内置） | `access_key`、`secret_key`、`bucket`、`domain` |
| `qcloud` | 腾讯云 COS | `overtrue/flysystem-cos`（已内置） | `region`、`app_id`、`secret_id`、`secret_key`、`bucket` |
| `s3` | AWS S3 / 兼容 S3 | `league/flysystem-aws-s3-v3` | `credentials`、`region`、`version`、`bucket`、`endpoint` |
| `google` | Google Cloud Storage | `league/flysystem-google-cloud-storage` | `project_id`、`bucket`、`prefix` |
| `ftp` | FTP | `league/flysystem-ftp` | `host`、`username`、`password`、`root`、`passive`（需 `ext-ftp`） |
| `sftp` | SFTP | `league/flysystem-sftp-v3` | `host`、`username`、`password` 或 `privateKey`、`root`、`port` |

`initearth`、`aliyun`、`qiniu`、`qcloud` 开箱即用；其余可选驱动未安装对应 SDK 时，实例化驱动会抛出 `UploadException`，`Uploader::upload()` 会将其转换为统一失败响应（`error.driver` 与 `error.package` 给出安装提示）。

## 配置示例

```bash
composer require league/flysystem-aws-s3-v3
```

```php
'disks' => [
    'initearth' => [
        'type' => 'initearth',
        'domain' => env('APP_URL', ''),
    ],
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

URL 解析优先级：磁盘配置的 `url`（CDN / 公开直链） > `signed => true` 时的临时签名 URL（S3 默认开启） > 适配器的 `getUrl()` > `null`。路径会先经 Flysystem 规范化；详见 [驱动总览](/guide/drivers)。

上传时指定磁盘名即可：

```php
use Initearth\ThinkUploader\facade\Uploader;

return Uploader::upload('file', 'aliyun');
```

## 直接使用官方 Filesystem

`Uploader` 负责「上传 + 统一响应」。下载、读取、复制、列目录等操作直接使用 `think\facade\Filesystem`：

```php
use think\facade\Filesystem;

$disk = Filesystem::disk('initearth');
$path = $disk->putFile('topic', request()->file('image'));
$url  = $disk->url($path);
$disk->fileExists($path);
$disk->fileSize($path);
$disk->delete($path);
```
