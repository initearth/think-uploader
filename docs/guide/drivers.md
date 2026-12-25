# 存储驱动

驱动类型由 `disks.{name}.type` 决定，默认 `local`。所有驱动均继承自 `Initearth\ThinkUploader\Driver`，提供一致的文件操作与统一响应能力。

## 驱动一览

| `type` | 存储服务 | 可选依赖包 | 备注 |
| --- | --- | --- | --- |
| `local` | 本地磁盘 | 无（核心依赖已包含） | `root` 留空默认 `public/uploads` |
| `aliyun` | 阿里云 OSS | `yzh52521/flysystem-oss` | 需 `access_id`、`access_secret`、`bucket`、`endpoint` |
| `qiniu` | 七牛云 | `overtrue/flysystem-qiniu` | 需 `access_key`、`secret_key`、`bucket`、`domain` |
| `qcloud` | 腾讯云 COS | `overtrue/flysystem-cos` | 需 `region`、`app_id`、`secret_id`、`secret_key`、`bucket` |
| `obs` | 华为云 OBS | `yzh52521/flysystem-obs` | 需 `key`、`secret`、`bucket`、`endpoint` |
| `s3` | AWS S3 / 兼容 S3 | `league/flysystem-aws-s3-v3` | 需 `credentials`、`region`、`bucket` |
| `google` | Google Cloud Storage | `league/flysystem-google-cloud-storage` | 需 `project_id`、`bucket` |
| `ftp` | FTP | `league/flysystem-ftp` | 另需 PHP `ext-ftp` 扩展 |
| `sftp` | SFTP | `league/flysystem-sftp-v3` | 支持密码或私钥认证 |
| `web` | 自定义 HTTP 上传接口 | `hulang/filesystem-web` | 需 `domain`（上传接口）与 `url`（公开直链） |

未安装对应可选依赖时，实例化驱动会抛出 `UploadException` 并给出明确的 `composer require` 提示。

## 常用配置示例

### 阿里云 OSS

```php
'oss' => [
    'type' => 'aliyun',
    'access_id' => env('OSS_ACCESS_ID'),
    'access_secret' => env('OSS_ACCESS_SECRET'),
    'bucket' => env('OSS_BUCKET'),
    'endpoint' => env('OSS_ENDPOINT'),
    'isCName' => true,
    'cdnUrl' => '',
    'prefix' => '',
],
```

### 七牛云

```php
'qiniu' => [
    'type' => 'qiniu',
    'access_key' => env('QINIU_ACCESS_KEY'),
    'secret_key' => env('QINIU_SECRET_KEY'),
    'bucket' => env('QINIU_BUCKET'),
    'domain' => env('QINIU_DOMAIN'),
],
```

### 腾讯云 COS

```php
'cos' => [
    'type' => 'qcloud',
    'region' => env('COS_REGION'),
    'app_id' => env('COS_APP_ID'),
    'secret_id' => env('COS_SECRET_ID'),
    'secret_key' => env('COS_SECRET_KEY'),
    'bucket' => env('COS_BUCKET'),
    'cdn' => env('COS_CDN'),
],
```

### AWS S3

```php
's3' => [
    'type' => 's3',
    'credentials' => [
        'key' => env('S3_KEY'),
        'secret' => env('S3_SECRET'),
    ],
    'region' => env('S3_REGION'),
    'version' => 'latest',
    'bucket' => env('S3_BUCKET'),
    'endpoint' => env('S3_ENDPOINT'),
    'expire' => 1800, // 临时 URL 有效期（秒）
],
```

### FTP / SFTP

```php
'ftp' => [
    'type' => 'ftp',
    'host' => 'example.com',
    'username' => 'username',
    'password' => 'password',
    'root' => '/uploads',
    'passive' => false,
    'url' => 'https://cdn.example.com/uploads',
],
'sftp' => [
    'type' => 'sftp',
    'host' => 'example.com',
    'username' => 'username',
    'password' => 'password',
    'port' => 22,
    'root' => '/uploads',
    'url' => 'https://cdn.example.com/uploads',
],
```

### web 自定义接口

```php
'web' => [
    'type' => 'web',
    'domain' => 'https://api.example.com/upload',
    'url' => 'https://img.example.com/',
    'secret_id' => env('WEB_SECRET_ID'),
    'secret_key' => env('WEB_SECRET_KEY'),
    'bucket' => 'file',
],
```

> `web` 驱动的 `url` 为公开直链根地址，读取类操作（元数据、存在性判断）依赖该地址；未配置时无法生成访问 URL。

## 切换磁盘

```php
use Initearth\ThinkUploader\facade\Uploader;

Uploader::disk('oss')->upload($file, 'avatar');
Uploader::cloud('s3')->url('docs/report.pdf');
```

`disk()` 与 `cloud()` 均返回对应磁盘的 `Driver` 实例，默认使用 `config/uploader.php` 中的 `default`。
