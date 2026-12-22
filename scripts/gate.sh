#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

cmd="${1:-verify-all}"

run_lint() {
  python3 scripts/public-docs-gate.py --cwd . >/dev/null
  find . \( -path ./vendor -o -path ./node_modules -o -path ./.git \) -prune -o -name '*.php' -print0 \
    | xargs -0 -n1 -P 8 php -l >/dev/null
  python3 - <<'PY'
import hashlib, sys
from pathlib import Path

kit = Path("lib/wenpai-admin-ui")
manifest = kit / "VENDOR_MANIFEST.sha256"
if manifest.is_file():
    for raw in manifest.read_text(encoding="utf-8").splitlines():
        line = raw.strip()
        if not line or line.startswith("#"):
            continue
        exp_sha, rel = line.split(None, 1)
        target = kit / rel.lstrip("*")
        if not target.is_file() or hashlib.sha256(target.read_bytes()).hexdigest() != exp_sha:
            sys.exit(f"VENDOR_MANIFEST mismatch: {rel}")
PY
  if [ -f lib/wenpai-admin-ui/scripts/wenpai-admin-lint.py ]; then
    local lint_out
    lint_out="$(python3 lib/wenpai-admin-ui/scripts/wenpai-admin-lint.py --plugin-root .)"
    printf '%s\n' "$lint_out"
    if printf '%s\n' "$lint_out" | grep -q 'plugin_pages=SKIP'; then
      echo "ERROR: wenpai-admin-lint skipped plugin pages" >&2
      exit 1
    fi
  fi
  echo "LINT PASS (wpfonts)"
}

run_test() {
  php tests/run.php
  echo "TEST PASS (wpfonts)"
}

run_package() {
  bash -n scripts/plugin-check.sh
  python3 scripts/build-candidate.py --check
  local out="${GATE_PACKAGE_OUT:-/tmp/wpfonts-gate-candidate.$$.zip}"
  python3 scripts/build-candidate.py --output "$out"
  test -f "$out" && test -f "$out.sha256"
  if [ -z "${GATE_PACKAGE_OUT:-}" ]; then
    rm -f "$out" "$out.sha256"
  fi
  echo "PACKAGE PASS (wpfonts)"
}

case "$cmd" in
  lint) run_lint ;;
  test) run_test ;;
  package) run_package ;;
  verify-all) run_lint && run_test && run_package ;;
  *)
    echo "Usage: $0 {lint|test|package|verify-all}" >&2
    exit 2
    ;;
esac
