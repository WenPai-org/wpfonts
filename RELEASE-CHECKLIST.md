# 1.3.0 发布核对清单

文派字库（`wpfonts`）线上 `updates.wenpai.net` 现役版本为 `1.1.0`，仓库既有标签为 `v1.1.0` 与 `v1.2.0`。为遵守诚实版本号与单调递增规则，开发期预发布系列统一转正定版为 **`1.3.0`**（插件头 `Version`、`WPFONTS_VERSION` 与 `readme.txt` `Stable tag` 一致为 `1.3.0`）。

Release checklist for WPFonts `1.3.0` (monotonically succeeding `v1.2.0` and online `1.1.0`). Plugin header `Version`, `WPFONTS_VERSION`, `readme.txt` `Stable tag`, and `languages/wpfonts.pot` `Project-Id-Version` are unified at `1.3.0`.

## 已完成项

- [x] **版本号与元数据统一（`1.3.0`）。** `wpfonts.php` 保持 `Plugin Name: 文派字库`、`Requires at least: 6.5`、`Requires PHP: 7.4`、`Text Domain: wpfonts`、`Domain Path: /languages`、`Update URI: https://updates.wenpai.net`，并与 `WPFONTS_VERSION`、`readme.txt` `Stable tag` 对齐。
- [x] **多语言模板刷新。** `languages/wpfonts.pot` 通过 `wp i18n make-pot` 全量刷新，覆盖业务代码全部 gettext 字符串。
- [x] **字体包 normalize。** 安装时把 `WF-*`、`windfonts-*` 统一为 `wenfeng-*`，并写入 `local.css` 的 `font-family`。已经是 `wenfeng-*` 的只做小写。认不出目录名时仍用 zip 文件名，字体库 slug 继续用 `wpfonts-pkg-` 前缀。已经装好的旧包不改目录，woff2 文件名不动。
- [x] **字体包钩子和命令行。** 安装或替换成功后发出 `wpfonts_package_installed`；删除目录之前发出 `wpfonts_package_deleted`。提供 `wp fonts package install`、`wp fonts package delete`、`wp fonts package list`。
- [x] **中文回退。** 设置页支持指定正文、标题和中文回退（`cjk_body`、`cjk_heading`、`cjk_fallback`），通过 `wpfonts-cjk` 与 `wp_get_global_stylesheet` 过滤器输出，不修改主题 `theme.json`。
- [x] **字体包显示名与 CDN 样张。** 字体库、字体包列表和块侧栏显示「文风·」加字体原名，包 id 与 CSS `font-family` 保持 `wenfeng-*`；目录勾选与装包详情使用 `card.webp`（1200×280），字体库使用 `preview.webp`，支持 `xxzt` 至 `xzt`、`syhtcjk` 至 `syhtsc` 别名。
- [x] **目录快照与店面白名单。** 优先拉取单文件 slim 目录并支持 gzip 与 ETag 304，套用 `data/catalog-allowlist.json` 店面别名与 `status=published` 过滤，30 秒超时与指数退避防惊群。
- [x] **后台壳与诊断集成。** 采用 `wenpai-admin-ui` `0.16.1`，设置子菜单为「字库」，页顶品牌为「文派字库」，页脚为 `WPFonts 1.3.0` 与文档链接（`https://wpcy.com/fonts`），反馈为 `https://wpcy.com/support`，并对接 `WenPai\PluginCore` 更新与能力总线。

## 发版前复核

- [ ] 合并主干后使用 `updates.wenpai.net` 线上 `1.1.0` ZIP 至 `1.3.0` 候选包执行沙箱原地覆盖升级验收，并在中文后台与块编辑器完成真浏览器目检。
