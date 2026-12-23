#!/usr/bin/env python3
"""Sync WPFonts storefront catalog allowlist from Windfonts catalog export API.

Writes byte-identical JSON to:
  - data/catalog-allowlist.json
  - .foundry-catalog-allowlist.json

Supports --check drift verification and --source-file offline input.
"""
from __future__ import annotations

import argparse
import json
import os
import re
import sys
import urllib.request
from datetime import datetime, timezone
from pathlib import Path
from typing import Any

DEFAULT_API_URL = "https://api.windfonts.com/v1/catalog/export?view=fonts"
DEFAULT_SOURCE_LABEL = "api.windfonts.com/v1/catalog/export?view=fonts + family-aliases.json"
DEFAULT_ALIAS_CANDIDATES = (
    Path.home() / "Projects" / "fonts-vault" / "data" / "family-aliases.json",
    Path.home() / "Projects" / "fonts-front" / "data" / "family-aliases.json",
)
ASCII_ALIAS_RE = re.compile(r"^[A-Za-z0-9 _-]+$")
DATE_RE = re.compile(r"^\d{4}-\d{2}-\d{2}$")


def normalize_token(value: Any, max_len: int = 80) -> str:
    """Match WPFonts_Link::token() normalization rules."""
    cleaned = re.sub(r"[^a-z0-9-]", "", str(value or "").lower()).strip("-")
    if max_len > 0 and len(cleaned) > max_len:
        cleaned = cleaned[:max_len].rstrip("-")
    return cleaned


def fetch_source_json(source_url: str, source_file: Path | None, timeout: float = 30.0) -> Any:
    """Load catalog JSON from local file or direct HTTPS without proxy interference."""
    if source_file is not None:
        return json.loads(source_file.read_text(encoding="utf-8"))
    opener = urllib.request.build_opener(urllib.request.ProxyHandler({}))
    req = urllib.request.Request(source_url, headers={"User-Agent": "wpfonts-allowlist-sync/1.0"})
    with opener.open(req, timeout=timeout) as resp:
        return json.loads(resp.read().decode("utf-8"))


def load_family_aliases(aliases_file: Path | None) -> dict[str, str]:
    """Load alias mapping from explicit or auto-discovered family-aliases.json."""
    candidates: list[Path] = []
    if aliases_file is not None:
        candidates.append(aliases_file)
    else:
        candidates.extend(DEFAULT_ALIAS_CANDIDATES)
    for path in candidates:
        if path.is_file():
            raw = json.loads(path.read_text(encoding="utf-8"))
            if isinstance(raw, dict) and isinstance(raw.get("aliases"), dict):
                return {str(k): str(v) for k, v in raw["aliases"].items()}
            if isinstance(raw, dict):
                return {str(k): str(v) for k, v in raw.items() if isinstance(v, str)}
    return {}


def _extract_rows(payload: Any) -> tuple[list[dict[str, Any]], str]:
    if isinstance(payload, list):
        return [r for r in payload if isinstance(r, dict)], ""
    if isinstance(payload, dict):
        rows = payload.get("data")
        if not isinstance(rows, list):
            rows = payload.get("fonts")
        if not isinstance(rows, list):
            raise ValueError("Catalog payload missing 'data' or 'fonts' list")
        gen_raw = str(payload.get("generatedAt") or payload.get("generated") or "")[:10]
        gen_date = gen_raw if DATE_RE.match(gen_raw) else ""
        return [r for r in rows if isinstance(r, dict)], gen_date
    raise ValueError("Catalog payload must be a JSON object or list")


def _add_alias(aliases: dict[str, str], families: set[str], raw_key: str, target: str) -> None:
    key = normalize_token(raw_key, 80)
    if not key or key == target or key in families or target not in families:
        return
    aliases[key] = target


