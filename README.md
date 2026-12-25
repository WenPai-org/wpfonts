<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".wordpress-org/og-1200x630-dark.png">
    <source media="(prefers-color-scheme: light)" srcset=".wordpress-org/og-1200x630.png">
    <img alt="文派字库（WPFonts）" src=".wordpress-org/og-1200x630.png" width="100%">
  </picture>
</p>

# WPFonts

文派字库给 WordPress 字体库加上系统字体，分成「系统 · 中文」「系统 · 英文」「系统 · 日文」「系统 · 韩文」。文风云默认关闭。开启之后，每条已确认的文风云字体各加一条文风服务器上的样式链接，网页里不会出现 API Key。

这一版是 `1.3.0`（承接历史标签 `v1.2.0` 与线上 `1.1.0` 单调递增定版）。系统字体支持四种语言并可在设置里单独开关，同时可在设置里指定正文、标题和中文回退字体。

WPFonts 1.3.0 provides Chinese, English, Japanese, and Korean system font stacks and adds an opt-in Windfonts client. The front prints one allowlisted `<link>` for each confirmed cloud face. It does not upload fonts, slice them, or fetch CSS into PHP. A Chinese fallback is appended to Latin stacks by plugin CSS and the global stylesheet filter. That path does not edit theme.json or the user Global Styles post.

Settings → 字库 has four screens: Overview, Settings, Font packages, and Tools. The shell brand stays 文派字库. Help stays in the header. Enabled packages register in the Font Library as 文风字体 (Windfonts in English), using the woff2 files stored at install. That tab, and 文风云, are registered before the system collections. 文风云 is registered only after the saved stylesheet URL has opened; the Font Library name is the face declared in that CSS, not the catalog token. Those same families are copied into the user Global Styles post, so Appearance → Styles lists them under typography. Disabling a package, deleting it, or losing the confirmed stylesheet removes only the entries this plugin wrote. A saved URL that returns 404 is not embedded and is not described as loading. The plugin does not edit theme files, and uninstall does not delete Global Styles. The block inspector has a 文派字库 panel for the current block. It does not add an admin-bar item. A new install with no catalog snapshot queues one immediate refresh; activation itself does not call the directory.

## 后台

设置 → 字库。页顶品牌是文派字库。四页：概览、设置（简单 / 高级）、字体包、工具。帮助在页头，不是第五个页签。反馈打开 https://wpcy.com/support。页脚是「文派字库（WPFonts） · {version}」，右侧只有一条文档链接（https://wpcy.com/fonts）。没有「服务」页签。

壳来自 `lib/wenpai-admin-ui/`，这一份是 **0.16.1**（精确 tag 导出）。加载时谁的版本新就用谁，样式句柄固定 `wenpai-admin-ui`。

## 文风字体包

把文风已切好的字体包装到本站，由本站托管。切分字体仍在文风完成，插件不切字。安装后的文件在 `wp-content/uploads/wpfonts/packages/`，和文风云开关互不影响。

安装时，包的短名尽量用目录里的 `wenfeng-*`。旧包里的 `WF-*`、`windfonts-*` 会换成这个短名，并写进 `local.css` 的 `font-family`。已经是 `wenfeng-*` 的只做小写。认不出目录名时，仍用 zip 文件名，字体库里继续用 `wpfonts-pkg-` 前缀。已经装好的包不改目录，也不重写 CSS。字体库、字体包列表和块侧栏显示「文风·」加字体原名，例如「文风·玄宗体」。认不出原名时才显示短名。woff2 文件名不动。

