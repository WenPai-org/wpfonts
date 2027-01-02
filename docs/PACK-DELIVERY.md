# 文风即用字库发盘（对照 · `wfpack/v1.2`）

真源：`wenfeng-org/docs/PACK-DELIVERY-LOCK.md` 与 `linuxjoy/docs/architecture/windfonts-wfpack-v1-spec.md`。

## 1. 新版 `.wfpack`（`wfpack/v1.2`）

- 底层为标准 PKZIP（MIME `application/vnd.windfonts.pack+zip`），`.woff2` 采用 `ZIP_STORED` 与 8 位内容短哈希文件名。
- 必填成员：`windfonts.manifest.json`（含 `format: "wfpack/v1"`、`family.brand_line` 区分「文风原创」/「文风云系列」+ `upstream_lineage`、`typography.axes`/`pinned_axes`/`windtype_ready`、`integrity`）、`windfonts.sig`（`b"wfpack/v1\n"` 域分离 Ed25519 签名）、`result.css`、`fonts.css`（与 `result.css` 一致）、`LICENSE.txt`、`ATTRIBUTION.txt`、`slices/*.woff2`。
- 显示命名规则：自家品牌字库（`windfonts_original`、`wenfengyun_series` 或名称已含「文风 / Wenfeng」）在后台与字体库直接显示原名（如 `文风聚珍`、`文风云黑`），不加 `文风·` 前缀；第三方收录开源字体保留 `文风·{原名}` 收录前缀。
- 插件内置只读生产公钥环 `data/wfpack-keys.json`（与 `https://wenfeng.org/.well-known/wfpack-keys.json` 对齐），PHP 原生 `libsodium` 离线验签（无 `ext-sodium` 时强制跑完 SHA-256 与 10 项安全校验并友好提示），绝不放开全局 `upload_mimes`。
- `wpfonts_package_installed` 钩子显式分离 `public_files`（仅 `.css`/`.woff2`，供 `WPSSS` 同步至对象存储）与 `attestation_files`（`windfonts.manifest.json`、`windfonts.sig`、`LICENSE.txt`、`ATTRIBUTION.txt`，仅留本地磁盘核验）。

## 2. 旧版 `.zip` 兼容

WPFonts 永久向下兼容旧版无签名 `.zip`：识别 `result.css`（优先）或浅层 `*.css`、至少 1 个 `.woff2`、`meta.json` 的 `fontFamily`=`wenfeng-{norm}` 与 `name`（无「文风·」前缀），发盘 zip 同步保留 `fonts.css`（=`result.css`）。
