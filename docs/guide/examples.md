# 示例

## 控制器上传

```php
<?php

namespace app\controller;

use Initearth\ThinkUploader\facade\Uploader;

class UploadController
{
    public function image()
    {
        return Uploader::upload('image', 'local', [
            'size' => 5 * 1024 * 1024,
            'ext'  => 'jpg,jpeg,png,webp',
        ], [
            'directory' => 'images',
        ]);
    }

    public function avatar()
    {
        return Uploader::upload('avatar', 'oss', [], [
            'directory' => 'avatars',
            'visibility' => 'public',
        ]);
    }

    public function remove()
    {
        return Uploader::disk('local')->deleteResponse(request()->param('path'));
    }
}
```

## 直接上传 `think\File` 对象

```php
use Initearth\ThinkUploader\facade\Uploader;

$response = Uploader::disk('local')->upload(
    $request->file('file'),
    'docs',
    null,
    ['name_rule' => 'sha256', 'visibility' => 'public']
);

return $response;
```

`name_rule` 支持闭包自定义文件名（只需返回不含扩展名的部分，扩展名由 `File::hashName()` 自动追加）：

```php
Uploader::disk('local')->upload($file, 'docs', null, [
    'name_rule' => static fn (): string => date('Ymd') . '/' . bin2hex(random_bytes(8)),
]);
```

## 原生 Flysystem 操作

```php
use Initearth\ThinkUploader\facade\Uploader;

$disk = Uploader::disk('local');

$path = $disk->putFile('photos', $request->file('image'));
$url  = $disk->url($path);

$disk->exists($path);
$disk->size($path);
$disk->mimeType($path);
$disk->copy($path, 'backup/' . basename($path));
$disk->delete($path);

return $disk->download($path, 'photo.png');
```

## 注册自定义驱动

```php
use Initearth\ThinkUploader\Driver;
use Initearth\ThinkUploader\facade\Uploader;
use League\Flysystem\FilesystemAdapter;

Uploader::extend('custom', static function ($app, array $config): Driver {
    return new class ($config) extends Driver {
        protected function createAdapter(): FilesystemAdapter
        {
            return new MyAdapter($this->config);
        }
    };
});
```

然后在 `config/uploader.php` 中配置：

```php
'disks' => [
    'custom' => [
        'type' => 'custom',
        'root' => '/data/uploads',
    ],
],
```

## 异常处理器配置

启用 `initearth/think-response` 的异常处理器后，`UploadException` 也会自动转换为统一响应：

```php
// config/think_response.php
'exception' => [
    'enable' => true,
    'handler' => 'auto',
    'json_mode' => 'negotiate',
],
```

## 按磁盘覆盖校验与响应文案

```php
'disks' => [
    'archive' => [
        'type' => 'local',
        'root' => storage_path('archive'),
        'validate' => ['size' => 100 * 1024 * 1024, 'ext' => 'zip'],
        'response' => [
            'success_message' => '归档文件已保存',
            'include_meta' => false,
        ],
    ],
],
```
