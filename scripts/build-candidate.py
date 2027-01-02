#!/usr/bin/env python3
"""Build a deterministic WPFonts plugin ZIP from the committed Git tree."""

from __future__ import annotations

import argparse
import hashlib
import os
import re
import subprocess
import time
import zipfile
from pathlib import Path

PLUGIN_SLUG = "wpfonts"
MAIN_FILE = "wpfonts.php"
EXPECTED_UPDATE_URI = "https://updates.wenpai.net"
RUNTIME_ROOTS = ('languages/', 'collection/', 'data/', 'includes/', 'assets/', 'lib/wenpai-admin-ui/')
RUNTIME_FILES = {'wpfonts.php', 'index.php', 'license.txt', 'readme.txt', 'uninstall.php'}
REQUIRED_RUNTIME_PATHS = (
    MAIN_FILE,
    'lib/wenpai-admin-ui/php/load.php',
    'data/catalog-allowlist.json',
    'data/wfpack-keys.json',
    'includes/link/trait-wpfonts-link-hosts.php',
    'includes/subset/class-wpfonts-precision-subset.php',
    'includes/packages/class-wpfonts-wfpack-tail.php',
    'includes/packages/class-wpfonts-wfpack-verifier.php',
    'includes/class-wpfonts-windtype-bridge.php',
    'includes/admin/trait-wpfonts-admin-v2-fields.php',
    'assets/js/wpfonts-admin-parts/03-line-probe.js',
    'assets/js/wpfonts-async-css.js',
)
FORBIDDEN_PREFIXES = (
    "lib/plugin-update-checker/",
    "lib/updatepulse-updater/",
    "lib/wenpai-admin-ui/scripts/",
    "lib/wenpai-admin-ui/prototypes/",
    "lib/wenpai-admin-ui/docs/",
    "lib/wenpai-admin-ui/tokens/",
    "lib/wenpai-admin-ui/tools/",
    "tests/",
    "docs/",
    "scripts/",
    "fixtures/",
    "prototypes/",
    ".forgejo/",
    ".github/",
    ".tushuo/",
    "node_modules/",
    "vendor/",
    "dist/",
)
FORBIDDEN_EXACT = {
    "lib/wenpai-admin-ui/phpcs.xml.dist",
    "lib/wenpai-admin-ui/VENDOR_MANIFEST.sha256",
}


def git(repo: Path, *args: str) -> bytes:
    return subprocess.check_output(("git", "-C", str(repo), *args))


def read_head_text(repo: Path, rel: str) -> str:
    return git(repo, "show", f"HEAD:{rel}").decode("utf-8")


def validate_metadata(repo: Path) -> str:
    plugin = read_head_text(repo, MAIN_FILE)
    readme = read_head_text(repo, "readme.txt")

    header_m = re.search(r"^\s*\*\s*Version:\s*(\S+)\s*$", plugin, re.M)
    if not header_m:
        raise SystemExit(f"no Version header in {MAIN_FILE}")
    version = header_m.group(1).strip()

    const_m = re.search(r"define\(\s*'WPFONTS_VERSION'\s*,\s*'([^']+)'\s*\)", plugin)
    stable_m = re.search(r"^Stable tag:\s*(\S+)\s*$", readme, re.M)
    for label, match in (
        ("plugin header Version", header_m),
        ("WPFONTS_VERSION constant", const_m),
        ("readme.txt Stable tag", stable_m),
    ):
        actual = match.group(1).strip() if match else "<missing>"
        if actual != version:
            raise SystemExit(f"{label} mismatch: expected {version}, got {actual}")

    uri_m = re.search(r"^\s*\*\s*Update URI:\s*(\S+)\s*$", plugin, re.M)
    actual_uri = uri_m.group(1).strip() if uri_m else "<missing>"
    if actual_uri != EXPECTED_UPDATE_URI:
        raise SystemExit(f"Update URI must remain {EXPECTED_UPDATE_URI} (got {actual_uri})")

    for field in ("Requires at least", "Requires PHP"):
        pm = re.search(rf"^\s*\*\s*{re.escape(field)}:\s*(\S+)\s*$", plugin, re.M)
        rm = re.search(rf"^{re.escape(field)}:\s*(\S+)\s*$", readme, re.M)
        pv = pm.group(1).strip() if pm else "<missing>"
        rv = rm.group(1).strip() if rm else "<missing>"
        if pv != rv:
            raise SystemExit(f"{field} mismatch between {MAIN_FILE} ({pv}) and readme.txt ({rv})")

    if not re.search(r"^Tested up to:\s*(\S+)\s*$", readme, re.M):
        raise SystemExit("readme.txt missing Tested up to header")

    return version


