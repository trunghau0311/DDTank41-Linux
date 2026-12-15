#!/usr/bin/env bash
# Pack the game art cache into small parts that can be committed to GitHub.
# GitHub refuses single files over 100 MB, so the tar.gz is split into 90 MB pieces.
# Run on the Windows code machine after fetching the art:
#   bash deploy/pack-resource-cache.sh
# Then run dong_bo_github.cmd to push the parts. A fresh clone restores them with
# deploy/unpack-resource-cache.sh (called automatically by quan_ly_server.cmd setup).
set -euo pipefail
cd "$(dirname "$0")/.."

SRC="deploy/docker/data/resource-cache"
OUT="deploy/resource-cache-pack"
[ -d "$SRC" ] || { echo "Khong thay $SRC - chay tai-tai-nguyen.cmd truoc."; exit 1; }

mkdir -p "$OUT"
rm -f "$OUT"/resource-cache.tar.gz.part* "$OUT"/SHA256SUMS
count="$(find "$SRC" -type f | wc -l)"
echo "=== Nen $count file tu $SRC thanh cac phan 90 MB ... ==="
tar -czf - -C "$SRC" . | split -b 90m -d -a 3 - "$OUT/resource-cache.tar.gz.part"
(cd "$OUT" && sha256sum resource-cache.tar.gz.part* > SHA256SUMS)
echo "=== Xong: $(du -sh "$OUT" | cut -f1) tai $OUT ==="
ls -lh "$OUT"
