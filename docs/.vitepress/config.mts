import { defineConfig } from 'vitepress'

export default defineConfig({
  lang: 'zh-CN',
  title: 'think-uploader',
  description: '基于官方 think-filesystem 与 validate 的 ThinkPHP 8 文件上传扩展，集成 initearth/think-response 提供统一响应。',
  base: '/think-uploader/',
  lastUpdated: true,
  head: [
    ['meta', { name: 'theme-color', content: '#3c8772' }]
  ],
  themeConfig: {
    nav: [
      { text: '首页', link: '/' },
      { text: '指南', link: '/guide/', activeMatch: '^/guide/' },
      { text: 'API 参考', link: '/guide/api', activeMatch: '^/guide/api' }
    ],
    sidebar: {
      '/guide/': [
        {
          text: '开始',
          items: [
            { text: '介绍与安装', link: '/guide/' },
            { text: '配置', link: '/guide/config' }
          ]
        },
        {
          text: '核心能力',
          items: [
            { text: '统一响应', link: '/guide/response' },
            { text: '存储磁盘', link: '/guide/filesystem' },
            { text: 'API 参考', link: '/guide/api' },
            { text: '示例', link: '/guide/examples' }
          ]
        }
      ]
    },
    socialLinks: [
      { icon: 'github', link: 'https://github.com/initearth/think-uploader' }
    ],
    search: {
      provider: 'local'
    },
    outline: {
      level: [2, 3],
      label: '本页目录'
    },
    docFooter: {
      prev: '上一篇',
      next: '下一篇'
    },
    lastUpdated: {
      text: '最后更新'
    },
    editLink: {
      pattern: 'https://github.com/initearth/think-uploader/edit/main/docs/:path',
      text: '在 GitHub 上编辑此页'
    },
    footer: {
      message: 'MIT Licensed',
      copyright: 'Copyright © initearth'
    }
  }
})
