# 介绍与安装

`initearth/think-uploader` 面向 **ThinkPHP 8.1+** / **PHP 8.4+**，严格遵循 [ThinkPHP 8.0 官方上传文档](https://doc.thinkphp.cn/v8_0/upload.html)：

- 存储层使用官方 [`topthink/think-filesystem`](https://github.com/top-think/think-filesystem)（`think\facade\Filesystem`），本地与远程存储由官方 `config/filesystem.php` 的 `disks.*` 管理；
- 校验层使用框架原生 `validate()`，支持 `fileSize`、`fileExt`、`fileMime`、`image` 规则与多文件数组；
- 响应层使用 [`initearth/think-response`](https://github.com/initearth/think-response)，统一输出 `JsonResponse`。

## 环境要求

| 依赖 | 版本 |
| --- | --- |
| PHP | `>=8.4`（`ext-fileinfo`、`ext-json`） |
| topthink/framework | `^8.1` |
| topthink/think-filesystem | `^3.0` |
| initearth/think-response | `^9.0` |

## 安装

```bash
composer require initearth/think-uploader
php think vendor:publish
```

## 快速开始

先配置官方 `config/filesystem.php`（详见 [配置](/guide/config)），然后在控制器中直接返回统一响应：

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
        ], [
            'directory' => 'images',
        ]);
    }
}
```

响应示例：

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
    "disk": "initearth"
  },
  "error": {}
}
```

下一步：[配置](/guide/config)、[统一响应](/guide/response)、[存储磁盘](/guide/filesystem)。
