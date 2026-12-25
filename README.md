# initearth/think-uploader

[![PHP](https://img.shields.io/badge/PHP-%3E%3D8.4-777BB4?logo=php)](https://www.php.net/)
[![ThinkPHP](https://img.shields.io/badge/ThinkPHP-%5E8.1-00A1D6)](https://www.thinkphp.cn/)
[![License](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

面向 **ThinkPHP 8.1+** / **PHP 8.4+** 的文件上传扩展包。遵循 [ThinkPHP 8.0 官方上传文档](https://doc.thinkphp.cn/v8_0/upload.html)：存储层基于官方 [`topthink/think-filesystem`](https://github.com/top-think/think-filesystem) 封装 `initearth` 公开磁盘并扩展远程存储驱动（阿里云 OSS、七牛、腾讯云 COS 开箱即用；另支持 S3、Google Cloud Storage、FTP、SFTP），校验层直接使用框架原生 `validate()`（`fileSize` / `fileExt` / `fileMime` / `image`），并由 [initearth/think-response](https://github.com/initearth/think-response) 输出统一响应。

文档站：<https://initearth.github.io/think-uploader/> · 仓库地址：<https://github.com/initearth/think-uploader>

## 特性

- `initearth` 公开磁盘：继承官方 `Local`，默认落盘 `public/storage`、访问路径 `/storage`，支持 `domain` 生成绝对 URL；`local` 自动回退官方实现。
- 内置远程驱动：继承官方 `think\filesystem\Driver`，提供 `aliyun`、`qiniu`、`qcloud`、`s3`、`google`、`ftp`、`sftp` 七种驱动。
- 国内云存储开箱即用：阿里云 OSS、腾讯云 COS、七牛云 Kodo 分别直接基于 `alibabacloud/oss-v2`、`qcloud/cos-sdk-v5`、`initearth/qiniu-php-sdk`；其余可选依赖按需安装，未安装时给出明确的 `composer require` 提示并转为统一失败响应。
- 原生校验：直接复用 ThinkPHP 的 `fileSize`、`fileExt`、`fileMime`、`image` 规则，天然支持单文件与多文件数组。
- 统一响应：成功、校验失败、存储失败均由 `initearth/think-response` 返回 `JsonResponse`。
- 单/多文件自动适配：`upload()` 自动识别单文件与多文件，`uploadMany()` 显式返回 `data.files`。
- 异常集成：`UploadException` 实现 `ResponsiveException`，可接入 think-response 异常处理器；4xx 映射 `error`、5xx 映射 `fail`，未知异常仅写日志（`Psr\Log\LoggerInterface`）不向客户端泄露内部消息。
- 可靠写入：多文件上传中途失败自动回滚已写入文件；统一 `signed` / `expire` 临时签名 URL，路径经 Flysystem 规范化。

## 环境要求

| 依赖 | 版本 |
| --- | --- |
| PHP | `>=8.4`（需 `ext-fileinfo`、`ext-json`） |
| topthink/framework | `^8.1` |
| topthink/think-filesystem | `^3.0` |
| initearth/think-response | `^9.0` |
| alibabacloud/oss-v2 | `^0.4` |
| qcloud/cos-sdk-v5 | `^2.6` |
| initearth/qiniu-php-sdk | `dev-main` |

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
    'default' => 'initearth',
    'disks' => [
        'initearth' => [
            'type' => 'initearth',
            // 默认 root = public_path('storage')、url = '/storage'、visibility = 'public'
            'domain' => env('APP_URL', ''), // 可选：配置后 url() 返回绝对地址
        ],
    ],
];
```

`type=initearth` 对应 `Initearth`（继承官方 `Local`）：`domain` 为空时返回 `/storage/...` 相对路径；配置 `domain` 后返回 `https://example.com/storage/...`；若 `url` 本身已是绝对地址则忽略 `domain`。

### 内置与可选存储驱动

`initearth`、`aliyun`、`qiniu`、`qcloud` 开箱即用，其余驱动按需安装适配器依赖：

| `type` | 存储服务 | 需要安装 |
| --- | --- | --- |
| `initearth` | 公开本地磁盘 | 已内置（`Initearth`，继承官方 `Local`） |
| `aliyun` | 阿里云 OSS | 已内置（`alibabacloud/oss-v2` 官方 SDK + 自研 Flysystem 适配器） |
| `qiniu` | 七牛云 Kodo | 已内置（`initearth/qiniu-php-sdk` + 自研 Flysystem 适配器） |
| `qcloud` | 腾讯云 COS | 已内置（`qcloud/cos-sdk-v5` 官方 SDK + 自研 Flysystem 适配器） |
| `s3` | AWS S3 / 兼容 S3 | `composer require league/flysystem-aws-s3-v3` |
| `google` | Google Cloud Storage | `composer require league/flysystem-google-cloud-storage` |
| `ftp` | FTP | `composer require league/flysystem-ftp`（另需 `ext-ftp`） |
| `sftp` | SFTP | `composer require league/flysystem-sftp-v3` |

然后在 `config/filesystem.php` 中增加 `disks.*`：

```php
'aliyun' => [
    'type' => 'aliyun',
    'access_key_id' => env('OSS_ACCESS_KEY_ID'),
    'access_key_secret' => env('OSS_ACCESS_KEY_SECRET'),
    'bucket' => env('OSS_BUCKET'),
    'region' => env('OSS_REGION', 'cn-hangzhou'),
    'endpoint' => env('OSS_ENDPOINT'),
    'domain' => env('OSS_CDN_DOMAIN', ''),
    'prefix' => '',
],
's3' => [
    'type' => 's3',
    'credentials' => ['key' => env('S3_KEY'), 'secret' => env('S3_SECRET')],
    'region' => env('S3_REGION'),
    'version' => 'latest',
    'bucket' => env('S3_BUCKET'),
    'url' => env('S3_CDN_URL', ''),
],
```

配置为 `url` 时优先作为访问域名；未配置时按 `signed` / `expire` 生成临时签名 URL（S3 默认开启），或由适配器 `getUrl()` 生成。上传时指定磁盘名即可：`Uploader::upload('file', 'aliyun')`。各驱动完整配置见 [驱动总览](https://initearth.github.io/think-uploader/guide/drivers)。

### 2. 上传配置（`config/uploader.php`）

```php
return [
    // 默认磁盘，对应 config/filesystem.php 中的 disks.*，优先于 filesystem.default
    'default' => 'initearth',

    // 是否从存储服务二次校验 size/mime（默认使用本地 UploadedFile 元信息）
    'verify_remote_meta' => false,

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
        return Uploader::upload('image', 'initearth', [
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
    "disk": "initearth"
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
return Uploader::uploadMany('images', 'initearth', [
    'fileSize' => 5 * 1024 * 1024,
    'fileExt'  => 'jpg,png',
]);
```

成功时 `data` 为：`{"files": [{ "path": "...", "url": "..." }, ...], "count": 2}`。

### 命名规则与删除

```php
// name_rule 透传至官方 Filesystem::putFile()，支持 hash 算法名或闭包
return Uploader::upload('file', 'initearth', ['fileExt' => 'pdf'], [
    'directory' => 'docs',
    'name_rule' => 'sha256',
]);

return Uploader::delete('docs/20261225/abc.pdf', 'initearth');
```

### 直接使用官方 Filesystem

需要下载、读取、复制等更底层操作时，直接使用 `think\facade\Filesystem`：

```php
use think\facade\Filesystem;

$path = Filesystem::disk('initearth')->putFile('topic', request()->file('image'));
$url  = Filesystem::disk('initearth')->url($path);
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