已启用的包会登记到字体库的「文风字体」，排在系统字体前面。英文界面写作 Windfonts。字体库里每个字重、每种字形只列一条，避免按字符切片的包出现几百条相同的 Normal。前台和字体包页仍加载完整的 `local.css`，字形以这份样式为准。列表上的预览图先用包内元数据的 `preview`（也认 `previewUrl`、`preview_url`，以及 `assets.previewUrl`，须是 https 图片，写在 `meta.json`、`metadata.json` 或 `font.json`）。没有这张图、而且短名是 `wenfeng-*` 时，用文风 CDN 上的样张：`https://{已有服务器}/fonts-packages/{短名}/preview/preview.webp`。短名是 `wenfeng-` 后面的小写，例如 `xzt`。已装包 `wenfeng-xxzt`、`wenfeng-syhtcjk` 的样张目录分别是 `xzt`、`syhtsc`。包 id 和 CSS 的 `font-family` 不变。服务器只用来源里已有的 `cn`、`hk`、`en`。目录勾选和装包详情都只用同目录的 `card.webp`（1200×280 长条，`cardPreviewUrl`）。字体库仍用 `preview.webp`（720×400，`previewUrl`）。装包详情不再叠 `fontpreview.webp`。字段 `fontPreviewUrl` 仍按同一套地址推导，页面不画它。优先 webp；card 打不开再试同名 png，再不行才用显示名生成的 SVG 或原来的字形预览。有 card 图时，不把实时字体样句叠在图上。不为此下载字体文件。停用或删除后，字体库里不再出现。启用后，字体名会写进全站样式，外观 → 样式里可以直接选用。停用或删除时，只去掉这项，其它全站样式不动。插件不改主题文件，卸载时也不删全站样式。设置页仍称这些包为文风字体包。

安装或替换成功后，WordPress 会发出 `wpfonts_package_installed`。删除时，`wpfonts_package_deleted` 在目录还在、列表里也还留着这个包的时候发出；钩子返回之后才删目录，并从这个列表里去掉。本地目录已经空了时，钩子仍带 `uploads_rel`，并仍请求文件系统删除这个前缀，对象存储可以按同一路径清掉文件。其它插件可以接着处理 `wp-content/uploads/wpfonts/` 里的文件。本插件不把这些文件上传到别处。

参数是一个数组：

| 键 | 含义 |
| --- | --- |
| `action` | `install`、`reinstall` 或 `delete` |
| `slug` | 包的短名，也是目录名 |
| `package_id` | 列表里的 id。这一版和 `slug` 相同 |
| `dir` | 包目录的绝对路径。删除钩子触发时，目录还在就可以读。目录本来就不在时为空 |
| `uploads_rel` | 相对上传目录的路径，例如 `wpfonts/packages/<id>` |
| `local_css` | `local.css` 的绝对路径。没有这份文件时为空 |
| `files` | 包内相对路径。能读到目录时会填上；读不到时是空数组。请直接扫描 `dir`，不要假定 `files` 一定有内容 |

再次安装同一个 id 会替换已有的那一份，并记为 `reinstall`。这个动作不会先发删除钩子。替换之后，`dir` 里是新文件。浏览器里上传仍然走原来的上传校验。

命令行不经过浏览器上传，和后台安装、删除走同一条路径：

```bash
wp fonts package install /path/to/package.zip
wp fonts package delete <slug-or-id>
wp fonts package list
```

`<slug-or-id>` 是包目录名。监听删除钩子时不要再次删除同一个包。

## 编辑器

块编辑器里选中区块后，侧栏有「文派字库」。分组名是「文风字体」和「文风云」。可以把已启用的包，或每一条已确认的文风云字体，用在当前区块。侧栏只改当前区块。打开侧栏不会搜索文风目录。不占顶栏。这些字体也会出现在全站样式里，再到外观 → 样式 → 排版里选用。英文界面里这一组写作 Windfonts。

## 1.3.0

`1.3.0` 正式版汇总了 `v1.2.0` 之后的全部能力与界面升级（插件头 `Version`、`WPFONTS_VERSION` 与 `readme.txt` `Stable tag` 统一为 `1.3.0`，并刷新完整 `languages/wpfonts.pot`）：

