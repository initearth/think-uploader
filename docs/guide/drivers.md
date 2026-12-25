# 驱动总览

本包在官方 `topthink/think-filesystem` 之上提供 8 种存储驱动，均通过 `Initearth\ThinkUploader\Filesystem` 自动解析：按 `disks.*.type` 优先匹配本包 `src/Storage/Driver/` 下的驱动类，未命中时回退官方 `think\filesystem\driver\*`（如 `local`）。

## 驱动列表

| `type` | 存储服务 | 驱动类 | 依赖包 | 状态 |
| --- | --- | --- | --- | --- |
| `initearth` | 公开本地磁盘 | `Initearth` | 无（继承官方 `Local`） | 开箱即用 |
| `aliyun` | 阿里云 OSS | `Aliyun` | `overtrue/flysystem-oss` | 已内置 |
| `qcloud` | 腾讯云 COS | `Qcloud` | `overtrue/flysystem-cos` | 已内置 |
| `qiniu` | 七牛云 Kodo | `Qiniu` | `overtrue/flysystem-qiniu` | 已内置 |
| `s3` | AWS S3 / 兼容 S3 | `S3` | `league/flysystem-aws-s3-v3` | 可选安装 |
| `google` | Google Cloud Storage | `Google` | `league/flysystem-google-cloud-storage` | 可选安装 |
| `ftp` | FTP | `Ftp` | `league/flysystem-ftp` + `ext-ftp` | 可选安装 |
| `sftp` | SFTP | `Sftp` | `league/flysystem-sftp-v3` | 可选安装 |

各驱动的完整配置、URL 规则与示例见下方分篇文档。

## 如何选择

- **本地公开文件**：使用 [`initearth`](./drivers/initearth)，默认写入 `public/storage` 并支持 `domain` 生成绝对 URL。
- **国内云存储**：阿里云 OSS 用 [`aliyun`](./drivers/aliyun)，腾讯云 COS 用 [`qcloud`](./drivers/qcloud)，七牛 Kodo 用 [`qiniu`](./drivers/qiniu)，三者依赖已随包安装。
- **S3 协议兼容存储**（MinIO、R2、Backblaze 等）：使用 [`s3`](./drivers/s3)，配置 `endpoint` 即可。
- **海外云与自建服务器**：GCS 用 [`google`](./drivers/google)，传统 FTP / SFTP 服务器用 [`ftp`](./drivers/ftp) 或 [`sftp`](./drivers/sftp)。

## 通用约定

### 磁盘配置位置

所有磁盘统一在官方 `config/filesystem.php` 的 `disks.*` 中配置，上传配置 `config/uploader.php` 的 `default` 与磁盘名对应：

```php
// config/filesystem.php
return [
    'default' => 'initearth',
    'disks' => [
        'initearth' => ['type' => 'initearth'],
        'aliyun' => ['type' => 'aliyun', /* ... */],
    ],
];
```

上传时传入磁盘名：

```php
use Initearth\ThinkUploader\facade\Uploader;

return Uploader::upload('file', 'aliyun');
```

### URL 解析优先级

远程驱动统一继承 `Initearth\ThinkUploader\Storage\Adapter`，`url()` 会先用 Flysystem `WhitespacePathNormalizer` 规范化路径，再按以下优先级生成访问地址：

1. 磁盘配置的 `url`（CDN / 公开直链），直接拼接文件路径；
2. 配置 `signed => true`（S3 默认开启）时生成临时签名 URL（`expire` 秒后过期，默认 1800）；
3. 适配器的 `getUrl()`（OSS / COS / 七牛）；
4. 无法生成时抛出 `RuntimeException`，`Uploader::payload()` 将其降级为 `url: null`。

`initearth` 驱动另有 `domain` 选项，可在 `url` 为相对路径时拼接为绝对地址，详见 [initearth 驱动](./drivers/initearth)。

### 可选依赖与统一响应

`aliyun`、`qcloud`、`qiniu` 的依赖已随包安装；`s3`、`google`、`ftp`、`sftp` 需按需 `composer require`。未安装对应 SDK 时，实例化驱动会抛出 `UploadException`，`Uploader::upload()` 将其转换为统一失败响应：

```json
{
  "status": "fail",
  "code": 500,
  "message": "存储驱动未安装",
  "error": {
    "driver": "s3",
    "package": "league/flysystem-aws-s3-v3"
  }
}
```

### 底层操作

`Uploader` 负责上传/删除与统一响应；下载、读取、复制、列目录等操作直接使用官方门面：

```php
use think\facade\Filesystem;

$disk = Filesystem::disk('aliyun');
$disk->fileExists('images/a.png');
$disk->read('images/a.png');
$disk->delete('images/a.png');
```

## 分篇文档

- [initearth 公开本地磁盘](./drivers/initearth)
- [阿里云 OSS（aliyun）](./drivers/aliyun)
- [腾讯云 COS（qcloud）](./drivers/qcloud)
- [七牛云 Kodo（qiniu）](./drivers/qiniu)
- [AWS S3 与兼容 S3（s3）](./drivers/s3)
- [Google Cloud Storage（google）](./drivers/google)
- [FTP（ftp）](./drivers/ftp)
- [SFTP（sftp）](./drivers/sftp)
