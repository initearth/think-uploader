# 介绍与安装

`initearth/think-uploader` 面向 **ThinkPHP 8.1+ / PHP 8.4+**，在官方体系之上补齐「上传 → 校验 → 存储 → 统一响应」这一条链路：

- **存储**：基于官方 [`topthink/think-filesystem`](https://github.com/top-think/think-filesystem)，磁盘统一在 `config/filesystem.php` 管理；本包通过 `Initearth\ThinkUploader\Filesystem` 扩展驱动解析，未命中时回退官方实现。
- **校验**：直接调用框架原生 `think\Validate`，支持 `fileSize`、`fileExt`、`fileMime`、`image` 等规则及多文件数组；默认启用扩展名白名单、文件头 MIME 嗅探与路径穿越防护。
- **响应**：业务结果以 `UploadResult` 返回，默认由 [`initearth/think-response`](https://github.com/initearth/think-response) 适配为 `JsonResponse`。

## 环境要求

| 项目 | 要求 |
| --- | --- |
| PHP | `>=8.4` |
| 扩展 | 直接依赖 `ext-fileinfo`；随包云 SDK 还需 `ext-json`、`ext-curl`、`ext-simplexml`、`ext-xml`、`ext-mbstring`、`ext-libxml` |
| `topthink/framework` | `^8.1` |
| `topthink/think-filesystem` | `^3.0` |
| `initearth/think-response` | `^9.0` |
| 内置云 SDK | `alibabacloud/oss-v2:^0.4`、`qcloud/cos-sdk-v5:^2.6.17`、`initearth/qiniu-php-sdk:^8.4` |

## 安装

```bash
composer require initearth/think-uploader
php think vendor:publish
```

Composer 自动注册服务 `Initearth\ThinkUploader\Service` 与默认配置 `uploader`；`vendor:publish` 将默认配置发布到宿主项目的 `config/uploader.php`。

## 第一个上传接口

先在 `config/filesystem.php` 中声明磁盘（详见 [配置](/guide/config)）：

```php
return [
    'default' => 'initearth',
    'disks' => [
        'initearth' => [
            'type' => 'initearth',
            'domain' => env('APP_URL', ''),
        ],
    ],
];
```

然后在控制器中直接返回统一响应：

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

成功时返回：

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

## 下一步

- [配置](/guide/config)：磁盘、默认规则与响应文案
- [API 参考](/guide/api)：门面方法、上传选项与异常
- [驱动总览](/guide/drivers)：8 种存储驱动与选型
- [示例](/guide/examples)：多文件、图片校验、命名规则与底层操作
