# 文派字库（WPFonts）设计规范

本插件的 WordPress 后台壳层、通用令牌、400 字重、间距刻度、图标与文案规范统一遵循公共设计规范：
[WenPai Admin UI DESIGN.md](https://feicode.com/WenPai-org/wenpai-admin-ui/src/branch/main/DESIGN.md)

本文件仅记录文派字库独有的字样展示、区块编辑器选字面板与前台字体渲染视觉规范。

## 1. 后台原型：资产库与字样预览

- **全宽字体样张条**：已安装字体包详情与目录预览使用 `.wpfonts-specimen`（定义于 `assets/css/wpfonts-admin.css`），采用全宽 `1200×280` 横幅比例、`object-fit: contain` 与左对齐展示，禁止方形裁切或拉伸字形。
- **字样画布表面**：样张预览区固定为纯白卡片底（`var(--wenpai-card)`）与 `6px` 圆角，保证宋体、黑体、楷体与手写体笔画边缘在高分屏与普通屏上均清晰可辨。
- **线路探测与合规扫描**：探测与合规检测结果以双编码状态（明确中文状态词 + 语义浅底/字色）展示；未执行扫描前显示清晰空态与操作入口，不摆空洞折线图。
- **自定义字体规则列表**：选择器规则采用紧凑数据行布局，聚焦当前生效状态与回退策略。

## 2. 区块编辑器选字集成

- 编辑器样式位于 `assets/css/wpfonts-editor.css`，仅注册轻量字体族选择列表（`.wpfonts-editor-list`）与说明条（`.wpfonts-editor-note`）。
- 面板内全部交互控件复用 WordPress `@wordpress/components` 原生按钮与排版，严禁在区块编辑器内加载 `wenpai-admin.css` 整页壳样式。
- 兼容 WordPress 7.1+ 编辑器 iframe 隔离，通过标准资源入队钩子在编辑画布内同步呈现已选字族效果。

## 3. 前台字体加载与排版纪律

- **异步按需分片**：前端分片字体样式通过 `assets/js/wpfonts-async-css.js` 异步按需注入，减少首屏阻塞；支持系统字体与文风 CDN 分片两种加载模式。
- **尊重宿主主题排版**：插件仅按用户配置的 CSS 选择器（如正文、标题、菜单）接管 `font-family` 与回退栈，不擅自修改宿主主题的字号、行高、字距、字重与文字颜色。
- **离线与回退保障**：远端字库不可达或离线时自动回退至系统无衬线/衬线字体栈，避免长时间文字隐形（FOIT）。
- **零空闲开销**：未启用字体接管规则的前台页面保持零插件样式与脚本输出。

## 4. 核心样式与脚本索引

| 文件 | 作用域 | 职责 |
|---|---|---|
| `assets/css/wpfonts-admin.css` | `.wenpai-app` | 全宽 `1200×280` 字体样张条与字库目录样式 |
| `assets/css/wpfonts-editor.css` | 区块编辑器侧栏 | 轻量字族选择列表与提示样式 |
| `assets/js/wpfonts-async-css.js` | 前台按需加载 | 异步注入分片字体样式，避免阻塞首屏 |

## 5. 多站点与白标约束

- 多站点环境下支持网络默认配置与子站按需覆写，字体缓存目录按站点隔离。
- 开启白标模式后，后台自动隐藏官方帮助外链及默认字体服务品牌推广入口。

## 6. 商店与仓库视觉资产

- 资源目录：`.wordpress-org/`（已写入 `.distignore`，不打入发行安装 ZIP）
- 商店品牌强调色：`#4E5D78`
- 视觉原型：`typographic-baseline-grid`（活字基线与中文字形网格构图，含浅色与深色两版横幅及 OG 卡片）

## 7. 本地检查

- 综合质量检查：`bash scripts/gate.sh verify-all`
- 公开文档检查：`python3 scripts/public-docs-gate.py`
