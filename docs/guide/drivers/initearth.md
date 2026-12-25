# initearth 公开磁盘（initearth）

> 返回 [驱动总览](../drivers)

`initearth` 是本包内置的公开本地驱动（`type=initearth`），对应类 `Initearth\ThinkUploader\Storage\Driver\Initearth`，继承官方 `think\filesystem\driver\Local`。默认磁盘名为 `uploads`，落盘 `public/storage`、访问路径 `/storage`，无需额外依赖。

## 配置

```php
// config/filesystem.php
return [
    'default' => 'uploads',
    'disks' => [
        'uploads' => [
            'type' => 'initearth',
            'domain' => env('APP_URL', ''), // 可选：配置后 url() 返回绝对地址
        ],
    ],
];
```

`config/uploader.php` 的 `default` 同样指向 `uploads`，并优先于 `filesystem.default`；其 `disks` 节点默认声明 `uploads => ['type' => 'initearth']`，宿主 `config/filesystem.php` 中的同名配置优先。

## 配置项

| 配置项 | 默认值 | 说明 |
| --- | --- | --- |
| `type` | — | 固定为 `initearth` |
| `root` | `public_path('storage')` | 文件落盘目录，可覆盖为任意可写绝对路径 |
| `url` | `/storage` | 公开访问路径前缀，可覆盖为 CDN 或其他直链前缀 |
| `domain` | `''` | 域名（如 `https://example.com`），与 `url` 拼接为绝对地址 |
| `visibility` | `public` | 默认公开可读 |
| `permissions` / `links` / `lock` | 官方默认 | 透传官方 `LocalFilesystemAdapter` |

## URL 生成

`url(string $path)` 先经 Flysystem `WhitespacePathNormalizer` 规范化路径，再按 `domain` 与 `url` 拼接：

| `domain` | `url` | `url('images/a.png')` |
| --- | --- | --- |
| `''` | `/storage` | `/storage/images/a.png` |
| `https://example.com` | `/storage` | `https://example.com/storage/images/a.png` |
| `https://example.com/` | `/storage` | `https://example.com/storage/images/a.png` |
| 任意值 | `https://cdn.example.com/files` | `https://cdn.example.com/files/images/a.png` |

即：`domain` 仅在 `url` 为相对路径时生效并去除尾部 `/`；`url` 已是 `http://` 或 `https://` 绝对地址时忽略 `domain`。

## 使用示例

```php
use Initearth\ThinkUploader\facade\Uploader;

return Uploader::upload('image', 'uploads', [
    'fileSize' => 5 * 1024 * 1024,
    'fileExt' => 'jpg,jpeg,png,webp',
], [
    'directory' => 'images',
]);

return Uploader::uploadMany('images', 'uploads');
return Uploader::delete('images/20261225/abc.png', 'uploads');
```

底层操作可直接使用 `think\facade\Filesystem`：

```php
use think\facade\Filesystem;

$disk = Filesystem::disk('uploads');
$path = $disk->putFile('topic', request()->file('image'));
$url  = $disk->url($path);
```

## 与官方 `local` 的区别

| 对比项 | `initearth` | 官方 `local` |
| --- | --- | --- |
| 默认 `root` | `public_path('storage')` | `runtime/storage` |
| 默认 `url` | `/storage` | 无（需自行配置） |
| 默认 `visibility` | `public` | `private` |
| `domain` 绝对 URL | 支持 | 不支持 |

`type=local` 仍会回退官方实现，现有项目无需改动。

## 注意事项

- 默认落盘在 `public/storage`，Web 服务器指向 `public` 目录即可通过 `/storage/...` 访问；原有 `storage:link` 软链接方式也可继续保留。
- 公开目录中的文件任何人可访问，请务必通过 `fileExt` / `fileMime` / `image` 限制上传类型，避免上传可执行脚本。
- 覆盖 `root` 时请同步调整 `url`；目录不存在时 Flysystem 会在写入时自动创建。
