# 示例

## 上传、多文件上传与删除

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
        return Uploader::uploadMany('images', 'initearth', 'fileSize:5242880|fileExt:jpg,png', [
            'directory' => 'gallery',
        ]);
    }

    public function delete()
    {
        return Uploader::delete(request()->param('path'), 'initearth');
    }
}
```

多文件表单：`<input type="file" name="images" multiple>`。成功时 `data` 为 `{"files": [{ "path": "...", "url": "..." }, ...], "count": 2}`。

## 图片尺寸校验

直接使用 ThinkPHP 原生 `image` 规则：

```php
return Uploader::upload('avatar', 'initearth', [
    'fileSize' => 2 * 1024 * 1024,
    'image'    => '200,200,jpg,png',
]);
```

## 自定义命名与单次校验

`options.validate` 优先于 `$rules`；`name_rule` 透传给官方 `Filesystem::putFile()`（闭包只需返回不含扩展名的文件名部分）：

```php
return Uploader::upload('file', 'initearth', [
    'fileSize' => 10 * 1024 * 1024,
], [
    'directory' => 'docs',
    'name_rule' => 'sha256',
    'validate'  => ['fileExt' => 'pdf,doc,docx'],
]);

return Uploader::upload('file', 'initearth', [], [
    'name_rule' => static fn (): string => date('Ymd').'/'.bin2hex(random_bytes(8)),
]);
```

## 上传到云端磁盘

先按对应驱动文档完成 `config/filesystem.php` 配置，再传入磁盘名：

```php
return Uploader::upload('file', 'aliyun', [
    'fileSize' => 10 * 1024 * 1024,
], [
    'directory' => 'attachments',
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
$disk->copy($path, 'backup/'.basename($path));
$disk->delete($path);
```

## 异常处理器配置

启用 `initearth/think-response` 异常处理器后，直接抛出的 `UploadException` 也会被格式化为统一响应：

```php
// config/think_response.php
'exception' => [
    'enable' => true,
    'handler' => 'auto',
    'json_mode' => 'negotiate',
],
```
