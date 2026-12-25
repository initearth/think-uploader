# initearth/think-uploader

[![PHP](https://img.shields.io/badge/PHP-%3E%3D8.4-777BB4?logo=php)](https://www.php.net/)
[![ThinkPHP](https://img.shields.io/badge/ThinkPHP-%5E8.1-00A1D6)](https://www.thinkphp.cn/)
[![License](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

面向 **ThinkPHP 8.1+ / PHP 8.4+** 的文件上传扩展。不另造存储与校验体系：磁盘沿用官方 [`topthink/think-filesystem`](https://github.com/top-think/think-filesystem)，校验直接使用框架原生 `validate()`，结果由 [`initearth/think-response`](https://github.com/initearth/think-response) 输出统一 `JsonResponse`。

[文档站](https://initearth.github.io/think-uploader/) · [GitHub 仓库](https://github.com/initearth/think-uploader)

## 核心能力

- **官方磁盘，开箱即用**：`initearth` 公开磁盘默认写入 `public/storage`、返回 `/storage/...`，支持 `domain` 生成绝对 URL；`local` 等官方驱动自动回退。
- **云存储直连官方 SDK**：阿里云 OSS、腾讯云 COS、七牛 Kodo 分别基于 `alibabacloud/oss-v2`、`qcloud/cos-sdk-v5`、`initearth/qiniu-php-sdk`，由本包提供 Flysystem 适配器，无中间封装层。
- **统一响应与异常**：成功、校验失败、存储失败均返回 `JsonResponse`；`UploadException` 实现 `ResponsiveException`，4xx 映射 `error`、5xx 映射 `fail`，未知异常仅写日志不泄露内部消息。
- **原生校验**：`fileSize`、`fileExt`、`fileMime`、`image` 等规则直接交给 ThinkPHP `validate()`，单文件与多文件数组天然支持。
- **可靠写入**：多文件写入失败自动回滚已写入路径；统一 `url` / `signed` / `expire` 解析与 Flysystem 路径规范化。

## 环境要求

| 项目 | 要求 |
| --- | --- |
| PHP | `>=8.4`，需 `ext-fileinfo`；随包 SDK 还需 `ext-json`、`ext-curl`、`ext-simplexml`、`ext-xml`、`ext-mbstring`、`ext-libxml` |
| `topthink/framework` | `^8.1` |
| `topthink/think-filesystem` | `^3.0` |
| `initearth/think-response` | `^9.0` |
| `alibabacloud/oss-v2` | `^0.4` |
| `qcloud/cos-sdk-v5` | `^2.6` |
| `initearth/qiniu-php-sdk` | `dev-main` |

## 安装

```bash
composer require initearth/think-uploader
php think vendor:publish
```

服务与默认配置由 Composer 自动注册；`vendor:publish` 会在宿主项目生成 `config/uploader.php`。

## 快速开始

在官方 `config/filesystem.php` 中配置磁盘：

```php
return [
    'default' => 'initearth',
    'disks' => [
        'initearth' => [
            'type' => 'initearth',
            'domain' => env('APP_URL', ''), // 可选，设置后 url() 返回绝对地址
        ],
    ],
];
```

控制器中返回统一响应：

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

成功响应：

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

多文件使用 `Uploader::uploadMany('images', 'initearth')`，删除使用 `Uploader::delete('images/20261225/a1b2c3d4e5f6.png', 'initearth')`。

## 存储驱动

| `type` | 存储服务 | 依赖 | 状态 |
| --- | --- | --- | --- |
| `initearth` | 公开本地磁盘 | 无（继承官方 `Local`） | 已内置 |
| `aliyun` | 阿里云 OSS | `alibabacloud/oss-v2` | 已内置 |
| `qcloud` | 腾讯云 COS | `qcloud/cos-sdk-v5` | 已内置 |
| `qiniu` | 七牛云 Kodo | `initearth/qiniu-php-sdk` | 已内置 |
| `s3` | AWS S3 / 兼容 S3 | `league/flysystem-aws-s3-v3` | 按需安装 |
| `google` | Google Cloud Storage | `league/flysystem-google-cloud-storage` | 按需安装 |
| `ftp` | FTP | `league/flysystem-ftp` + `ext-ftp` | 按需安装 |
| `sftp` | SFTP | `league/flysystem-sftp-v3` | 按需安装 |

可选驱动未安装依赖时，会返回 `status: fail` 并在 `error.driver` / `error.package` 中给出 `composer require` 提示。完整配置项与 URL 规则见 [驱动总览](https://initearth.github.io/think-uploader/guide/drivers)。

## 上传配置

`config/uploader.php` 控制默认磁盘、默认校验规则及响应文案：

```php
return [
    'default' => 'initearth',          // 优先于 filesystem.default
    'verify_remote_meta' => false,     // true 时从存储服务二次校验 size/mime
    'rules' => [
        'fileSize' => 10 * 1024 * 1024,
    ],
    'response' => [
        'success_message' => '上传成功',
        'error_message'   => '上传参数校验失败',
        'fail_message'    => '文件上传失败',
        'include_url'     => true,
        'include_meta'    => true,
    ],
];
```

## 文档

- [介绍与安装](https://initearth.github.io/think-uploader/guide/)
- [配置](https://initearth.github.io/think-uploader/guide/config)
- [API 参考](https://initearth.github.io/think-uploader/guide/api)
- [统一响应](https://initearth.github.io/think-uploader/guide/response)
- [存储磁盘](https://initearth.github.io/think-uploader/guide/filesystem)
- [驱动总览](https://initearth.github.io/think-uploader/guide/drivers)
- [示例](https://initearth.github.io/think-uploader/guide/examples)

## 授权

MIT
