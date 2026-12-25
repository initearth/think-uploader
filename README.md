# initearth/think-uploader

[![PHP](https://img.shields.io/badge/PHP-%3E%3D8.4-777BB4?logo=php)](https://www.php.net/)
[![ThinkPHP](https://img.shields.io/badge/ThinkPHP-%5E8.1-00A1D6)](https://www.thinkphp.cn/)
[![License](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

面向 **ThinkPHP 8.1+** / **PHP 8.4+** 的文件上传扩展包。参考 [hulang/think-filesystem](https://github.com/hulang/think-filesystem) 的磁盘与驱动设计，基于 `league/flysystem` 统一本地与云存储操作，并依赖 [initearth/think-response](https://github.com/initearth/think-response) 输出统一响应结构。

文档站：<https://initearth.github.io/think-uploader/> · 仓库地址：<https://github.com/initearth/think-uploader> · [ThinkPHP-PanGu 索引](https://initearth.github.io/ThinkPHP-PanGu/)

## 特性

- 兼容 `hulang/think-filesystem` 的 `disks.*` 配置结构与 10 种存储驱动：`local`、`aliyun`、`qiniu`、`qcloud`、`obs`、`s3`、`google`、`ftp`、`sftp`、`web`。
- 上传成功、校验失败、存储失败均通过 `initearth/think-response` 返回 `JsonResponse`，格式与宿主 API 保持一致。
- 内置文件大小、后缀、MIME 白名单校验，支持全局 / 磁盘 / 单次上传三级覆盖。
- `UploadException` 实现 `ResponsiveException`，启用 think-response 异常处理器后可自动转成统一响应。
- 云存储 SDK 全部为可选依赖，按需 `composer require`，核心安装轻量。
- 保留 Flysystem 原生文件操作（`putFile`、`url`、`delete`、`exists`、`download` 等），便于平滑迁移。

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

服务与默认配置由 Composer 自动注册；发布配置到宿主项目：

```bash
php think vendor:publish
```

按需安装云存储适配器：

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

## 配置

配置文件 `config/uploader.php`：

```php
return [
    'default' => 'local',

    'disks' => [
        'local' => [
            'type' => 'local',
            'root' => '',        // 留空默认为应用 public/uploads 目录
            'url'  => '/uploads',
            'visibility' => 'public',
            'throw' => false,    // true 时写入失败抛出异常而非返回 false
        ],
        'aliyun' => [
            'type' => 'aliyun',
            'access_id' => env('OSS_ACCESS_ID'),
            'access_secret' => env('OSS_ACCESS_SECRET'),
            'bucket' => env('OSS_BUCKET'),
            'endpoint' => env('OSS_ENDPOINT'),
            'isCName' => true,
        ],
        'qiniu' => [
            'type' => 'qiniu',
            'access_key' => env('QINIU_ACCESS_KEY'),
            'secret_key' => env('QINIU_SECRET_KEY'),
            'bucket' => env('QINIU_BUCKET'),
            'domain' => env('QINIU_DOMAIN'),
        ],
        'qcloud' => [
            'type' => 'qcloud',
            'region' => env('COS_REGION'),
            'app_id' => env('COS_APP_ID'),
            'secret_id' => env('COS_SECRET_ID'),
            'secret_key' => env('COS_SECRET_KEY'),
            'bucket' => env('COS_BUCKET'),
            'cdn' => env('COS_CDN'),
        ],
        's3' => [
            'type' => 's3',
            'credentials' => [
                'key' => env('S3_KEY'),
                'secret' => env('S3_SECRET'),
            ],
            'region' => env('S3_REGION'),
            'version' => 'latest',
            'bucket' => env('S3_BUCKET'),
        ],
        // 同理支持 obs / google / ftp / sftp / web
    ],

    // 上传校验：size 单位字节（0 不限制），ext / mime 为英文逗号分隔白名单
    'validate' => [
        'size' => 10 * 1024 * 1024,
        'ext'  => 'jpg,jpeg,png,gif,webp',
        'mime' => '',
    ],

    // 统一响应文案与字段
    'response' => [
        'success_message' => '上传成功',
        'error_message'   => '上传参数校验失败',
        'fail_message'    => '文件上传失败',
        'include_url'     => true,
        'include_meta'    => true,
    ],
];
```

`validate` 与 `response` 均可在 `disks.*` 中按磁盘覆盖。

## 使用

### 控制器中上传（推荐）

```php
<?php

namespace app\controller;

use Initearth\ThinkUploader\facade\Uploader;

class UploadController
{
    public function image()
    {
        // 直接返回 initearth/think-response 的 JsonResponse
        return Uploader::upload('image', 'local', [
            'size' => 5 * 1024 * 1024,
            'ext'  => 'jpg,jpeg,png,webp',
        ], [
            'directory' => 'images', // 可选，保存子目录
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

校验失败响应（HTTP 400）：

```json
{
  "status": "error",
  "code": 400,
  "message": "上传参数校验失败",
  "data": {},
  "error": {
    "ext": "仅允许上传以下后缀：jpg, jpeg, png, webp"
  }
}
```

写入失败响应（HTTP 500）：

```json
{
  "status": "fail",
  "code": 500,
  "message": "文件上传失败",
  "data": {},
  "error": {
    "error": "..."
  }
}
```

### 直接上传 `think\File` 对象

```php
use Initearth\ThinkUploader\facade\Uploader;

$response = Uploader::disk('aliyun')->upload(
    $request->file('file'),
    'docs',
    null,
    ['name_rule' => 'sha256', 'visibility' => 'public']
);

return $response;
```

`name_rule` 支持 `hash` 算法名（如 `sha256`）、闭包或可调用对象；默认按日期目录 + MD5 生成文件名。

### 统一删除响应

```php
return Uploader::disk('local')->deleteResponse('images/20261225/a1b2c3d4e5f6.png');
```

### 原生 Flysystem 操作

```php
$disk = Uploader::disk('local');

$path = $disk->putFile('photos', $request->file('image'));
$url  = $disk->url($path);
$disk->exists($path);
$disk->size($path);
$disk->mimeType($path);
$disk->delete($path);
$disk->download($path, 'avatar.png');
```

### 自定义驱动

```php
use Initearth\ThinkUploader\Driver;
use Initearth\ThinkUploader\facade\Uploader;
use League\Flysystem\FilesystemAdapter;

Uploader::extend('custom', function ($app, array $config): Driver {
    return new class ($config) extends Driver {
        protected function createAdapter(): FilesystemAdapter
        {
            return new MyAdapter($this->config);
        }
    };
});
```

## 与 think-response 的集成

- `Uploader::upload()` 与 `Driver::upload()` / `deleteResponse()` 直接返回 `Initearth\ThinkResponse\http\JsonResponse`。
- `Initearth\ThinkUploader\exception\UploadException` 实现 `Initearth\ThinkResponse\contract\ResponsiveException`，在宿主 `config/think_response.php` 中开启 `exception.enable = true` 后，磁盘不存在、驱动未安装等异常也会被统一格式化。
- 响应文案、字段裁剪由 `config/uploader.php` 的 `response` 节点控制；业务码与 HTTP 状态映射由 `initearth/think-response` 统一管理。

## 致谢

- [hulang/think-filesystem](https://github.com/hulang/think-filesystem)
- [league/flysystem](https://flysystem.thephpleague.com/)
- [initearth/think-response](https://github.com/initearth/think-response)

## 授权

MIT
