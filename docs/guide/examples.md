# 示例

## 单文件与多文件

```php
<?php

namespace app\controller;

use Initearth\ThinkUploader\facade\Uploader;

class UploadController
{
    public function image()
    {
        return Uploader::upload('image', 'initearth', [
            'fileSize' => 5 * 1024 * 1024,
            'fileExt'  => 'jpg,jpeg,png,webp',
            'fileMime' => 'image/jpeg,image/png,image/webp',
        ], [
            'directory' => 'images',
        ]);
    }

    public function images()
    {
        return Uploader::uploadMany('images', 'initearth', 'fileSize:5242880|fileExt:jpg,png');
    }

    public function remove()
    {
        return Uploader::delete(request()->param('path'), 'initearth');
    }
}
```

## 图片尺寸校验

使用 ThinkPHP 原生 `image` 规则（详见官方文档）：

```php
return Uploader::upload('avatar', 'initearth', [
    'fileSize' => 2 * 1024 * 1024,
    'image'    => '200,200,jpg,png',
]);
```

## 自定义命名规则

`name_rule` 透传给官方 `Filesystem::putFile()`，支持 hash 算法名或闭包（闭包只需返回不含扩展名的文件名部分）：

```php
return Uploader::upload('file', 'initearth', ['fileExt' => 'pdf'], [
    'directory' => 'docs',
    'name_rule' => 'sha256',
]);

return Uploader::upload('file', 'initearth', [], [
    'name_rule' => static fn (): string => date('Ymd') . '/' . bin2hex(random_bytes(8)),
]);
```

## 使用官方 Filesystem 进行底层操作

```php
use think\facade\Filesystem;

$disk = Filesystem::disk('initearth');
$path = $disk->putFile('photos', request()->file('image'));
$url  = $disk->url($path);

$disk->fileExists($path);
$disk->mimeType($path);
$disk->copy($path, 'backup/' . basename($path));
$disk->delete($path);
```

## 异常处理器配置

启用 `initearth/think-response` 的异常处理器后，`UploadException` 会自动转换为统一响应：

```php
// config/think_response.php
'exception' => [
    'enable' => true,
    'handler' => 'auto',
    'json_mode' => 'negotiate',
],
```
