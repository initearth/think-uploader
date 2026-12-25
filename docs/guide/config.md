# 配置

执行 `php think vendor:publish` 后，配置文件位于 `config/uploader.php`。包内默认配置见 `src/config.php`，未发布时自动生效。

## 完整示例

```php
<?php

return [
    // 默认磁盘名称
    'default' => 'local',

    // 磁盘配置，结构与 hulang/think-filesystem 的 disks.* 保持一致
    'disks' => [
        'local' => [
            'type' => 'local',
            // 留空时默认使用应用根目录下的 public/uploads
            'root' => '',
            'url' => '/uploads',
            'visibility' => 'public',
            // true 时写入失败抛出异常，false 时返回统一 fail 响应
            'throw' => false,
        ],
        'aliyun' => [
            'type' => 'aliyun',
            'access_id' => env('OSS_ACCESS_ID'),
            'access_secret' => env('OSS_ACCESS_SECRET'),
            'bucket' => env('OSS_BUCKET'),
            'endpoint' => env('OSS_ENDPOINT'),
            'isCName' => true,
            'cdnUrl' => '',
            'prefix' => '',
        ],
    ],

    // 上传校验规则（可在磁盘或单次上传中覆盖）
    'validate' => [
        'size' => 10 * 1024 * 1024, // 单文件最大字节数，0 表示不限制
        'ext'  => 'jpg,jpeg,png,gif,webp',
        'mime' => '',               // 逗号分隔的 MIME 白名单，空为不限制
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

## 通用磁盘选项

| 选项 | 说明 |
| --- | --- |
| `type` | 驱动类型，默认 `local`；可选 `aliyun`、`qiniu`、`qcloud`、`obs`、`s3`、`google`、`ftp`、`sftp`、`web` |
| `root` | 本地根目录或云存储子目录前缀；本地驱动留空时默认 `public/uploads` |
| `url` | 公开访问地址根路径，用于生成 `url` 字段 |
| `prefix` | 路径前缀，由 `PathPrefixer` 统一处理 |
| `path_prefix` | 可选，使用 `PathPrefixedAdapter` 包装适配器（需安装 `league/flysystem-path-prefixing`） |
| `read_only` | 设为 `true` 时包装只读适配器（需安装 `league/flysystem-read-only`） |
| `visibility` | 文件可见性，`public` 或 `private` |
| `directory_visibility` | 目录可见性 |
| `throw` | 写入、删除失败时是否抛出 Flysystem 异常，默认 `false` |
| `validate` | 磁盘级校验规则，覆盖全局 `validate` |
| `response` | 磁盘级响应配置，覆盖全局 `response` |

## 规则优先级

校验规则与响应文案按以下顺序生效（后者覆盖前者）：

1. 全局 `validate` / `response`
2. 磁盘 `disks.{name}.validate` / `disks.{name}.response`
3. 单次上传参数 `$options['validate']` 或 `Uploader::upload()` 的 `$rules`

例如只允许某个磁盘上传大文件：

```php
'disks' => [
    'backup' => [
        'type' => 'local',
        'root' => storage_path('backup'),
        'validate' => ['size' => 100 * 1024 * 1024, 'ext' => 'zip'],
    ],
],
```
