#!/usr/bin/env bash
# Restore deploy/docker/data/resource-cache from the parts committed in GitHub
# (deploy/resource-cache-pack/). Called on first setup and before each upload build;
# can also be run by hand: bash deploy/unpack-resource-cache.sh
# Cache files already on the machine are never overwritten: a non-empty image/ folder
# means the art is already there (downloaded earlier or restored before).
set -euo pipefail
cd "$(dirname "$0")/.."

PACK="deploy/resource-cache-pack"
DEST="deploy/docker/data/resource-cache"

if [ -d "$DEST/image" ] && [ "$(find "$DEST/image" -type f 2>/dev/null | wc -l)" -gt 100 ]; then
  echo "resource-cache da co san, khong can giai nen lai."
  exit 0
fi

parts=("$PACK"/resource-cache.tar.gz.part*)
if [ ! -e "${parts[0]}" ]; then
  echo "!!! Khong thay cac phan nen trong $PACK."
  echo "    Can clone/ban giao moi nhat tu GitHub (co kem resource-cache-pack/)."
  exit 0   # khong chan upload: server van co the tu tai tu CDN neu co upsteam
fi

if [ -f "$PACK/SHA256SUMS" ]; then
  (cd "$PACK" && sha256sum -c SHA256SUMS >/dev/null) || {
    echo "!!! Cac phan nen bi loi (SHA256 khong khop). Tai lai tu GitHub."; exit 1;
  }
fi

tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
cat "${parts[@]}" > "$tmp/resource-cache.tar.gz"
mkdir -p "$DEST"
echo "=== Dang giai nen resource-cache (co the mat vai phut) ... ==="
tar -xzf "$tmp/resource-cache.tar.gz" -C "$DEST"
echo "=== Xong: $(find "$DEST" -type f | wc -l) file trong $DEST ==="
