# initearth/think-uploader

[![PHP](https://img.shields.io/badge/PHP-%3E%3D8.4-777BB4?logo=php)](https://www.php.net/)
[![ThinkPHP](https://img.shields.io/badge/ThinkPHP-%5E8.1-00A1D6)](https://www.thinkphp.cn/)
[![License](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

面向 **ThinkPHP 8.1+ / PHP 8.4+** 的文件上传扩展。不另造存储与校验体系：磁盘沿用官方 [`topthink/think-filesystem`](https://github.com/top-think/think-filesystem)，校验直接使用框架原生 `think\Validate`，默认输出由 [`initearth/think-response`](https://github.com/initearth/think-response) 适配为统一 `JsonResponse`。

[文档站](https://initearth.github.io/think-uploader/) · [GitHub 仓库](https://github.com/initearth/think-uploader)

## 核心能力

- **官方磁盘，开箱即用**：`initearth` 公开磁盘默认写入 `public/storage`、返回 `/storage/...`，支持 `domain` 生成绝对 URL；`local` 等官方驱动自动回退。
- **云存储直连官方 SDK**：阿里云 OSS、腾讯云 COS、七牛 Kodo 分别基于 `alibabacloud/oss-v2`、`qcloud/cos-sdk-v5`、`initearth/qiniu-php-sdk`，由本包提供 Flysystem 适配器，无中间封装层。
- **默认安全**：扩展名白名单、可执行后缀拦截、文件头 MIME 嗅探、路径穿越校验；`overwrite => false` 默认避免覆盖已有对象。
- **业务与响应解耦**：`uploadResult()` / `uploadManyResult()` / `deleteResult()` 返回纯 `UploadResult` DTO，可由 `ResultAdapter` 转换为任意响应格式。
- **统一响应与异常**：默认返回 `JsonResponse`；`UploadException` 实现 `ResponsiveException`，4xx 映射 `error`、5xx 映射 `fail`，内部诊断信息仅写日志不外泄。
- **原生校验**：`fileSize`、`fileExt`、`fileMime`、`image` 等规则直接交给 ThinkPHP `Validate`，单文件与多文件数组天然支持。
- **可靠写入**：多文件写入失败自动回滚已写入路径；统一 `url` / `signed` / `expire` 解析与 Flysystem 路径规范化。

## 环境要求

| 项目 | 要求 |
| --- | --- |
| PHP | `>=8.4`，需 `ext-fileinfo`；随包 SDK 还需 `ext-json`、`ext-curl`、`ext-simplexml`、`ext-xml`、`ext-mbstring`、`ext-libxml` |
| `topthink/framework` | `^8.1` |
| `topthink/think-filesystem` | `^3.0` |
| `initearth/think-response` | `^9.0` |
| `alibabacloud/oss-v2` | `^0.4` |
| `qcloud/cos-sdk-v5` | `^2.6.17` |
| `initearth/qiniu-php-sdk` | `^8.4` |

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
    'default' => 'uploads',
    'disks' => [
        'uploads' => [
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
        return Uploader::upload('image', 'uploads', [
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
    "disk": "uploads"
  },
  "error": {}
}
```

多文件使用 `Uploader::uploadMany('images', 'uploads')`，删除使用 `Uploader::delete('images/20261225/a1b2c3d4e5f6.png', 'uploads')`。不传磁盘名时默认使用 `uploads`。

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

可选驱动未安装依赖时，会返回 `status: fail` 与安全文案「存储驱动未安装」，具体缺失包名仅写入日志。完整配置项与 URL 规则见 [驱动总览](https://initearth.github.io/think-uploader/guide/drivers)。

## 上传配置

`config/uploader.php` 是上传策略的统一入口，控制默认磁盘、磁盘声明、安全策略、校验规则与响应文案：

```php
return [
    'default' => 'uploads',            // 优先于 filesystem.default
    'disks' => [                       // 默认磁盘声明，宿主 filesystem.disks 同名配置优先
        'uploads' => ['type' => 'initearth'],
    ],
    'verify_remote_meta' => false,     // true 时通过单次元数据请求二次校验 size/mime
    'security' => [
        'allowed_extensions' => [],    // 留空使用内置白名单；设置后仅允许列出的扩展名
        'forbid_executable' => true,   // 禁止 php / phtml / sh / html / svg 等脚本与可执行后缀
        'sniff_magic' => true,         // 按文件头嗅探真实 MIME，拦截伪装文件
    ],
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

上传选项支持 `directory`、`name_rule`、`write`、`validate`、`overwrite`（默认 `false`，同名文件自动追加 `-2`、`-3` 后缀，不覆盖已存在对象）。

## 业务结果与响应适配

`Uploader::uploadResult()`、`uploadManyResult()`、`deleteResult()` 返回 `Initearth\ThinkUploader\Value\UploadResult`，不依赖 HTTP 响应格式；默认门面方法通过 `ResultAdapter` 转成 `JsonResponse`。实现 `Initearth\ThinkUploader\Response\ResultAdapter` 并绑定容器即可替换输出格式。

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
