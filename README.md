# initearth/think-uploader

[![PHP](https://img.shields.io/badge/PHP-%3E%3D8.4-777BB4?logo=php)](https://www.php.net/)
[![ThinkPHP](https://img.shields.io/badge/ThinkPHP-%5E8.1-00A1D6)](https://www.thinkphp.cn/)
[![License](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

面向 **ThinkPHP 8.1+** / **PHP 8.4+** 的文件上传扩展包。严格遵循 [ThinkPHP 8.0 官方上传文档](https://doc.thinkphp.cn/v8_0/upload.html)：存储层直接使用官方 [`topthink/think-filesystem`](https://github.com/top-think/think-filesystem)（即 `think\facade\Filesystem`），校验层直接使用框架原生 `validate()`（`fileSize` / `fileExt` / `fileMime` / `image`），并由 [initearth/think-response](https://github.com/initearth/think-response) 输出统一响应。

文档站：<https://initearth.github.io/think-uploader/> · 仓库地址：<https://github.com/initearth/think-uploader> · [ThinkPHP-PanGu 索引](https://initearth.github.io/ThinkPHP-PanGu/)

## 特性

- 零自研驱动层：通过 `topthink/think-filesystem` 的 `disks.*` 使用本地或任意官方/第三方存储驱动。
- 原生校验：直接复用 ThinkPHP 的 `fileSize`、`fileExt`、`fileMime`、`image` 规则，天然支持单文件与多文件数组。
- 统一响应：成功、校验失败、存储失败均由 `initearth/think-response` 返回 `JsonResponse`。
- 单/多文件自动适配：`upload()` 自动识别单文件与多文件，`uploadMany()` 显式返回 `data.files`。
- 异常集成：`UploadException` 实现 `ResponsiveException`，可接入 think-response 异常处理器。

## 环境要求

| 依赖 | 版本 |
| --- | --- |
| PHP | `>=8.4`（需 `ext-fileinfo`、`ext-json`） |
| topthink/framework | `^8.1` |
| topthink/think-filesystem | `^3.0` |
| initearth/think-response | `^9.0` |

## 安装

```bash
composer require initearth/think-uploader
```

服务与配置由 Composer 自动注册；发布配置到宿主项目：

```bash
php think vendor:publish
```

## 配置

### 1. 磁盘配置（官方 `config/filesystem.php`）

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

远程存储（阿里云 OSS、七牛、COS、S3、FTP、SFTP 等）按官方 `topthink/think-filesystem` 生态安装对应驱动并配置 `disks.*` 即可，本包不重复实现驱动层。

### 2. 上传配置（`config/uploader.php`）

```php
return [
    // 默认磁盘，对应 config/filesystem.php 中的 disks.*
    'default' => 'public',

    // ThinkPHP 原生文件验证规则
    'rules' => [
        'fileSize' => 10 * 1024 * 1024,
        // 'fileExt'  => 'jpg,jpeg,png,gif,webp',
        // 'fileMime' => 'image/jpeg,image/png,image/gif,image/webp',
        // 'image'    => '200,200,jpg',
    ],

    // 统一响应文案与字段控制
    'response' => [
        'success_message' => '上传成功',
        'error_message'   => '上传参数校验失败',
        'fail_message'    => '文件上传失败',
        'include_url'     => true,
        'include_meta'    => true,
    ],
];
```

## 使用

### 单文件上传

```php
<?php

namespace app\controller;

use Initearth\ThinkUploader\facade\Uploader;

class UploadController
{
    public function image()
    {
        return Uploader::upload('image', 'public', [
            'fileSize' => 5 * 1024 * 1024,
            'fileExt'  => 'jpg,jpeg,png,webp',
        ], [
            'directory' => 'images', // 可选：保存子目录
        ]);
    }
}
```

成功响应（由 `initearth/think-response` 格式化）：

```json
{
  "status": "success",
  "code": 200,
  "message": "上传成功",
  "data": {
    "path": "images/20261225/a1b2c3d4e5f6.png",
    "url": "/storage/images/20261225/a1b2c3d4e5f6.png",
    "name": "a1b2c3d4e5f6.png",
    "origin_name": "avatar.png",
    "size": 20480,
    "mime": "image/png",
    "disk": "public"
  },
  "error": {}
}
```

校验失败（HTTP 400）：

```json
{
  "status": "error",
  "code": 400,
  "message": "上传参数校验失败",
  "data": {},
  "error": {
    "image": "image 文件大小不能超过 5MB"
  }
}
```

### 多文件上传

表单 `<input type="file" name="images" multiple>`，控制器直接调用：

```php
return Uploader::uploadMany('images', 'public', [
    'fileSize' => 5 * 1024 * 1024,
    'fileExt'  => 'jpg,png',
]);
```

成功时 `data` 为：`{"files": [{ "path": "...", "url": "..." }, ...], "count": 2}`。

### 命名规则与删除

```php
// name_rule 透传至官方 Filesystem::putFile()，支持 hash 算法名或闭包
return Uploader::upload('file', 'public', ['fileExt' => 'pdf'], [
    'directory' => 'docs',
    'name_rule' => 'sha256',
]);

return Uploader::delete('docs/20261225/abc.pdf', 'public');
```

### 直接使用官方 Filesystem

需要下载、读取、复制等更底层操作时，直接使用 `think\facade\Filesystem`：

```php
use think\facade\Filesystem;

$path = Filesystem::disk('public')->putFile('topic', request()->file('image'));
$url  = Filesystem::disk('public')->url($path);
```

## 与 think-response 的集成

- `Uploader::upload()` / `uploadMany()` / `delete()` 直接返回 `Initearth\ThinkResponse\http\JsonResponse`。
- `Initearth\ThinkUploader\exception\UploadException` 实现 `Initearth\ThinkResponse\contract\ResponsiveException`，开启 `config/think_response.php` 的 `exception.enable = true` 后可自动映射为统一响应。
- 响应文案与字段裁剪由 `config/uploader.php` 的 `response` 控制；业务码与状态映射由 `initearth/think-response` 统一管理。

## 致谢

- [ThinkPHP 8 官方文档 - 上传](https://doc.thinkphp.cn/v8_0/upload.html)
- [topthink/think-filesystem](https://github.com/top-think/think-filesystem)
- [initearth/think-response](https://github.com/initearth/think-response)

## 授权

MIT
