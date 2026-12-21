# 文派文档（WPDocs）v0.4.0 原型签字单（APPROVAL）

- **插件目录**：`wpdocs`（档 A）
- **套件版本**：与 `lib/wenpai-admin-ui/VERSION` 同步（v0.13.7 起顶栏不限 3 个）
- **原型生成器**：`prototypes/wpdocs/build.php`

## 范围（2026-11-21 拍板）

- 本版只理顺现行 0.3.0 四块：CocoBook、多平台 Git、文章绑定、旧链跳转。
- 本机文档库（CPT / 前台 `/docs/`）与后台使用手册后置，本版界面不出现。

## 界面结构

- 顶栏按模块拆：`概览 | 文档源 | 文章绑定 | 旧链跳转 | 设置`，右上 `帮助 | 反馈`。
- 不用「简单 / 高级」切换；低频项在所属卡片底部折叠。
- 概览：四项指标 + 「文档源」通栏卡 + 「最近动态」通栏卡。
- 文档源：CocoBook 卡、Git 卡（副仓与 Webhook 折叠在卡内）、同步日志；同步按钮放在各自卡片底部。
- 设置：渲染与跳转开关、缓存与探针（常量状态折叠）、导出 / 导入 / 重置。

## 页面

`overview.html`、`overview-empty.html`、`sources.html`、`bindings.html`、`redirects.html`、`settings.html`、`help.html`

## 自动化门禁

- [x] `php prototypes/wpdocs/build.php --check`
- [x] `wenpai-admin-lint.py --prototype-dir prototypes/wpdocs`
- [x] `wenpai-admin-lint.py --plugin-root . --tier A --strict`
- [x] `wenpai-admin-visual-gate.js`（4 视口 × 7 页）

## 人工签字

- **状态**：待确认（确认后改 `src/Admin/views/*` 与 `Menu.php` 路由）
- **审阅人**：
- **日期**：
- **意见**：
