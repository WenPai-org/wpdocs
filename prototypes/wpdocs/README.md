# 文派文档（WPDocs）v0.4.0 精简静态原型

本版本聚焦理顺现行 0.3.0 核心功能（CocoBook / 多平台 Git / 文章绑定 / 旧链跳转），本机文档库与后台使用手册后置到下一阶段。

全部 `.html` 由 `prototypes/wpdocs/build.php` 调用仓内 `lib/wenpai-admin-ui` 真实组件生成，无额外原型导航条，直接通过顶栏「概览 | 设置 | 工具」与右上「帮助」浏览。

## 页面清单

1. `overview.html`（`index.html` 同页）：概览主屏（四项核心指标 + 通道抽屉 + 文档源与左三角折叠探针 + 最近动态与待处理 404）；另附 `overview-empty.html` 初始未配置态。
2. `settings.html` / `settings-advanced.html`：模块折叠卡片式设置（CocoBook、Git 仓库、文章绑定、旧链跳转按需展开，单页不堆长表单；高级模式收拢多 Git 副仓、Webhook、缓存巡检与 `wp-config.php` 常量状态）。
3. `tools.html` / `tools-bindings.html` / `tools-redirects.html` / `tools-migrate.html`：同步、绑定、跳转（含路径模拟测试）、配置导入导出与重置。
4. `help.html`：3 组折叠式快速配置指引。
