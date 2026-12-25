# initearth 公开磁盘驱动

> 返回 [驱动总览](../drivers)

`initearth` 是本包内置的公开本地磁盘驱动，对应类 `Initearth\ThinkUploader\Storage\Driver\Initearth`，继承官方 `think\filesystem\driver\Local`。无需安装额外依赖，开箱即用，适合把上传文件写入 `public/storage` 并生成可直接访问的 URL。

## 配置

在官方 `config/filesystem.php` 中增加磁盘（磁盘名可自定义，这里使用默认的 `initearth`）：

```php
<?php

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

`config/uploader.php` 的默认磁盘同样指向 `initearth`：

```php
'default' => 'initearth',
```

## 配置项

| 配置项 | 默认值 | 说明 |
| --- | --- | --- |
| `type` | — | 固定为 `initearth`，由 `Filesystem::resolveClass()` 解析到 `Initearth` 类 |
| `root` | `public_path('storage')` | 文件落盘目录，可覆盖为任意可写绝对路径 |
| `url` | `/storage` | 公开访问路径前缀，可覆盖为 CDN 或其他直链前缀 |
| `domain` | `''` | 域名（如 `https://example.com`），配置后与 `url` 拼接为绝对地址 |
| `visibility` | `public` | 文件可见性，默认公开可读，可覆盖 |
| `permissions` | `[]` | 透传官方 `PortableVisibilityConverter` 的权限配置 |
| `links` | `disallow` | 透传官方 `LocalFilesystemAdapter`，设为 `skip` 可跳过符号链接检查 |
| `lock` | `LOCK_EX` | 透传官方 `LocalFilesystemAdapter` 的文件锁参数 |

## URL 生成规则

`url(string $path)` 会先用 Flysystem 的 `WhitespacePathNormalizer` 规范化路径，再按以下规则拼接：

| `domain` | `url` | `url('images/a.png')` 结果 |
| --- | --- | --- |
| 未配置 / `''` | `/storage` | `/storage/images/a.png` |
| `https://example.com` | `/storage` | `https://example.com/storage/images/a.png` |
| `https://example.com/` | `/storage` | `https://example.com/storage/images/a.png` |
| 任意值 | `https://cdn.example.com/files` | `https://cdn.example.com/files/images/a.png` |

即：`domain` 仅在 `url` 为相对路径时生效，且会自动去除尾部的 `/`；`url` 已是 `http://` 或 `https://` 绝对地址时忽略 `domain`。

## 使用示例

```php
use Initearth\ThinkUploader\facade\Uploader;

// 单文件上传，返回 initearth/think-response 统一响应
return Uploader::upload('image', 'initearth', [
    'fileSize' => 5 * 1024 * 1024,
    'fileExt' => 'jpg,jpeg,png,webp',
], [
    'directory' => 'images',
]);

// 多文件上传
return Uploader::uploadMany('images', 'initearth');

// 删除已上传文件
return Uploader::delete('images/20261225/abc.png', 'initearth');
```

成功响应中的 `url` 即来自该驱动：

```json
{
  "status": "success",
  "code": 200,
  "message": "上传成功",
  "data": {
    "path": "images/20261225/abc.png",
    "url": "https://example.com/storage/images/20261225/abc.png",
    "name": "abc.png",
    "origin_name": "avatar.png",
    "size": 20480,
    "mime": "image/png",
    "disk": "initearth"
  }
}
```

也可以直接使用官方 `think\facade\Filesystem` 进行读写、判存在、取元信息等操作：

```php
use think\facade\Filesystem;

$disk = Filesystem::disk('initearth');
$path = $disk->putFile('topic', request()->file('image'));
$url  = $disk->url($path);
$disk->fileExists($path);
$disk->fileSize($path);
$disk->delete($path);
```

## 与官方 local 磁盘的区别

| 对比项 | `initearth` | 官方 `local` |
| --- | --- | --- |
| 默认 `root` | `public_path('storage')` | `runtime/storage` |
| 默认 `url` | `/storage` | 无（需自行配置） |
| 默认 `visibility` | `public` | `private` |
| `domain` 绝对 URL | 支持 | 不支持 |

若宿主项目沿用 ThinkPHP 默认的 `public` 磁盘（`type=local`），无需改动即可继续使用；`type=local` 仍回退官方实现。

## 访问与注意事项

- 默认落盘在 `public/storage`，Web 服务器直接指向 `public` 目录即可通过 `/storage/...` 访问；若之前使用 `storage:link` 软链接方式，可继续保留。
- 公开目录中的文件任何人可访问，请务必通过 `fileExt` / `fileMime` / `image` 规则限制上传类型，避免上传可执行脚本。
- 配置了 CDN `domain` 时，请确保对应域名已指向 `public/storage` 且可读。
- 覆盖 `root` 时，请同步调整 `url`，使访问路径与实际落盘目录一致；对应目录不存在时 Flysystem 会在写入时自动创建。
