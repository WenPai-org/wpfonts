# 文派字库（WPFonts）代理执行契约

- 仓元唯一真源：`wenpai-plugin.json`（`slug=wpfonts` / `channel=wenpai` / `multisite_profile=M2`）。
- 正式品牌口径：对外中文品牌统一为 **`文派字库`**，英文为 **`WPFonts`**（严禁写作「文派字体」）；字体双品牌谱系对外统一为 **`文风原创`**（`windfonts_original`）与 **`文风云系列`**（`wenfengyun_series`，必带 `upstream_lineage` 公开上游来源，严禁使用内部工程标签）。
- 字体显示命名红线：自家字库（`windfonts_original` / `wenfengyun_series` 以及名称已带「文风 / Wenfeng」的字族）直接显示原名（如 `文风聚珍`、`文风云黑`），**严禁叠加 `文风·` 前缀**（并对已存旧记录自动剥离冗余 `文风·`）；仅第三方收录开源字体（如 `霞鹜文楷` → `文风·霞鹜文楷`）使用 `文风·` 收录前缀。
- 文档链接规则：插件内所有面向用户的文档与帮助链接统一指向 `https://wpcy.com/document`（写作源在 `docs.cocobook.com`，经 `wpdocs` 渲染至 `wpcy.com`）；公开仓 `docs/` 目录仅按 `public-docs-gate.py` 规则维护。
- 统一验证入口：
  - `bash scripts/gate.sh lint`
  - `bash scripts/gate.sh test`
  - `bash scripts/gate.sh package`
  - `bash scripts/gate.sh verify-all`
- 模块化与目录红线：
  - 单个非第三方业务代码文件严格控制在 `<=500L`（新增文件建议 `<=400L`）。
  - 严禁手工修改 `lib/wenpai-admin-ui/`，保持 `VENDOR_MANIFEST.sha256` 完整一致。
  - 严禁暂存或打包 `vendor/`、`node_modules/`、`.codegraph/`、`__pycache__/`。
  - 严禁在后台或前台渲染钩子中发起同步外部 HTTP 请求；多站点配置读写遵循 `MultisiteOptionStore` 规范。
- 本仓专项红线：
  - 仅放行已上线四条加速线路（`cn/hk/en/jp.windfonts.com`），严禁写入尚未上线的 `cdn.windfonts.com` 或 `pro.windfonts.com`。
  - `.wfpack` 导入仅限管理员后台与 WP-CLI 端点，严禁放开全局 `upload_mimes`；远端拉取必须强制 HTTPS + 官方域名白名单 + 防 SSRF；公网渲染资产（`public_files`：`.css`/`.woff2`）与本地存证（`attestation_files`：`.json`/`.sig`/`.txt`）在 `wpfonts_package_installed` 钩子中显式分离。
  - 测试占位符须保持低熵值以通过 `gitleaks` 扫描；卸载脚本不得修改或删除 `wp_global_styles` 全局样式与用户已上传字体。

## UI & Copy Contract

- 后台严格基于 `wenpai-admin-ui` 4.0 PHP Helper（`.wenpai-app`、400 字重、语义令牌、零硬编码色值/字号），交付前必过 `wenpai-admin-lint.py --plugin-root . --strict-typography --strict-colors --strict-spacing`。
- `工具 → 字体包` 卡片操作栏（`.wpfonts-pkg-controls`）将「核验完整性」与「停用/启用」并排放在卡片右上方操作组内，品牌谱系与签名状态收束于卡片顶部单行 `.meta`（文风云系列附一行上游来源），避免额外纵向散落按钮。
- 全部新增可见文案须以中文源文案包裹 `wpfonts` 文本域 `__()`，并同步更新 `languages/wpfonts.pot`、`languages/wpfonts-en_US.po` 与 `languages/wpfonts-en_US.mo`，确保中英文后台零混排。
