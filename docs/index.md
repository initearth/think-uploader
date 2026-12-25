---
layout: home

hero:
  name: think-uploader
  text: ThinkPHP 8 文件上传与统一响应
  tagline: 官方 think-filesystem 存储 · 原生 validate 校验 · initearth/think-response 统一输出
  actions:
    - theme: brand
      text: 快速开始
      link: /guide/
    - theme: alt
      text: 驱动总览
      link: /guide/drivers

features:
  - title: 沿用官方体系
    details: 磁盘配置交给 config/filesystem.php，校验交给 ThinkPHP 原生 think\Validate，并默认启用扩展名白名单与文件头嗅探。
  - title: 云存储直连官方 SDK
    details: OSS、COS、七牛分别基于 alibabacloud/oss-v2、qcloud/cos-sdk-v5、initearth/qiniu-php-sdk，开箱即用。
  - title: 统一响应与异常
    details: 上传、删除与驱动错误统一返回 JsonResponse；4xx 映射 error，5xx 映射 fail，未知异常不泄露内部消息。
  - title: 单/多文件与可靠写入
    details: upload() 自动识别单/多文件，uploadMany() 返回 files 列表；多文件写入失败自动回滚已写入路径。
---
