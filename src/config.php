<?php

declare(strict_types=1);

// 由 `php think vendor:publish` 发布到宿主项目的 config/uploader.php；未发布时由包内兜底加载。
return [
    // 默认磁盘名称
    'default' => 'local',

    // 磁盘配置：与 hulang/think-filesystem 保持一致的 disks.* 结构
    'disks' => [
        'local' => [
            'type' => 'local',
            // 留空时默认使用应用根目录下的 public/uploads
            'root' => '',
            'url' => '/uploads',
            'visibility' => 'public',
            'throw' => false,
        ],
    ],

    // 上传校验规则（可在磁盘或单次上传中覆盖）
    // size: 单文件最大字节数，0 表示不限制
    // ext / mime: 英文逗号分隔的白名单，空字符串表示不限制
    'validate' => [
        'size' => 10 * 1024 * 1024,
        'ext' => '',
        'mime' => '',
    ],

    // 统一响应文案与字段控制（由 initearth/think-response 输出）
    'response' => [
        'success_message' => '上传成功',
        'error_message' => '上传参数校验失败',
        'fail_message' => '文件上传失败',
        'include_url' => true,
        'include_meta' => true,
    ],
];
