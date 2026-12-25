---
layout: home

hero:
  name: think-uploader
  text: ThinkPHP 8 文件上传与统一响应
  tagline: 基于 Flysystem 的多存储上传扩展，集成 initearth/think-response 规范输出
  actions:
    - theme: brand
      text: 快速开始
      link: /guide/
    - theme: alt
      text: API 参考
      link: /guide/api

features:
  - title: 多存储统一封装
    details: 兼容 hulang/think-filesystem 的 disks.* 结构与 10 种驱动，本地与云端使用同一套 API。
  - title: 统一响应输出
    details: 上传成功、校验失败、存储失败均由 initearth/think-response 返回 JsonResponse，无需手写响应包装。
  - title: 三级校验规则
    details: 文件大小、后缀、MIME 白名单支持全局、磁盘与单次上传覆盖，安全策略清晰可控。
  - title: 轻量按需安装
    details: 云存储 SDK 均为可选依赖，只安装实际使用的适配器，核心包保持精简。
---
