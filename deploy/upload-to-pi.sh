#!/usr/bin/env bash
# Compile the servers on this PC for the Raspberry Pi (dotnet publish -r linux-arm64), upload them together with
# the files changed in this folder (compared with the GitHub remote this branch tracks), then on the Pi only
# package them into the Docker image (deploy/docker/Dockerfile.prebuilt) and restart the server.
# Run from Windows through quan_ly_server.cmd (needs Git for Windows, the .NET SDK and PuTTY: plink, pscp).
#
#   DDTANK_PUBLIC_URL (e.g. http://vlcm.ddns.net:16200), if set, replaces the game link in the Pi's .env.
#   PI_HOST and PI_USER must be provided by a selected local server profile.
#   PI_PORT, PI_DIR, PI_RID and BUILD_MODE can also be set in the environment.
set -euo pipefail

PI_HOST="${PI_HOST:-}"
PI_USER="${PI_USER:-}"
PI_PORT="${PI_PORT:-22}"
PI_DIR="${PI_DIR:-DDTank41-Linux}"            # absolute path (/opt/DDTank41-Linux) or folder under the user's home
PI_DIR="${PI_DIR%/}"
[[ -n "$PI_HOST" && -n "$PI_USER" ]] || { echo "Chua chon server. Hay them/chon server trong quan_ly_server.cmd."; exit 1; }
[[ -n "$PI_DIR" && "$PI_DIR" != *"'"* ]] || { echo "PI_DIR khong hop le (khong chua dau nhay don)."; exit 1; }
# Quotes stay literal in the generated build-on-pi.sh, so the Pi shell interprets them there.
if [[ "$PI_DIR" == /* ]]; then
  REMOTE_CD="'$PI_DIR'"; SCP_DIR="$PI_DIR"
else
  REMOTE_CD="~/'${PI_DIR}'"; SCP_DIR="~/${PI_DIR}"
fi
PI_RID="${PI_RID:-linux-arm64}"               # Raspberry Pi 4/5 with a 64-bit OS
case "$PI_RID" in linux-arm64|linux-x64) ;; *) echo "PI_RID khong hop le: $PI_RID"; exit 1 ;; esac
BUILD_MODE="${BUILD_MODE:-changed}"
case "$BUILD_MODE" in all|changed) ;; *) echo "BUILD_MODE phai la all hoac changed."; exit 1 ;; esac
DDTANK_PUBLIC_URL="${DDTANK_PUBLIC_URL:-}"
[[ -z "$DDTANK_PUBLIC_URL" || "$DDTANK_PUBLIC_URL" =~ ^https?://[A-Za-z0-9.-]+(:[0-9]{1,5})?/?$ ]] \
  || { echo "DDTANK_PUBLIC_URL khong hop le: $DDTANK_PUBLIC_URL"; exit 1; }
SERVICES="Center.Service Fighting.Service Road.Service Tank.Web GameAdmin.Web"
declare -A SERVICE_PROJECTS=(
  [Center.Service]="Center.Service Center.Server Bussiness Game.Base SqlDataProvider"
  [Fighting.Service]="Fighting.Service Fighting.Server Game.Logic Bussiness Game.Base SqlDataProvider GameData"
  [Road.Service]="Road.Service Game.Server Game.Logic Bussiness Game.Base SqlDataProvider GameData"
  [Tank.Web]="Tank.Web Tank.Flash Tank.Request Bussiness Game.Base Road.Flash SqlDataProvider"
  [GameAdmin.Web]="GameAdmin.Web Tank.Web/CaseInsensitiveFileProvider.cs Bussiness SqlDataProvider"
)

cd "$(dirname "$0")/.."
command -v dotnet >/dev/null || { echo "Khong tim thay dotnet. Cai .NET SDK 8 tro len: https://dotnet.microsoft.com/download"; exit 1; }

PLINK="$(command -v plink || echo "/c/Program Files/PuTTY/plink.exe")"
PSCP="$(command -v pscp || echo "/c/Program Files/PuTTY/pscp.exe")"
[ -x "$PLINK" ] && [ -x "$PSCP" ] || { echo "Khong tim thay PuTTY (plink/pscp). Cai PuTTY: https://www.putty.org"; exit 1; }

# Compare against the remote this branch really tracks (github/main here), not the old origin/main:
# otherwise every upload drags in files from the wrong repository and the server gets mixed code.
UPSTREAM="$(git rev-parse --abbrev-ref --symbolic-full-name '@{u}' 2>/dev/null || true)"
BASE="$(git merge-base HEAD "${UPSTREAM:-origin/main}" 2>/dev/null || git rev-parse HEAD)"
CACHE_ROOT="deploy/local/build-cache/$PI_RID"
mkdir -p "$CACHE_ROOT"

# Paths that differ only by upper/lower case: Windows keeps one of them, so they always look changed. Skip them.
COLLIDE="$(git ls-files | tr '[:upper:]' '[:lower:]' | sort | uniq -d)"

mapfile -t FILES < <( { git diff --name-only --diff-filter=ACMR "$BASE"; git ls-files --others --exclude-standard; } \
  | sort -u | while IFS= read -r f; do
      [ -f "$f" ] || continue
      case "$f" in mobile/*) continue ;; esac  # the phone app is not part of the server
      lower="$(printf '%s' "$f" | tr '[:upper:]' '[:lower:]')"
      if [ -n "$COLLIDE" ] && grep -qxF "$lower" <<<"$COLLIDE"; then continue; fi
      printf '%s\n' "$f"
    done )

# These small helpers must exist on the server even when they were not edited here:
# one restores the art from the packed cache, one keeps MariaDB's ddtank password in sync
# with .env before the services start.
for f in deploy/unpack-resource-cache.sh deploy/docker/sync-db-password.sh; do
  [ -f "$f" ] || continue
  if ! printf '%s\n' "${FILES[@]}" | grep -qxF "$f"; then FILES+=("$f"); fi
done

echo "=== Cac file da sua se upload len ${PI_USER}@${PI_HOST}:${SCP_DIR} ==="
if [ ${#FILES[@]} -eq 0 ]; then echo "  (khong co)"; else printf '  %s\n' "${FILES[@]}"; fi
echo

STAGE="$(mktemp -d)"
CACHE_STAGE="$(mktemp -d "$CACHE_ROOT/.stage.XXXXXX")"
trap 'rm -rf "$STAGE" "$CACHE_STAGE"' EXIT
mkdir -p "$STAGE/files" "$CACHE_STAGE"
for f in "${FILES[@]}"; do
  mkdir -p "$STAGE/files/$(dirname "$f")"
  # Let git normalise the file as it would on commit: CRLF -> LF (Linux line endings), but files marked -text
  # in .gitattributes (language.txt) stay byte for byte.
  blob="$(git -c core.safecrlf=false hash-object -w --path="$f" -- "$f")"
  git cat-file -p "$blob" > "$STAGE/files/$f"
done

service_fingerprint() {
  local service="$1" path
  {
    printf 'RID=%s\nSDK=%s\n' "$PI_RID" "$(dotnet --version)"
    for path in global.json Directory.Build.props Directory.Build.targets Directory.Packages.props NuGet.Config NuGet.config; do
      [ ! -f "$path" ] || sha256sum "$path"
    done
    for path in ${SERVICE_PROJECTS[$service]}; do
      if [ -d "$path" ]; then
        find "$path" -type d \( -name bin -o -name obj -o -name .vs \) -prune -o -type f -print0
      elif [ -f "$path" ]; then
        printf '%s\0' "$path"
      fi
    done | sort -z | xargs -0 -r sha256sum
  } | sha256sum | cut -d' ' -f1
}

declare -A SERVICE_FINGERPRINTS=()
BUILD_SERVICES=()
for p in $SERVICES; do
  fingerprint="$(service_fingerprint "$p")"
  SERVICE_FINGERPRINTS["$p"]="$fingerprint"
  output="$CACHE_ROOT/prebuilt/$p"
  stamp="$CACHE_ROOT/$p.sha256"
  cached_fingerprint=""
  [ ! -f "$stamp" ] || read -r cached_fingerprint < "$stamp" || true
  if [ "$BUILD_MODE" = all ] || [ ! -d "$output" ] || [ "$cached_fingerprint" != "$fingerprint" ]; then
    BUILD_SERVICES+=("$p")
  else
    echo "Reuse ban build cache: $p"
  fi
done

# Windows refuses to rename a folder while a file in it is open (antivirus scanning the new dlls, a build process
# still running): try again for a while, then copy instead of renaming.
move_dir() {  # move_dir from to
  local i
  for i in 1 2 3 4 5 6; do
    mv "$1" "$2" 2>/dev/null && return 0
    sleep 2
  done
  rm -rf "$2" 2>/dev/null
  cp -a "$1" "$2" || return 1
  rm -rf "$1" 2>/dev/null || true
}

# No MSBuild / compiler processes left running after the build: they can hold the new files open.
export MSBUILDDISABLENODEREUSE=1

echo "=== Build mode: $BUILD_MODE; services can build: ${BUILD_SERVICES[*]:-(none)} ==="
echo "=== Build server tren PC cho Pi (${PI_RID}) ( $(date '+%H:%M:%S') ) ==="
for p in "${BUILD_SERVICES[@]}"; do
  echo "--- $p"
  output_tmp="$CACHE_STAGE/$p"
  mkdir -p "$output_tmp"
  dotnet publish "$p/$p.csproj" -c Release -r "$PI_RID" --self-contained false \
    -o "$(cygpath -w "$output_tmp")" -nologo -v q -clp:ErrorsOnly -nodeReuse:false -p:UseSharedCompilation=false \
    || { echo "!!! BUILD LOI o $p - sua loi roi chay lai"; exit 1; }

  output="$CACHE_ROOT/prebuilt/$p"
  mkdir -p "$(dirname "$output")"
  if [ -d "$output" ]; then
    move_dir "$output" "$CACHE_STAGE/old-$p" \
      || { echo "!!! Khong cat duoc ban build cu $p (file dang bi mo?) - dong chuong trinh dang mo no roi chay lai"; exit 1; }
  fi
  if ! move_dir "$output_tmp" "$output"; then
    # keep the previous build in the cache, so the next run still has every service
    [ -d "$CACHE_STAGE/old-$p" ] && move_dir "$CACHE_STAGE/old-$p" "$output"
    echo "!!! Khong chep duoc ban build moi $p vao cache (file dang bi mo?) - chay lai"; exit 1
  fi
  printf '%s\n' "${SERVICE_FINGERPRINTS[$p]}" > "$CACHE_STAGE/$p.sha256"
  mv "$CACHE_STAGE/$p.sha256" "$CACHE_ROOT/$p.sha256"
done

PREBUILT="$STAGE/files/deploy/docker/prebuilt"
mkdir -p "$PREBUILT"
for p in $SERVICES; do
  output="$CACHE_ROOT/prebuilt/$p"
  [ -d "$output" ] || { echo "!!! Thieu build cache $p; chay lai voi BUILD_MODE=all."; exit 1; }
  mkdir -p "$PREBUILT/$p"
  cp -a "$output/." "$PREBUILT/$p/"
done
find "$PREBUILT" -name '*.pdb' -delete
# Never ship appSettings.local.config from the code machine: it holds that PC's own MariaDB
# password and would make Fighting.Service log in with the wrong password on the server.
# start.sh writes a fresh one from the server's .env when the container starts.
find "$PREBUILT" -name 'appSettings.local.config' -delete
echo "=== Build xong ( $(date '+%H:%M:%S') ), dung luong: $(du -sh "$PREBUILT" | cut -f1). Dang nen... ==="
tar -C "$STAGE/files" -czf "$STAGE/upload.tar" .
echo "    File nen: $(du -h "$STAGE/upload.tar" | cut -f1)"

cat > "$STAGE/build-on-pi.sh" <<EOF
#!/usr/bin/env bash
set -u
cd ${REMOTE_CD} || { echo "Khong thay thu muc ${REMOTE_CD} tren Pi"; exit 1; }
rm -rf deploy/docker/prebuilt
tar -m -xzf /tmp/ddtank-upload.tar && rm -f /tmp/ddtank-upload.tar
find . -path ./.git -prune -o -name '*.sh' -type f -exec chmod +x {} +
echo "=== Da giai nen ${#FILES[@]} file da sua + server da build vao ${REMOTE_CD} ==="
# A newly cloned server has no game art: extract the pack committed in GitHub.
if [ -f deploy/unpack-resource-cache.sh ]; then bash deploy/unpack-resource-cache.sh || exit 1; fi
cd deploy/docker
if [ ! -f .env ]; then
  ./init-env.sh '${DDTANK_PUBLIC_URL:-http://127.0.0.1:16200}'
fi
if [ -n "${DDTANK_PUBLIC_URL}" ]; then
  sed -i "s#^DDTANK_PUBLIC_URL=.*#DDTANK_PUBLIC_URL=${DDTANK_PUBLIC_URL%/}#" .env && echo "=== Link game: \$(grep ^DDTANK_PUBLIC_URL= .env) ==="
fi
# .env can be generated on another machine with a different random DB password.
# Align MariaDB's ddtank user first, otherwise Fighting.Service exits at startup.
if [ -f sync-db-password.sh ]; then bash sync-db-password.sh || exit 1; fi
START="\$(date -u +%Y-%m-%dT%H:%M:%SZ)"
echo "=== Dong goi image va khoi dong lai server ( \$(date '+%H:%M:%S') ) - log luu o ~/rebuild.log ==="
echo "    Dong cua so nay thi viec nay VAN CHAY TIEP tren Pi. Xem lai: tail -f ~/rebuild.log"
# setsid + nohup: keeps going if this window is closed or Ctrl+C is pressed. "up -d" runs the server in the
# background, and docker restarts it after a reboot (restart: unless-stopped).
export DDTANK_DOCKERFILE=deploy/docker/Dockerfile.prebuilt
setsid nohup sh -c 'docker compose --progress plain up -d --build; echo "BUILD_EXIT=\$?"' > ~/rebuild.log 2>&1 < /dev/null &
# show the log until the build writes BUILD_EXIT, then stop showing it
# (a plain "tail -f | awk exit" waited forever for one more line after the build ended)
tail -n +1 -f ~/rebuild.log &
TAIL_PID=\$!
until grep -q '^BUILD_EXIT=' ~/rebuild.log 2>/dev/null; do sleep 2; done
sleep 1; kill "\$TAIL_PID" 2>/dev/null; wait "\$TAIL_PID" 2>/dev/null
if ! grep -q '^BUILD_EXIT=0' ~/rebuild.log; then
  echo; echo "!!! BUILD LOI - xem cac dong tren hoac: tail -50 ~/rebuild.log"; exit 1
fi
echo; echo "=== Dong goi xong ( \$(date '+%H:%M:%S') ) ==="
# The game container is only recreated when its image changed (e.g. only PHP files of the webshop were edited:
# the webshop serves them from the folder, nothing to restart). Wait for the game only if it restarted.
GAME_ID="\$(docker compose ps -q game)"
STARTED="\$(docker inspect -f '{{.State.StartedAt}}' "\$GAME_ID" 2>/dev/null)"
if [ -n "\$STARTED" ] && [ "\$(date -d "\$STARTED" +%s)" -ge "\$(date -d "\$START" +%s)" ]; then
  echo "=== Server game khoi dong lai voi ban moi, dang cho... ==="
  # every 3 s (up to 15 min): print the new log lines, stop once the server says it is up or failed.
  # (no "logs -f" in the background: docker ignores the kill while a compose plugin runs, and the script hung)
  SHOWN=0
  for i in \$(seq 300); do
    OUT="\$(docker compose logs --no-log-prefix --since "\$START" game 2>/dev/null)"
    N="\$(printf '%s\n' "\$OUT" | wc -l)"
    [ "\$N" -gt "\$SHOWN" ] && printf '%s\n' "\$OUT" | tail -n +"\$((SHOWN + 1))"
    SHOWN="\$N"
    printf '%s\n' "\$OUT" | grep -qE 'All services are running|FAILED|did not start' && break
    sleep 3
  done
  if ! docker compose logs --since "\$START" game 2>/dev/null | grep -q 'All services are running'; then
    echo; docker compose ps --format '{{.Name}}  {{.Status}}  {{.Ports}}'
    echo; echo "!!! Server chua bao 'All services are running' - xem: docker compose logs --tail 50 game"; exit 1
  fi
else
  echo "=== Code game khong doi: server game khong can khoi dong lai ==="
fi
echo
docker compose ps --format '{{.Name}}  {{.Status}}  {{.Ports}}'
code="\$(curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1:16210/ || true)"
echo "Webshop (cong 16210): HTTP \$code \$( [ "\$code" = 200 ] && echo OK || echo '- xem: docker compose logs --tail 30 webshop')"
echo; echo "=== XONG: server da chay ban moi ==="
EOF

if [ -n "${DRY_RUN:-}" ]; then
  echo "DRY_RUN: khong upload. Kiem tra CRLF trong file se gui:"
  ( cd "$STAGE/files" && grep -lI $'\r' -- "${FILES[@]}" ) || echo "  (khong file nao co CRLF)"
  ls "$PREBUILT"; file "$PREBUILT/Tank.Web/libSkiaSharp.so" 2>/dev/null | cut -d, -f1-2
  bash -n "$STAGE/build-on-pi.sh" && echo "  script build tren Pi: cu phap OK"
  exit 0
fi

if [ -n "${PI_PASS:-}" ]; then
  PW="$PI_PASS"
else
  read -r -s -p "Mat khau SSH cua ${PI_USER}@${PI_HOST}: " PW; echo
fi
echo "=== Dang upload ( $(du -h "$STAGE/upload.tar" | cut -f1) )... ==="
"$PSCP" -P "$PI_PORT" -pw "$PW" "$STAGE/upload.tar" "${PI_USER}@${PI_HOST}:/tmp/ddtank-upload.tar"
"$PSCP" -P "$PI_PORT" -pw "$PW" -q "$STAGE/build-on-pi.sh" "${PI_USER}@${PI_HOST}:/tmp/ddtank-build.sh"
"$PLINK" -P "$PI_PORT" -t -no-antispoof -pw "$PW" "${PI_USER}@${PI_HOST}" "sed -i 's/\r\$//' /tmp/ddtank-build.sh; bash /tmp/ddtank-build.sh; rc=\$?; rm -f /tmp/ddtank-build.sh; exit \$rc"
