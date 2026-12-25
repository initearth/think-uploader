# 存储磁盘

本包不实现任何存储驱动。按照 [ThinkPHP 8.0 官方文档](https://doc.thinkphp.cn/v8_0/upload.html)，内置上传只支持本地服务器，上传到远程或第三方平台由官方 `topthink/think-filesystem` 及其生态驱动完成。

## 本地磁盘

`config/filesystem.php`：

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

## 远程存储

如需上传到阿里云 OSS、七牛云、腾讯云 COS、S3、FTP、SFTP 等，按官方 `topthink/think-filesystem` 生态安装对应驱动扩展，并在 `config/filesystem.php` 的 `disks.*` 中增加配置，例如：

```php
'disks' => [
    'public' => [
        'type' => 'local',
        'root' => public_path('storage'),
        'url'  => '/storage',
    ],
    'oss' => [
        'type' => 'oss',       // 由对应官方/第三方驱动扩展提供
        // 驱动所需配置项以该扩展文档为准
    ],
],
```

上传时指定磁盘名称即可：

```php
use Initearth\ThinkUploader\facade\Uploader;

return Uploader::upload('file', 'oss');
```

## 直接使用官方 Filesystem

`Uploader` 只负责「上传 + 统一响应」。下载、读取、复制、列目录等操作直接使用 `think\facade\Filesystem`：

```php
use think\facade\Filesystem;

$disk = Filesystem::disk('public');
$path = $disk->putFile('topic', request()->file('image'));
$url  = $disk->url($path);
$disk->fileExists($path);
$disk->fileSize($path);
$disk->delete($path);
```
