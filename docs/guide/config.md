# 配置

本包只引入一份上传配置 `config/uploader.php`；磁盘配置完全沿用官方 `config/filesystem.php`。

## 1. 磁盘配置：`config/filesystem.php`

```php
<?php

return [
    'default' => 'initearth',

    'disks' => [
        'initearth' => [
            'type' => 'initearth',
            // 默认 root = public_path('storage')
            // 默认 url = '/storage'，visibility = 'public'
            'domain' => env('APP_URL', ''), // 可选：配置后 url() 返回绝对地址
        ],
    ],
];
```

`Initearth\ThinkUploader\Filesystem` 按 `disks.*.type` 优先解析本包 `src/Storage/Driver/` 下的驱动类，未命中时回退官方 `think\filesystem\driver\*`（如 `local`）。完整驱动列表见 [驱动总览](/guide/drivers)。

## 2. 上传配置：`config/uploader.php`

执行 `php think vendor:publish` 后生成，内容与包内 `src/config.php` 一致：

```php
<?php

return [
    // 默认磁盘名，对应 config/filesystem.php 的 disks.*；优先于 filesystem.default
    'default' => 'initearth',

    // 是否从存储服务二次校验 size/mime
    // false 时直接取本地 UploadedFile 元信息，避免额外的远程 HEAD 请求
    'verify_remote_meta' => false,

    // ThinkPHP 原生文件验证规则，留空表示不校验
    'rules' => [
        'fileSize' => 10 * 1024 * 1024,
        // 'fileExt'  => 'jpg,jpeg,png,gif,webp',
        // 'fileMime' => 'image/jpeg,image/png,image/gif,image/webp',
        // 'image'    => '200,200,jpg',
    ],

    // 统一响应文案与 data 字段控制
    'response' => [
        'success_message' => '上传成功',
        'error_message'   => '上传参数校验失败',
        'fail_message'    => '文件上传失败',
        'include_url'     => true,
        'include_meta'    => true,
    ],
];
```

### 默认磁盘优先级

1. `Uploader::upload()` / `delete()` 显式传入的 `$disk`；
2. `config/uploader.php` 的 `default`；
3. `config/filesystem.php` 的 `default`。

### 验证规则

`rules` 与 `Uploader::upload()` 的 `$rules` 参数均直接传给 ThinkPHP `validate()`，支持数组或字符串写法：

| 规则 | 说明 | 示例 |
| --- | --- | --- |
| `fileSize` | 单文件最大字节数 | `'fileSize' => 5 * 1024 * 1024` |
| `fileExt` | 允许的文件后缀，逗号分隔或数组 | `'fileExt' => 'jpg,jpeg,png'` |
| `fileMime` | 允许的 MIME 类型，逗号分隔或数组 | `'fileMime' => 'image/jpeg,image/png'` |
| `image` | 校验图片宽高与类型 | `'image' => '200,200,jpg,png'` |

字符串写法如 `'fileSize:5242880|fileExt:jpg,png'`。

**生效优先级**：`options.validate` > 方法参数 `$rules` > `config/uploader.php` 的 `rules`。传入规则会完全覆盖默认规则，不会合并。

### 响应字段

`response` 节点控制文案与 `data` 字段：

- `success_message` / `error_message` / `fail_message`：对应成功、校验失败、存储失败的 `message`；
- `include_url`：是否包含 `url`；生成失败时降级为 `null` 并记录日志；
- `include_meta`：是否包含 `size`、`mime`；默认取本地元信息，设置 `verify_remote_meta => true` 后改为从存储服务二次校验（失败时回退本地元信息）。

响应结构详见 [统一响应](/guide/response)。
