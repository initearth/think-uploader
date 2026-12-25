---
layout: home

hero:
  name: think-uploader
  text: ThinkPHP 8 文件上传与统一响应
  tagline: 基于官方 think-filesystem 与 validate，输出 initearth/think-response 统一响应
  actions:
    - theme: brand
      text: 快速开始
      link: /guide/
    - theme: alt
      text: API 参考
      link: /guide/api

features:
  - title: 遵循官方规范
    details: 基于 topthink/think-filesystem 扩展远程存储驱动，校验层直接用 ThinkPHP 原生文件验证规则。
  - title: 统一响应输出
    details: 成功、校验失败、存储失败均由 initearth/think-response 返回 JsonResponse，格式与宿主 API 一致。
  - title: 单文件与多文件
    details: upload() 自动识别单/多文件，uploadMany() 显式返回 files 列表，原生支持 fileSize、fileExt、fileMime、image。
  - title: 本地与远程存储开箱即用
    details: 封装 initearth 公开磁盘（支持 domain 绝对 URL），内置阿里云 OSS、七牛、腾讯云 COS 驱动，另支持 S3、GCS、FTP、SFTP。
---