def is_runtime_path(name: str) -> bool:
    if name.startswith(FORBIDDEN_PREFIXES) or name in FORBIDDEN_EXACT:
        return False
    parts = name.split("/")
    if any(part.startswith(".") for part in parts):
        return False
    base = parts[-1]
    if base.endswith((".map", ".pyc", ".bak")) or "__pycache__" in parts or base.startswith("phpcs.xml"):
        return False
    if name in RUNTIME_FILES:
        return True
    return any(name.startswith(p) for p in RUNTIME_ROOTS)


def tracked_runtime_files(repo: Path) -> list[tuple[str, str]]:
    entries: list[tuple[str, str]] = []
    for raw in git(repo, "ls-tree", "-rz", "--full-tree", "HEAD").split(b"\0"):
        if not raw:
            continue
        metadata, raw_name = raw.split(b"\t", 1)
        mode, object_type, _oid = metadata.decode("ascii").split()
        name = raw_name.decode("utf-8")
        if object_type != "blob":
            continue
        if is_runtime_path(name):
            entries.append((mode, name))
    entries.sort(key=lambda pair: pair[1].encode("utf-8"))
    names = [name for _mode, name in entries]
    for req in REQUIRED_RUNTIME_PATHS:
        if req not in names:
            raise SystemExit(f"candidate zip missing required file {req}")
    for req_file in sorted(RUNTIME_FILES):
        if req_file not in names:
            raise SystemExit(f"candidate zip missing required file {req_file}")
    for name in names:
        if name.startswith(FORBIDDEN_PREFIXES) or name in FORBIDDEN_EXACT:
            raise SystemExit(f"refusing path in zip: {name}")
    return entries


def zip_datetime(epoch: int) -> tuple[int, int, int, int, int, int]:
    epoch = max(epoch, 315532800)
    utc = time.gmtime(epoch)
    return (utc.tm_year, utc.tm_mon, utc.tm_mday, utc.tm_hour, utc.tm_min, utc.tm_sec - utc.tm_sec % 2)


def build(out: Path, check_only: bool = False) -> str:
    repo = Path(__file__).resolve().parents[1]
    version = validate_metadata(repo)
    entries = tracked_runtime_files(repo)
    if check_only:
        print(f"check=OK version={version} files={len(entries)}")
        return ""

    source_date_epoch = int(
        os.environ.get("SOURCE_DATE_EPOCH", git(repo, "show", "-s", "--format=%ct", "HEAD").strip())
    )
    timestamp = zip_datetime(source_date_epoch)

    out.parent.mkdir(parents=True, exist_ok=True)
    if out.exists():
        out.unlink()
    with zipfile.ZipFile(out, "w", compression=zipfile.ZIP_DEFLATED, compresslevel=9) as zf:
        for mode, name in entries:
            data = git(repo, "show", f"HEAD:{name}")
            arc = f"{PLUGIN_SLUG}/{name}"
            info = zipfile.ZipInfo(arc, timestamp)
            info.create_system = 3
            info.external_attr = ((0o755 if mode == "100755" else 0o644) & 0xFFFF) << 16
            info.compress_type = zipfile.ZIP_DEFLATED
            zf.writestr(info, data, compress_type=zipfile.ZIP_DEFLATED, compresslevel=9)

    digest = hashlib.sha256(out.read_bytes()).hexdigest()
    sha_path = out.with_suffix(out.suffix + ".sha256")
    sha_path.write_text(f"{digest}  {out.name}\n", encoding="utf-8")
    print(out)
    print(sha_path)
    print(f"version={version} files={len(entries)} sha256={digest}")
    return digest


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__)
    ap.add_argument(
        "-o",
        "--output",
        type=Path,
        default=Path("dist") / f"{PLUGIN_SLUG}-candidate.zip",
    )
    ap.add_argument(
        "--check",
        action="store_true",
        help="Validate metadata parity and runtime allowlist without writing a ZIP.",
    )
    args = ap.parse_args()
    build(args.output, check_only=args.check)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