- 两条路并存。文风云给每条已确认的字体加一条文风服务器上的样式链接。文风字体包把站长已经下载好的包装到本站，由本站托管 woff2。两条路互不影响。插件不往文风控制台上传字体，也不切字。
- 字体目录写在 `wp-content/uploads/wpfonts/catalog.json`。打开设置不会请求文风。WP-Cron 大约每月更新一次。更新失败会留下上一份。新装站点还没有这份文件时，会排一次马上执行的任务去拉取。选中后写入 `fontFamily`（`wenfeng-*`）。写入和显示之前，先套用随插件附带的店面别名（`data/catalog-allowlist.json`），再丢掉不在这份名单里的家族。手填的 `wenfeng-*` 不受这份名单限制。名单这一版先随插件附带。
- 安装文风字体包时，包 id、字体库和全站样式的短名对齐目录里的 `wenfeng-*`。`WF-*`、`windfonts-*` 会换成同一个短名；已经是 `wenfeng-*` 的只做小写。这个短名会写进 `local.css` 的 `font-family`。woff2 文件名不动，也不重命名字体文件。包内元数据和样式都认不出目录名时，仍用 zip 文件名，字体库 slug 继续用 `wpfonts-pkg-` 前缀。页面上的名字是「文风·」加字体原名。先用包里的中文名，再用字体目录里对得上的名称，再用样式开头注释里横线前的标题。都没有时才显示短名。已经装好、名字仍是短名的，会按同样规则改显示名。不改 id，也不重写 CSS。
- 已启用的包登记为字体库里的「文风字体」，英文界面写作 Windfonts。已确认的云登记为「文风云」。这两项排在系统字体前面。设置里可以分别关掉「系统 · 中文」「系统 · 英文」「系统 · 日文」「系统 · 韩文」。关掉的那一组不会登记。设置页仍称这些包为文风字体包。
- 块侧栏有「文派字库」，只改当前区块。列出已启用的包，以及每一条已确认的文风云字体。不占顶栏。打开侧栏也不会搜索文风目录。
- 这些字体名写入用户的全站样式帖（`wp_global_styles`）。不改主题文件，也不写 `theme.json`。去掉一条云字体，或停用一个包，只拿掉这一项。卸载不删全站样式。
- 文风云可以保存多条已确认的 `wenfeng-*`。字体库和侧栏都会列出。历史版本只存了一条的站点，会继续用那一条。
- 字体包页面会写明原因：找不到 `local.css`、样式里没有可用的 woff2，或已经启用但不会加载。读不到上传目录时，不把正常的包说成坏了。
- 工具页可以导出、导入已启用的字体包记录和已确认的文风云。文件里没有 API Key。文件里如果还带着密钥，整份拒绝，不会写入。
- 前台打印已确认的样式链接时，同时打印文风授权说明（`CDN_LICENSE_NOTE`）。这句话不改写。API Key 不进入网页，也不进入导出文件。
- 字体包装上或替换之后发出 `wpfonts_package_installed`。删除目录之前发出 `wpfonts_package_deleted`，此时目录还在，列表里也还留着这个包。钩子返回后才删目录并去掉列表项。本地目录已经空了时，`dir` 为空，`uploads_rel` 仍在，并仍请求文件系统删除这个前缀。参数见上面的表。`files` 可以是空数组。再次安装同一个 id 会替换，不另存一份。
- 命令行：`wp fonts package install <zip>`、`wp fonts package delete <slug-or-id>`、`wp fonts package list`。浏览器上传不变。
- 设置里可以指定正文、标题和中文回退。键是 `wpfonts_settings` 里的 `cjk_body`、`cjk_heading`、`cjk_fallback`。正文或标题留空时，用中文回退。存的是 `pkg:{包 id}` 或 `cloud:{wenfeng-*}`。页面上的字体名仍是包里的 family，或已确认文风云的 `css_face`。中文回退会插进全站样式生成的西文栈，包括带 `!important` 的 `.has-*-font-family`，插在 `system-ui`、`sans-serif` 这类通用字体之前。插件自己的样式句柄是 `wpfonts-cjk`，前台和编辑器都会输出。这条路不改 `theme.json`，也不改用户的全站样式帖。已有的全站样式同步还在。
- 设置菜单功能名为「字库」，页顶品牌为「文派字库」，页脚为 `WPFonts 1.3.0` 与文档链接（`https://wpcy.com/fonts`），反馈链接为 `https://wpcy.com/support`。

