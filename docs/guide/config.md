# 配置

## 1. 存储磁盘：`config/filesystem.php`

本包不接管磁盘配置，磁盘统一由 ThinkPHP 官方 `topthink/think-filesystem` 管理：

```php
<?php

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

详见 [存储磁盘](/guide/filesystem)。

## 2. 上传规则与响应：`config/uploader.php`

执行 `php think vendor:publish` 后生成：

```php
<?php

return [
    // 默认磁盘，对应 config/filesystem.php 中的 disks.*，优先于 filesystem.default
    'default' => 'initearth',

    // 是否从存储服务二次校验 size/mime（默认使用本地 UploadedFile 元信息）
    'verify_remote_meta' => false,

    // ThinkPHP 原生文件验证规则，直接传给 validate()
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

## 原生验证规则

`rules` 与 `Uploader::upload()` 的 `$rules` 参数都直接使用 ThinkPHP 原生规则，支持数组或字符串形式：

| 规则 | 说明 | 示例 |
| --- | --- | --- |
| `fileSize` | 单文件最大字节数 | `'fileSize' => 5 * 1024 * 1024` |
| `fileExt` | 允许的文件后缀，逗号分隔或数组 | `'fileExt' => 'jpg,jpeg,png'` |
| `fileMime` | 允许的 MIME 类型，逗号分隔或数组 | `'fileMime' => 'image/jpeg,image/png'` |
| `image` | 校验图片宽高与类型 | `'image' => '200,200,jpg'` |

也可使用字符串写法，如 `'fileSize:10485760|fileExt:jpg,png'`。

## 规则生效优先级

1. 未传 `$rules` 且未传 `$options['validate']` 时，使用 `config/uploader.php` 的 `rules`；
2. 传入 `$rules` 或 `$options['validate']` 时，完全覆盖配置中的默认规则（`$options['validate']` 优先于 `$rules`）。

## 响应配置

`response` 节点控制统一响应文案及 `data` 字段：

- `success_message` / `error_message` / `fail_message`：响应 `message`
- `include_url`：是否包含 `url`
- `include_meta`：是否包含 `size`、`mime`；默认直接取本地 `UploadedFile` 的元信息，避免对远程存储发起额外的 `fileSize()` / `mimeType()` 请求，设置 `uploader.verify_remote_meta => true` 可改为从存储服务二次校验
