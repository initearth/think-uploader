# 存储磁盘

磁盘统一在官方 `config/filesystem.php` 的 `disks.*` 中配置。`Initearth\ThinkUploader\Service` 将 `think\Filesystem` 绑定到 `Initearth\ThinkUploader\Filesystem`：按 `disks.*.type` 优先解析本包 `src/Storage/Driver/` 下的类，未命中时回退官方 `think\filesystem\driver\*`（如 `local`）。

## 默认磁盘 `initearth`

`type=initearth` 继承官方 `Local`，默认 `root = public_path('storage')`、`url = '/storage'`、`visibility = public`，无需额外依赖：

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

- `domain` 为空时返回 `/storage/...`；配置后拼接为 `https://example.com/storage/...`。
- `url` 已是绝对地址时忽略 `domain`；`root`、`url`、`visibility` 均可覆盖。

`type=local` 仍回退官方 `Local`（默认 `runtime/storage`，通常配合 `php think storage:link` 访问）。详见 [initearth 公开磁盘驱动](/guide/drivers/initearth)。

## 驱动一览

| `type` | 存储服务 | 依赖包 | 主要配置项 |
| --- | --- | --- | --- |
| `initearth` | 公开本地磁盘 | 已内置 | `root`、`url`、`domain`、`visibility` |
| `aliyun` | 阿里云 OSS | `alibabacloud/oss-v2`（已内置） | `access_key_id`、`access_key_secret`、`bucket`、`region`、`endpoint`、`domain`、`prefix` |
| `qcloud` | 腾讯云 COS | `qcloud/cos-sdk-v5`（已内置） | `secret_id`、`secret_key`、`app_id`、`bucket`、`region`、`cdn` |
| `qiniu` | 七牛云 Kodo | `initearth/qiniu-php-sdk`（已内置） | `access_key`、`secret_key`、`bucket`、`domain` |
| `s3` | AWS S3 / 兼容 S3 | `league/flysystem-aws-s3-v3` | `credentials`、`region`、`bucket`、`endpoint`、`url` |
| `google` | Google Cloud Storage | `league/flysystem-google-cloud-storage` | `project_id`、`bucket`、`prefix`、`url` |
| `ftp` | FTP | `league/flysystem-ftp` + `ext-ftp` | `host`、`username`、`password`、`root`、`url` |
| `sftp` | SFTP | `league/flysystem-sftp-v3` | `host`、`username`、`password` / `privateKey`、`root`、`url` |

带「已内置」的四个驱动开箱即用；其余驱动按需安装。未安装对应依赖时，实例化驱动会抛出 `UploadException`，`Uploader` 转为 `status: fail` 并在 `error.driver` / `error.package` 中给出安装提示。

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
        'endpoint' => env('S3_ENDPOINT'),
        'url' => env('S3_CDN_URL', ''), // 留空则生成临时签名 URL
        'expire' => 1800,
    ],
],
```

上传时指定磁盘名即可：

```php
use Initearth\ThinkUploader\facade\Uploader;

return Uploader::upload('file', 'aliyun');
```

## URL 解析优先级

远程驱动统一继承 `Initearth\ThinkUploader\Storage\Adapter`，`url()` 先用 Flysystem `WhitespacePathNormalizer` 规范化路径，再按以下顺序生成地址：

1. 磁盘配置的 `url`（CDN / 公开直链）；
2. `signed => true`（S3 默认开启）时生成临时签名 URL，有效期由 `expire` 控制（默认 1800 秒）；
3. 适配器的 `getUrl()` / `publicUrl()`（OSS / COS / 七牛）；
4. 无法生成时抛出 `RuntimeException`，`Uploader` 降级为 `url: null` 并记录日志。

`initearth` 驱动另有 `domain` 选项，见 [驱动总览](/guide/drivers)。

## 底层操作

`Uploader` 只负责「上传 / 删除 + 统一响应」。下载、读取、复制、列目录等直接通过官方门面：

```php
use think\facade\Filesystem;

$disk = Filesystem::disk('initearth');
$path = $disk->putFile('topic', request()->file('image'));
$url  = $disk->url($path);
$disk->fileExists($path);
$disk->fileSize($path);
$disk->delete($path);
```
