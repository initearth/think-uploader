# 介绍与安装

`initearth/think-uploader` 是面向 **ThinkPHP 8.1+** / **PHP 8.4+** 的文件上传扩展包。它参考 [hulang/think-filesystem](https://github.com/hulang/think-filesystem) 的磁盘与驱动设计，基于 `league/flysystem` 统一本地与云存储操作，并依赖 [initearth/think-response](https://github.com/initearth/think-response) 输出统一响应。

## 环境要求

| 依赖 | 版本 |
| --- | --- |
| PHP | `>=8.4` |
| topthink/framework | `^8.1` |
| initearth/think-response | `^9.0` |
| league/flysystem | `^3.0` |
| symfony/http-foundation | `^6.4 \| ^7.0` |

## 安装

```bash
composer require initearth/think-uploader
```

服务与默认配置由 Composer 自动注册，发布配置到宿主项目：

```bash
php think vendor:publish
```

## 按需安装云存储适配器

核心包仅内置 `local` 驱动所需的依赖，其他驱动按需安装：

```bash
# 阿里云 OSS
composer require yzh52521/flysystem-oss
# 七牛云
composer require overtrue/flysystem-qiniu
# 腾讯云 COS
composer require overtrue/flysystem-cos
# 华为云 OBS
composer require yzh52521/flysystem-obs
# AWS S3
composer require league/flysystem-aws-s3-v3
# Google Cloud Storage
composer require league/flysystem-google-cloud-storage
# FTP / SFTP（FTP 需要 PHP ext-ftp 扩展）
composer require league/flysystem-ftp league/flysystem-sftp-v3
# web 自定义上传接口
composer require hulang/filesystem-web
```

## 快速开始

在控制器中直接返回统一响应：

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
}
```

响应由 `initearth/think-response` 统一格式化：

```json
{
  "status": "success",
  "code": 200,
  "message": "上传成功",
  "data": {
    "path": "images/20261225/a1b2c3d4e5f6.png",
    "url": "/uploads/images/20261225/a1b2c3d4e5f6.png",
    "name": "a1b2c3d4e5f6.png",
    "origin_name": "avatar.png",
    "size": 20480,
    "mime": "image/png",
    "disk": "local"
  },
  "error": {}
}
```

下一步：阅读 [配置](/guide/config) 与 [统一响应](/guide/response)。
