#!/usr/bin/env bash
# Upload the files changed in this folder (compared with the original GitHub code, origin/main) to the
# Raspberry Pi, then rebuild the server there and show the build progress.
# Run from Windows with upload_pi.cmd (needs Git for Windows and PuTTY: plink, pscp).
#
#   PI_HOST, PI_USER, PI_DIR can be set in the environment to override the defaults below.
set -euo pipefail

PI_HOST="${PI_HOST:-192.168.70.230}"
PI_USER="${PI_USER:-pi}"
PI_DIR="${PI_DIR:-DDTank41-Linux}"            # relative to the Pi user's home folder

cd "$(dirname "$0")/.."

PLINK="$(command -v plink || echo "/c/Program Files/PuTTY/plink.exe")"
PSCP="$(command -v pscp || echo "/c/Program Files/PuTTY/pscp.exe")"
[ -x "$PLINK" ] && [ -x "$PSCP" ] || { echo "Khong tim thay PuTTY (plink/pscp). Cai PuTTY: https://www.putty.org"; exit 1; }

BASE="$(git merge-base HEAD origin/main)"

# Paths that differ only by upper/lower case: Windows keeps one of them, so they always look changed. Skip them.
COLLIDE="$(git ls-files | tr '[:upper:]' '[:lower:]' | sort | uniq -d)"

mapfile -t FILES < <( { git diff --name-only --diff-filter=ACMR "$BASE"; git ls-files --others --exclude-standard; } \
  | sort -u | while IFS= read -r f; do
      [ -f "$f" ] || continue
      lower="$(printf '%s' "$f" | tr '[:upper:]' '[:lower:]')"
      if [ -n "$COLLIDE" ] && grep -qxF "$lower" <<<"$COLLIDE"; then continue; fi
      printf '%s\n' "$f"
    done )

if [ ${#FILES[@]} -eq 0 ]; then
  echo "Khong co file nao khac so voi code goc (origin/main). Khong can upload."
  exit 0
fi

echo "=== Cac file se upload len ${PI_USER}@${PI_HOST}:~/${PI_DIR} ==="
printf '  %s\n' "${FILES[@]}"
echo

STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/files"
for f in "${FILES[@]}"; do
  mkdir -p "$STAGE/files/$(dirname "$f")"
  # Let git normalise the file as it would on commit: CRLF -> LF (Linux line endings), but files marked -text
  # in .gitattributes (language.txt) stay byte for byte.
  blob="$(git -c core.safecrlf=false hash-object -w --path="$f" -- "$f")"
  git cat-file -p "$blob" > "$STAGE/files/$f"
done
tar -C "$STAGE/files" -cf "$STAGE/upload.tar" .

cat > "$STAGE/build-on-pi.sh" <<EOF
#!/usr/bin/env bash
set -u
cd ~/${PI_DIR} || { echo "Khong thay thu muc ~/${PI_DIR} tren Pi"; exit 1; }
tar -m -xf /tmp/ddtank-upload.tar && rm -f /tmp/ddtank-upload.tar
find . -path ./.git -prune -o -name '*.sh' -type f -exec chmod +x {} +
echo "=== Da giai nen ${#FILES[@]} file vao ~/${PI_DIR} ==="
cd deploy/docker
START="\$(date -u +%Y-%m-%dT%H:%M:%SZ)"
echo "=== Bat dau build ( \$(date '+%H:%M:%S') ) - log luu o ~/rebuild.log ==="
echo "    Dong cua so nay thi build VAN CHAY TIEP tren Pi. Xem lai: tail -f ~/rebuild.log"
# setsid + nohup: the build keeps going if this window is closed or Ctrl+C is pressed. "up -d" runs the server in
# the background, and docker restarts it after a reboot (restart: unless-stopped).
setsid nohup sh -c 'docker compose --progress plain up -d --build; echo "BUILD_EXIT=\$?"' > ~/rebuild.log 2>&1 < /dev/null &
tail -n +1 -f ~/rebuild.log | awk '{print; fflush()} /^BUILD_EXIT=/{exit}'
if ! grep -q '^BUILD_EXIT=0' ~/rebuild.log; then
  echo; echo "!!! BUILD LOI - xem cac dong tren hoac: tail -50 ~/rebuild.log"; exit 1
fi
echo; echo "=== Build xong ( \$(date '+%H:%M:%S') ). Dang khoi dong server... ==="
timeout 900 docker compose logs -f --no-log-prefix --since "\$START" game \
  | awk '{print; fflush()} /All services are running|FAILED|did not start/{exit}'
echo
docker compose ps --format '{{.Name}}  {{.Status}}  {{.Ports}}'
if docker compose logs --since "\$START" game 2>/dev/null | grep -q 'All services are running'; then
  echo; echo "=== XONG: server da chay ban moi ==="
else
  echo; echo "!!! Server chua bao 'All services are running' - xem: docker compose logs --tail 50 game"; exit 1
fi
EOF

if [ -n "${DRY_RUN:-}" ]; then
  echo "DRY_RUN: khong upload. Kiem tra CRLF trong file se gui:"
  grep -rlI $'\r' "$STAGE/files" || echo "  (khong file nao co CRLF)"
  bash -n "$STAGE/build-on-pi.sh" && echo "  script build tren Pi: cu phap OK"
  exit 0
fi

read -r -s -p "Mat khau SSH cua ${PI_USER}@${PI_HOST}: " PW; echo
echo "=== Dang upload... ==="
"$PSCP" -pw "$PW" -q "$STAGE/upload.tar" "${PI_USER}@${PI_HOST}:/tmp/ddtank-upload.tar"
"$PSCP" -pw "$PW" -q "$STAGE/build-on-pi.sh" "${PI_USER}@${PI_HOST}:/tmp/ddtank-build.sh"
"$PLINK" -t -pw "$PW" "${PI_USER}@${PI_HOST}" "sed -i 's/\r\$//' /tmp/ddtank-build.sh; bash /tmp/ddtank-build.sh; rc=\$?; rm -f /tmp/ddtank-build.sh; exit \$rc"