def build_allowlist(
    payload: Any,
    extra_aliases: dict[str, str],
    fallback_aliases: dict[str, str] | None = None,
) -> dict[str, Any]:
    """Build schema-compatible catalog-allowlist document from API export and aliases."""
    rows, gen_date = _extract_rows(payload)
    if not gen_date:
        gen_date = datetime.now(timezone.utc).strftime("%Y-%m-%d")

    fonts_by_family: dict[str, dict[str, str]] = {}
    api_row_aliases: list[tuple[str, str]] = []

    for row in rows:
        status = row.get("status")
        if status is not None and str(status).strip().lower() != "published":
            continue
        raw_family = row.get("family") or row.get("fontFamily") or ""
        family = normalize_token(raw_family, 80)
        if not family.startswith("wenfeng-") or len(family) <= len("wenfeng-"):
            continue
        name = re.sub(r"\s+", " ", str(row.get("name") or "")).strip()[:80] or family
        raw_norm = row.get("normalized") or row.get("normalizedName") or family[8:]
        normalized = normalize_token(raw_norm, 64) or family[8:]

        if family not in fonts_by_family:
            fonts_by_family[family] = {
                "name": name,
                "fontFamily": family,
                "normalized": normalized,
            }
        raw_aliases = row.get("aliases")
        if isinstance(raw_aliases, list):
            for item in raw_aliases:
                raw_text = str(item or "").strip()
                if raw_text and ASCII_ALIAS_RE.match(raw_text):
                    api_row_aliases.append((raw_text, family))

    fonts = sorted(fonts_by_family.values(), key=lambda item: (item["name"], item["fontFamily"]))
    families = set(fonts_by_family.keys())
    aliases: dict[str, str] = {}

    # 1. External family-aliases.json (or existing allowlist aliases when offline without vault)
    is_compiled_allowlist = isinstance(payload, dict) and isinstance(payload.get("aliases"), dict)
    source_alias_map = (
        {str(k): str(v) for k, v in payload["aliases"].items()}
        if is_compiled_allowlist
        else (extra_aliases if extra_aliases else (fallback_aliases or {}))
    )
    for raw_from, raw_to in source_alias_map.items():
        target = normalize_token(raw_to, 80)
        if target not in families:
            continue
        src = normalize_token(raw_from, 80)
        _add_alias(aliases, families, src, target)
        if not is_compiled_allowlist and src.startswith("wenfeng-") and "-" in src[8:]:
            _add_alias(aliases, families, "wenfeng-" + src[8:].replace("-", ""), target)

    # 2. Per-font ASCII aliases from API export
    for raw_alias, target in api_row_aliases:
        tok = normalize_token(raw_alias, 80)
        if not tok:
            continue
        _add_alias(aliases, families, tok, target)
        if not tok.startswith("wenfeng-"):
            _add_alias(aliases, families, f"wenfeng-{tok}", target)

    # 3. Bare short codes and normalized folder names
    for item in fonts:
        family = item["fontFamily"]
        _add_alias(aliases, families, family[8:], family)
        _add_alias(aliases, families, item["normalized"], family)

    return {
        "source": DEFAULT_SOURCE_LABEL,
        "generated": gen_date,
        "count": len(fonts),
        "fonts": fonts,
        "aliases": dict(sorted(aliases.items())),
    }


def serialize_allowlist(doc: dict[str, Any]) -> bytes:
    """Serialize compact UTF-8 JSON with trailing newline."""
    return (json.dumps(doc, ensure_ascii=False, separators=(",", ":")) + "\n").encode("utf-8")


def atomic_write(path: Path, data: bytes) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    tmp = path.with_suffix(path.suffix + ".tmp")
    tmp.write_bytes(data)
    os.replace(tmp, path)


def check_drift(target_a: Path, target_b: Path, expected: dict[str, Any]) -> list[str]:
    errors: list[str] = []
    if not target_a.is_file() or not target_b.is_file():
        errors.append(f"Missing allowlist file(s): {target_a.is_file()=} {target_b.is_file()=}")
        return errors
    bytes_a = target_a.read_bytes()
    bytes_b = target_b.read_bytes()
    if bytes_a != bytes_b:
        errors.append("data/catalog-allowlist.json and .foundry-catalog-allowlist.json differ byte-for-byte")
    current = json.loads(bytes_a.decode("utf-8"))
    for field in ("count", "fonts", "aliases"):
        if current.get(field) != expected.get(field):
            errors.append(f"Allowlist drift in '{field}'")
    if current.get("count") != len(current.get("fonts", [])):
        errors.append("Allowlist 'count' does not match len(fonts)")
    return errors


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description="Sync WPFonts catalog allowlist JSON files.")
    parser.add_argument("--source-url", default=DEFAULT_API_URL, help="Catalog export API URL")
    parser.add_argument("--source-file", type=Path, default=None, help="Offline catalog JSON file")
    parser.add_argument("--aliases-file", type=Path, default=None, help="Optional family-aliases.json path")
    parser.add_argument("--repo-root", type=Path, default=Path(__file__).resolve().parent.parent)
    parser.add_argument("--check", action="store_true", help="Verify allowlist files match source without writing")
    args = parser.parse_args(argv)

    target_a = args.repo_root / "data" / "catalog-allowlist.json"
    target_b = args.repo_root / ".foundry-catalog-allowlist.json"

    fallback_aliases: dict[str, str] = {}
    if target_a.is_file():
        existing = json.loads(target_a.read_text(encoding="utf-8"))
        if isinstance(existing, dict) and isinstance(existing.get("aliases"), dict):
            fallback_aliases = {str(k): str(v) for k, v in existing["aliases"].items()}

    payload = fetch_source_json(args.source_url, args.source_file)
    extra_aliases = load_family_aliases(args.aliases_file)
    doc = build_allowlist(payload, extra_aliases, fallback_aliases=fallback_aliases)

    if args.check:
        errors = check_drift(target_a, target_b, doc)
        if errors:
            print("FAIL: catalog allowlist drift detected:")
            for err in errors:
                print(f"  - {err}")
            return 1
        print(f"PASS: catalog allowlist clean ({doc['count']} fonts, {len(doc['aliases'])} aliases, dual-copy identical)")
        return 0

    encoded = serialize_allowlist(doc)
    atomic_write(target_a, encoded)
    atomic_write(target_b, encoded)
    print(f"SYNCED: {doc['count']} fonts, {len(doc['aliases'])} aliases -> {target_a.name} & {target_b.name}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
