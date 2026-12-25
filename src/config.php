<?php

declare(strict_types=1);

// 由 `php think vendor:publish` 发布到宿主项目的 config/uploader.php。
// 磁盘配置（root / url / type）沿用官方 config/filesystem.php。
return [
    // 默认磁盘名称，优先于 filesystem.default
    'default' => 'uploads',

    // 默认磁盘声明：服务注册时合并到 filesystem.disks，宿主 config/filesystem.php 中的同名配置优先
    'disks' => [
        'uploads' => ['type' => 'initearth'],
    ],

    // 是否从存储服务二次校验 size/mime（默认使用本地 UploadedFile 元信息，避免远程 HEAD 请求）
    'verify_remote_meta' => false,

    // 上传安全策略：默认扩展名白名单、禁止可执行后缀、按文件头嗅探真实 MIME
    'security' => [
        // 留空使用 FileInspector::defaultExtensions()；设置后仅允许列表内扩展名
        'allowed_extensions' => [],
        'forbid_executable' => true,
        'sniff_magic' => true,
    ],

    // ThinkPHP 原生文件验证规则，支持 fileSize / fileExt / fileMime / image 等
    // 详见 https://doc.thinkphp.cn/v8_0/upload.html
    'rules' => [
        'fileSize' => 10 * 1024 * 1024,
        // 'fileExt'  => 'jpg,jpeg,png,gif,webp',
        // 'fileMime' => 'image/jpeg,image/png,image/gif,image/webp',
        // 'image'    => '200,200,jpg',
    ],

    // 统一响应文案与字段控制（由 initearth/think-response 输出）
    'response' => [
        'success_message' => '上传成功',
        'error_message'   => '上传参数校验失败',
        'fail_message'    => '文件上传失败',
        'include_url'     => true,
        'include_meta'    => true,
    ],
];
