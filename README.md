<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".wordpress-org/og-1200x630-dark.png">
    <source media="(prefers-color-scheme: light)" srcset=".wordpress-org/og-1200x630.png">
    <img alt="文派文档（WPDocs）" src=".wordpress-org/og-1200x630.png" width="100%">
  </picture>
</p>

# 文派文档（WPDocs）

文派文档（`wpdocs`）用于连接 WordPress 站点与外部结构化文档来源（支持保留本地正文、BookStack 文档站读取或 Git 仓库双向同步），提供文档目录绑定、旧路径 301/302 跳转治理、多站点按 `blog_id` 独立文件缓存隔离以及文派生态能力契约。

## 核心特性

- **三种内容接入模式**：支持保留站点既有正文、从文档站（如 `docs.cocobook.com`）只读拉取渲染，或连接多平台 Git 仓库同步 Markdown 文档。
- **文档绑定与漂移检测**：支持页面与远端章节批量解析预览（`dry-run` 零写库）、元数据校验及目录缓存增量刷新。
- **旧路径跳转与 404 诊断**：内置跳转规则表与命中统计，便于文档改版后保持链接平稳过渡。
- **多站点缓存隔离**：多站点环境下自动按 `WP_CONTENT_DIR/cache/wpdocs/site-{blog_id}/` 隔离文件缓存，卸载时跨站安全清理。

## 环境要求与验证

- WordPress：`>= 6.0`（已测试至 `7.2`）
- PHP：`>= 8.0`
- 本地门禁验证：`bash scripts/gate.sh verify-all`

## 相关链接

- 官方主页与文档：https://wpcy.com/document
- 官方支持入口：https://wpcy.com/support