## 选用字体

设置页只读本站这份目录：`wp-content/uploads/wpfonts/catalog.json`。打开设置不会请求文风。文件形如 `{ "updated_at": unix, "fonts": [ { "name", "fontFamily" } ] }`。WP-Cron 使用自定义 `monthly` 间隔（约 30 天）拉取 `https://api.windfonts.com/api/fonts` 的全部分页并写成这一份快照。新装站点如果还没有这份文件，会再排一次马上执行的任务去拉取；激活本身不发请求，失败也不会写一份空目录。站长也可以点「更新字体目录」立刻更新，两次之间至少隔 60 秒。选中后写入 `fontFamily`（`wenfeng-*`）。更新失败不会盖掉已有快照。没有快照时仍可手填字体名。页面上的说明是：目录保存在本站，大约每月自动更新一次；也可点按钮立刻更新。字符范围四档写在选项上。项目名收在「项目与白名单」里，域名白名单到文风控制台配置。旧的按页 transient 不再读取。

目录里的 `fontFamily` 是样式地址用的字体名，不一定等于 CSS 里的 `font-family`。保存或再检查时会看一眼这条地址。打不开就不会放到前台，也不会标成会加载。字体库里的「文风云」只登记已经确认能打开、并且读到了真实字体名的那一个。确认通过后，这个字体名会写进全站样式；不再确认时，只从全站样式里去掉它。

## 开启文风云之后

- 设置页提供 `cn.windfonts.com`、`hk.windfonts.com`、`en.windfonts.com` 三区域选项（底层白名单另兼容 `jp.windfonts.com`）。
- 填写了项目名，就用 `https://服务器/p/项目名/index.css`。
- 没有项目名时，使用 `https://服务器/api/css?family=字体名&subset=字符范围`。公开字体地址没有字体名时会返回 JSON 而不是 CSS，所以没填字体名、也没填项目名时，前台不加载这条链接。
- 文风 API Key 只在服务器上用于请求 `https://api.windfonts.com/api/key/status`。不进入网页，也不进入样式地址。
- 插件不切字。已切好的包在「字体包」页安装到本站。
- 已启用的文风字体包，以及确认能打开的文风云，会出现在全站样式里。插件不改主题文件，卸载时也不删除全站样式。

## 运行要求

- WordPress 6.5 或更新
- PHP 7.4 或更新
- 字体库那条路径需要块主题

## 字体栈前缀

| 文件 | 前缀 | 例子 |
| --- | --- | --- |
| `collection/chinese.json` | `cn-` | `cn-system-ui` |
| `collection/english.json` | `en-` | `en-humanist` |
| `collection/japanese.json` | `jp-` | `jp-system-ui` |
| `collection/korean.json` | `kr-` | `kr-system-ui` |

1.2 已经存进全局样式的旧 slug 不删、不改。

## 更新

插件头使用 `Update URI: https://updates.wenpai.net`，通过 WordPress 5.8+ 原生 `update_plugins_updates.wenpai.net` 与 `plugins_api` 钩子对接文派云桥（`https://updates.wenpai.net/api/v1`），且只在后台、定时任务或 WP-CLI 中加载。后台不解释更新来源。

## 检查

```bash
php tests/validate-collections.php
php tests/link-allowlist.php
php tests/health-status.php
php tests/catalog.php
php tests/font-library.php
php tests/global-styles.php
php tests/phase4.php
php tests/updater-gate.php
php tests/updater.php
php tests/package-hooks.php
php tests/packages-local.php
php tests/cjk-fallback.php
python3 lib/wenpai-admin-ui/scripts/wenpai-admin-lint.py --plugin-root .
```

卸载删除 `wpfonts_settings`、`wpfonts_api_key`、`wpfonts_packages`，以及 `uploads/wpfonts/catalog.json`。不删全局样式，也不删已安装的文风字体包。

CDN 关闭时，前台不为字体访问文风。开启之后，访客的浏览器会请求文风服务器上的样式。全站样式里另选的文风字体名，也会各加一条同样的链接。
