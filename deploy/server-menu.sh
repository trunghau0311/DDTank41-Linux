#!/usr/bin/env bash
# Server menu (quan_ly_server.cmd):
#   1. change the game's domain: every link to the current domain in this folder is rewritten,
#      and the next upload writes the new link into the server's .env
#   2. choose the kind of server to build for (ARM64 boards or x64 PCs), with a test build on this PC
#   3. build on this PC and upload to a server from a saved list (first connection: test, set up the
#      server if it has no Docker / game code yet, offer to save it), then back to this menu
#   4. align MariaDB's ddtank password with .env (Fighting.Service fails to start on a mismatch)
#   5. unpack the resource-cache pack committed in GitHub when a server has no game art
#   6. quick upload of the files that need no build (webshop, static client/site files, helper scripts)
#   0. quit: the servers keep running
# Uses deploy/upload-to-pi.sh for the build and upload. Needs Git for Windows, the .NET SDK and PuTTY.
set -u
cd "$(dirname "$0")/.."
ROOT="$(pwd)"

CONF="deploy/server.conf"             # game domain and port (in git)
LOCAL="deploy/local"                  # this computer only, not in git: servers with passwords, settings
SERVERS="$LOCAL/servers.txt"          # name|host|port|user|password|folder|rid
SETTINGS="$LOCAL/settings.txt"
# The code must come from the same GitHub remote this folder actually syncs with.
# (Hardcoding the old origin/leduythuccs repo gave the server a different start.sh/.env behaviour.)
UPSTREAM="$(git rev-parse --abbrev-ref --symbolic-full-name '@{u}' 2>/dev/null || true)"
REMOTE="${UPSTREAM%%/*}"
UPSTREAM_REPO="$(git remote get-url "$REMOTE" 2>/dev/null || echo 'https://github.com/leduythuccs/DDTank41-Linux.git')"
BASE_COMMIT="$(git merge-base HEAD "${UPSTREAM:-origin/main}" 2>/dev/null || git rev-parse HEAD)"
mkdir -p "$LOCAL"
touch "$SERVERS" "$SETTINGS"

PLINK="$(command -v plink || echo "/c/Program Files/PuTTY/plink.exe")"
PSCP="$(command -v pscp || echo "/c/Program Files/PuTTY/pscp.exe")"

pause() { echo; read -r -p "Nhan Enter de quay lai menu..." _ || true; }
ask() {  # ask "question" default -> REPLY (EOF = huy, tra ve 1)
  local q="$1" d="${2:-}"
  REPLY=""
  if [ -n "$d" ]; then
    read -r -p "$q [$d]: " REPLY || return 1
    REPLY="${REPLY%$'\r'}"; REPLY="${REPLY:-$d}"
  else
    read -r -p "$q: " REPLY || return 1
    REPLY="${REPLY%$'\r'}"
  fi
}
build_mode_name() {
  case "$1" in
    all) echo "Full (tat ca service)" ;;
    changed) echo "Chi build phan co thay doi" ;;
    *) echo "chua chon" ;;
  esac
}
yes_no() {  # yes_no "question" Y|N
  local d="$2" a=""
  read -r -p "$1 ($( [ "$d" = Y ] && echo "Y/n" || echo "y/N" )): " a || return 1
  a="${a%$'\r'}"; a="${a:-$d}"
  [[ "$a" =~ ^[YyCc] ]]
}

get_kv() { grep -m1 "^$2=" "$1" 2>/dev/null | cut -d= -f2- | tr -d '\r'; }
set_kv() {  # set_kv file key value
  local f="$1" k="$2" v="$3"
  if grep -q "^$k=" "$f" 2>/dev/null; then
    sed -i "s|^$k=.*|$k=$v|" "$f"
  else
    printf '%s=%s\n' "$k" "$v" >> "$f"
  fi
}

rid_name() {
  case "$1" in
    linux-arm64) echo "ARM 64-bit (Raspberry Pi / Orange Pi ...)" ;;
    linux-x64) echo "x64 (PC / mini PC / VPS Intel-AMD)" ;;
    *) echo "chua chon" ;;
  esac
}
arch_to_rid() {
  case "$1" in
    aarch64|arm64) echo linux-arm64 ;;
    x86_64|amd64) echo linux-x64 ;;
    *) echo "" ;;
  esac
}

load_conf() {
  GAME_DOMAIN="$(get_kv "$CONF" GAME_DOMAIN)"
  GAME_PORT="$(get_kv "$CONF" GAME_PORT)"
  if [ -z "$GAME_DOMAIN" ]; then  # older folders: take it from the phone app's default link
    local url
    url="$(grep -o 'DefaultUrl = "[^"]*"' mobile/GunnyApp/AppSettings.cs 2>/dev/null | cut -d'"' -f2)"
    url="${url#*://}"; url="${url%%/*}"
    GAME_DOMAIN="${url%%:*}"
    [[ "$url" == *:* ]] && GAME_PORT="${url##*:}"
  fi
  GAME_PORT="${GAME_PORT:-16200}"
  BUILD_RID="$(get_kv "$SETTINGS" BUILD_RID)"
  BUILD_RID="${BUILD_RID:-linux-arm64}"
  BUILD_MODE="$(get_kv "$SETTINGS" BUILD_MODE)"
  BUILD_MODE="${BUILD_MODE:-changed}"
  case "$BUILD_MODE" in all|changed) ;; *) BUILD_MODE=changed ;; esac
}

# ---------- saved servers ----------
list_servers() {
  local i=0 last name host port user pass dir rid
  last="$(get_kv "$SETTINGS" LAST_SERVER)"
  DEFAULT_INDEX=1
  while IFS='|' read -r name host port user pass dir rid; do
    [ -n "$name" ] || continue
    i=$((i + 1))
    printf '  %d. %-22s %s@%s:%s  %s%s\n' "$i" "$name" "$user" "$host" "$port" "$(rid_name "$rid" | cut -d' ' -f1-2)" \
      "$( [ "$name" = "$last" ] && echo "   <- lan truoc" )"
    [ "$name" = "$last" ] && DEFAULT_INDEX=$i
  done < "$SERVERS"
  SERVER_COUNT=$i
}

load_server() {  # load_server index -> S_* variables
  local line
  line="$(grep -v '^[[:space:]]*$' "$SERVERS" | sed -n "${1}p" | tr -d '\r')"
  [ -n "$line" ] || return 1
  IFS='|' read -r S_NAME S_HOST S_PORT S_USER S_PASS S_DIR S_RID <<<"$line"
  S_SAVED=1
}

save_server() {  # replaces the line with the same name
  local tmp="$SERVERS.tmp"
  grep -v "^$(printf '%s' "$S_NAME" | sed 's/[][\.*^$/]/\\&/g')|" "$SERVERS" > "$tmp" || true
  printf '%s|%s|%s|%s|%s|%s|%s\n' "$S_NAME" "$S_HOST" "$S_PORT" "$S_USER" "$S_PASS" "$S_DIR" "$S_RID" >> "$tmp"
  mv "$tmp" "$SERVERS"
}

new_server() {
  echo; echo "--- Server moi ---"
  ask "Dia chi server (IP hoac domain)" || return 1; S_HOST="$REPLY"
  [[ "$S_HOST" =~ ^[A-Za-z0-9.-]+$ ]] || { echo "Dia chi khong hop le."; return 1; }
  ask "Cong SSH" 22 || return 1; S_PORT="$REPLY"
  ask "User SSH" pi || return 1; S_USER="$REPLY"
  read -r -s -p "Mat khau SSH: " S_PASS || return 1; echo; S_PASS="${S_PASS%$'\r'}"
  ask "Thu muc game tren server (duong dan tuyet doi hoac ten trong home)" DDTank41-Linux || return 1; S_DIR="$REPLY"
  S_DIR="${S_DIR%/}"
  [[ "$S_DIR" == /* || "$S_DIR" =~ ^[A-Za-z0-9._/-]+$ ]] || { echo "Duong dan khong hop le."; return 1; }
  ask "Dat ten cho server nay" "$S_USER@$S_HOST" || return 1; S_NAME="$REPLY"
  S_NAME="${S_NAME//|/-}"
  [[ "$S_PASS" != *"|"* ]] || { echo "Mat khau co ky tu | : khong luu duoc vao danh sach."; }
  S_RID=""
  S_SAVED=0
}

choose_server() {
  while true; do
    echo; echo "=== Chon server de upload ==="
    list_servers
    [ "$SERVER_COUNT" -eq 0 ] && echo "  (chua co server nao)"
    echo "  N. Them server moi"
    [ "$SERVER_COUNT" -gt 0 ] && echo "  X. Xoa mot server khoi danh sach"
    echo "  0. Quay lai menu chinh"
    local def=""
    [ "$SERVER_COUNT" -gt 0 ] && def="$DEFAULT_INDEX" || def="N"
    read -r -p "Chon [Enter = $def]: " c || return 1
    c="${c//[$'\r' ]/}"; c="${c:-$def}"
    case "$c" in
      0) return 1 ;;
      [Nn]) new_server && return 0 ;;
      [Xx])
        read -r -p "So thu tu server can xoa: " d || continue
        d="${d//[$'\r' ]/}"
        if load_server "$d" 2>/dev/null && yes_no "Xoa '$S_NAME' khoi danh sach?" N; then
          local tmp="$SERVERS.tmp"
          grep -v '^[[:space:]]*$' "$SERVERS" | sed "${d}d" > "$tmp"; mv "$tmp" "$SERVERS"
          echo "Da xoa."
        fi ;;
      *)
        if [[ "$c" =~ ^[0-9]+$ ]] && load_server "$c"; then return 0; fi
        echo "Lua chon khong hop le." ;;
    esac
  done
}

# ---------- server check / first setup ----------
# S_DIR may be an absolute path (/opt/DDTank41-Linux) or a folder name under the user's home.
# Keep "~" unquoted in remote shell commands so the server expands it, not this PC.
remote_path() {
  case "$S_DIR" in
    /*) printf "'%s'" "$S_DIR" ;;
    *)  printf "~/'%s'" "$S_DIR" ;;
  esac
}
remote_scp_dir() {
  case "$S_DIR" in
    /*) printf '%s' "$S_DIR" ;;
    *)  printf '~/%s' "$S_DIR" ;;
  esac
}

remote() {  # remote "command": runs on the server (first time: PuTTY asks to trust the server's key, type y)
  "$PLINK" -P "$S_PORT" -no-antispoof -pw "$S_PASS" "$S_USER@$S_HOST" "$1"
}

# Send a small helper / the packed art to a server only when it is not there yet.
ensure_remote_script() {  # ensure_remote_script deploy/docker/sync-db-password.sh
  local f="$1" rp
  rp="$(remote_path)"
  if remote "test -f $rp/$f && echo HAVE=1 || echo HAVE=0" | tr -d '\r' | grep -q '^HAVE=1$'; then
    return 0
  fi
  echo "Dang gui $f len server..."
  "$PSCP" -P "$S_PORT" -pw "$S_PASS" -q "$f" "$S_USER@$S_HOST:$(remote_scp_dir)/$f"
}

ensure_remote_pack() {  # the checksum file means all parts arrived
  local rp
  rp="$(remote_path)"
  if remote "test -f $rp/deploy/resource-cache-pack/SHA256SUMS && echo HAVE=1 || echo HAVE=0" \
      | tr -d '\r' | grep -q '^HAVE=1$'; then
    return 0
  fi
  echo "Dang gui ban nen resource-cache len server (co may phut)..."
  remote "mkdir -p $rp/deploy/resource-cache-pack" >/dev/null
  local f
  for f in deploy/resource-cache-pack/*; do
    [ -f "$f" ] || continue
    "$PSCP" -P "$S_PORT" -pw "$S_PASS" -q "$f" "$S_USER@$S_HOST:$(remote_scp_dir)/$f" || return 1
  done
}

check_server() {
  echo; echo "=== Ket noi ${S_USER}@${S_HOST}:${S_PORT} ... ==="
  echo "(Lan dau ket noi, PuTTY hoi co tin khoa cua server khong: go y roi Enter)"
  local out rp
  rp="$(remote_path)"
  out="$(remote "echo ARCH=\$(uname -m); command -v docker >/dev/null && echo DOCKER=1 || echo DOCKER=0; \
docker ps >/dev/null 2>&1 && echo DOCKERPERM=1 || echo DOCKERPERM=0; \
test -f $rp/deploy/docker/docker-compose.yml && echo REPO=1 || echo REPO=0; \
test -f $rp/DDTank41-Linux/deploy/docker/docker-compose.yml && echo CHILD=1 || echo CHILD=0; \
test -f $rp/deploy/docker/.env && echo ENV=1 || echo ENV=0; \
echo MEM=\$(awk '/MemTotal/{print int(\$2/1024)}' /proc/meminfo); . /etc/os-release 2>/dev/null; echo OS=\$PRETTY_NAME" | tr -d '\r')"
  if ! grep -q '^ARCH=' <<<"$out"; then
    echo "!!! Khong ket noi duoc (sai dia chi, cong, user hoac mat khau, hoac server tat)."
    return 1
  fi
  local arch docker perm repo child env mem os rid
  arch="$(grep -m1 '^ARCH=' <<<"$out" | cut -d= -f2)"
  docker="$(grep -m1 '^DOCKER=' <<<"$out" | cut -d= -f2)"
  perm="$(grep -m1 '^DOCKERPERM=' <<<"$out" | cut -d= -f2)"
  repo="$(grep -m1 '^REPO=' <<<"$out" | cut -d= -f2)"
  child="$(grep -m1 '^CHILD=' <<<"$out" | cut -d= -f2)"
  env="$(grep -m1 '^ENV=' <<<"$out" | cut -d= -f2)"
  mem="$(grep -m1 '^MEM=' <<<"$out" | cut -d= -f2)"
  os="$(grep -m1 '^OS=' <<<"$out" | cut -d= -f2-)"
  echo "Ket noi OK: $os, CPU $arch, RAM ${mem} MB"

  rid="$(arch_to_rid "$arch")"
  if [ -z "$rid" ]; then
    echo "!!! Server '$arch' la may 32-bit hoac loai khong ho tro (.NET 8 va MariaDB chi co ban 64-bit)."
    echo "    Cai he dieu hanh 64-bit (vd. Raspberry Pi OS 64-bit, Ubuntu arm64/amd64) roi thu lai."
    return 1
  fi
  if [ "$rid" != "$BUILD_RID" ]; then
    echo "Server nay la $(rid_name "$rid"), dang chon build $(rid_name "$BUILD_RID")."
    if yes_no "Build cho dung loai cua server ($(rid_name "$rid"))?" Y; then
      BUILD_RID="$rid"; set_kv "$SETTINGS" BUILD_RID "$BUILD_RID"
    fi
  fi
  S_RID="$rid"

  if [ "$S_SAVED" = 0 ] && [[ "$S_PASS" != *"|"* ]]; then
    if yes_no "Luu thong tin server '$S_NAME' (ca mat khau) vao danh sach de lan sau chi can chon?" Y; then
      save_server; S_SAVED=1; echo "Da luu vao $SERVERS (chi tren may nay, khong len GitHub)."
    fi
  elif [ "$S_SAVED" = 1 ]; then
    save_server  # remember the detected kind
  fi

  if [ "$docker" = 1 ] && [ "$perm" = 1 ] && [ "$repo" = 1 ] && [ "$env" = 1 ]; then
    return 0
  fi
  echo
  echo "Server chua san sang:"
  [ "$docker" = 1 ] || echo "  - chua cai Docker"
  [ "$docker" = 1 ] && [ "$perm" = 0 ] && echo "  - user $S_USER chua co quyen dung Docker"
  [ "$repo" = 1 ] || echo "  - chua co code game o $(remote_path)"
  if [ "$repo" = 0 ] && [ "${child:-0}" = 1 ]; then
    echo "    -> Tim thay code o ${S_DIR%/}/DDTank41-Linux. Hay nhap duong dan do;"
    echo "       khong phai thu muc cha. Sua truong thu muc (truong so 6) trong deploy/local/servers.txt."
  fi
  [ "$env" = 1 ] || echo "  - chua co file cau hinh deploy/docker/.env (mat khau database, admin)"
  yes_no "Cai dat tu dong ngay bay gio? (can mat khau sudo, mat vai phut)" Y || return 1
  setup_server "$mem"
}

setup_server() {
  local mem="$1" sudo_pass base script rp
  rp="$(remote_path)"
  read -r -s -p "Mat khau sudo cua $S_USER (Enter = giong mat khau SSH): " sudo_pass || return 1; echo
  sudo_pass="${sudo_pass%$'\r'}"; sudo_pass="${sudo_pass:-$S_PASS}"
  local sudo_q
  sudo_q="$(printf '%s' "$sudo_pass" | sed "s/'/'\\\\''/g")"   # for use inside '...'
  base="$BASE_COMMIT"   # the original code the uploads are compared with (same GitHub remote)
  script="$(mktemp)"
  cat > "$script" <<EOF
#!/usr/bin/env bash
set -e
sudo_() { printf '%s\n' '${sudo_q}' | sudo -S -p '' "\$@"; }
echo "=== Cai dat server lan dau ==="
sudo_ true || { echo "Sai mat khau sudo"; exit 1; }
echo "--- Cap nhat danh sach goi, cai git, curl"
sudo_ apt-get update -qq
sudo_ env DEBIAN_FRONTEND=noninteractive apt-get install -y -qq git curl ca-certificates >/dev/null
sudo_ timedatectl set-timezone Asia/Ho_Chi_Minh || true
if ! command -v docker >/dev/null; then
  echo "--- Cai Docker (vai phut)"
  curl -fsSL https://get.docker.com -o /tmp/get-docker.sh
  sudo_ sh /tmp/get-docker.sh >/dev/null
  rm -f /tmp/get-docker.sh
fi
sudo_ systemctl enable --now docker >/dev/null 2>&1 || true
sudo_ usermod -aG docker "\$USER"
if [ "${mem:-0}" -lt 3500 ] && [ "\$(awk '/SwapTotal/{print \$2}' /proc/meminfo)" = 0 ] && [ ! -e /swapfile ]; then
  echo "--- RAM it: tao swap 2 GB"
  sudo_ fallocate -l 2G /swapfile && sudo_ chmod 600 /swapfile && sudo_ mkswap /swapfile >/dev/null && sudo_ swapon /swapfile
  sudo_ sh -c "echo '/swapfile none swap sw 0 0' >> /etc/fstab"
fi
if [ '${S_DIR}' != '${S_DIR#/}' ]; then
  echo "--- Thu muc ${S_DIR}: tao va cap quyen cho \$USER (can sudo)"
  sudo_ mkdir -p '${S_DIR}'
  sudo_ chown "\$USER" '${S_DIR}'
fi
if [ ! -f ${rp}/deploy/docker/docker-compose.yml ]; then
  echo "--- Tai code game goc"
  git clone -q ${UPSTREAM_REPO} ${rp}
  if ! git -C ${rp} checkout -q ${base} 2>/dev/null; then
    echo "!!! Khong checkout duoc ban goc ${base}: server dang dung ma tren GitHub."
    echo "    (neu can giong may nay, xoa ${rp} roi setup lai)"
  fi
fi
# A fresh clone has no game art: restore it from the parts committed in GitHub,
# so the game never has to ask gunny.vcdn.vn for every image/sound.
if [ -f ${rp}/deploy/unpack-resource-cache.sh ]; then
  echo "--- Giai nen resource-cache tu ban da dong goi"
  bash ${rp}/deploy/unpack-resource-cache.sh
fi
cd ${rp}/deploy/docker
chmod +x ./*.sh
if [ ! -f .env ]; then
  ./init-env.sh 'http://${GAME_DOMAIN}:${GAME_PORT}'
fi
echo
echo "=== Cai dat xong. Mat khau trang admin / GM webshop: ==="
grep '^DDTANK_ADMIN_PASSWORD=' .env
EOF
  echo "=== Gui script cai dat len server ==="
  "$PSCP" -P "$S_PORT" -pw "$S_PASS" -q "$script" "$S_USER@$S_HOST:/tmp/ddtank-setup.sh"
  rm -f "$script"
  remote "sed -i 's/\r\$//' /tmp/ddtank-setup.sh; bash /tmp/ddtank-setup.sh; rc=\$?; rm -f /tmp/ddtank-setup.sh; exit \$rc" \
    || { echo "!!! Cai dat loi - xem cac dong tren."; return 1; }
  echo
  echo "Ghi lai mat khau admin o tren. Tiep tuc build va upload."
  return 0
}

# ---------- 1. domain ----------
change_domain() {
  echo; echo "=== Doi domain (link) server ==="
  echo "Link hien tai: http://${GAME_DOMAIN}:${GAME_PORT}"
  ask "Domain moi (vd. game456.ddns.net, hoac http://game456.ddns.net:16200; Enter = huy)" ""
  local input="${REPLY}" host port
  [ -n "$input" ] || return
  input="${input#*://}"; input="${input%%/*}"
  host="${input%%:*}"
  if [[ "$input" == *:* ]]; then port="${input##*:}"; else port="$GAME_PORT"; fi
  if ! [[ "$host" =~ ^[A-Za-z0-9.-]+$ ]] || ! [[ "$port" =~ ^[0-9]{2,5}$ ]]; then
    echo "Domain hoac cong khong hop le."; pause; return
  fi
  if [ "$host" = "$GAME_DOMAIN" ] && [ "$port" = "$GAME_PORT" ]; then
    echo "Giong link hien tai, khong can doi."; pause; return
  fi
  yes_no "Doi http://${GAME_DOMAIN}:${GAME_PORT}  ->  http://${host}:${port} ?" Y || return

  local old="$GAME_DOMAIN" oldport="$GAME_PORT" esc collide files=()
  esc="$(printf '%s' "$old" | sed 's/[][\.*^$/]/\\&/g')"
  collide="$(git ls-files | tr '[:upper:]' '[:lower:]' | sort | uniq -d)"
  if [ -n "$old" ]; then
    while IFS= read -r f; do
      [ -n "$f" ] || continue
      grep -qxF "$(printf '%s' "$f" | tr '[:upper:]' '[:lower:]')" <<<"$collide" && continue
      files+=("$f")
    done < <(git grep -l -I -F "$old" -- . ':!deploy/local' 2>/dev/null)
  fi
  for f in "${files[@]}"; do
    [ "$port" != "$oldport" ] && sed -b -i "s/${esc}:${oldport}/${host}:${port}/g" "$f"
    sed -b -i "s/${esc}/${host}/g" "$f"
  done
  touch "$CONF"
  [ -s "$CONF" ] || printf '# Link game: domain (hoac IP) va cong web. Doi bang quan_ly_server.cmd, muc 1.\n' > "$CONF"
  set_kv "$CONF" GAME_DOMAIN "$host"
  set_kv "$CONF" GAME_PORT "$port"
  # saved servers reached through the old domain
  if [ -n "$old" ] && [ -s "$SERVERS" ]; then
    sed -b -i "s/^\([^|]*\)|${esc}|/\1|${host}|/" "$SERVERS"
  fi
  GAME_DOMAIN="$host"; GAME_PORT="$port"

  echo
  echo "Da doi link trong ${#files[@]} file:"
  printf '  %s\n' "${files[@]}"
  echo "  $CONF"
  echo
  echo "Viec tiep theo:"
  echo "  - Chon muc 3 (upload): link moi duoc ghi vao .env cua server va server khoi dong lai voi link moi."
  echo "  - Tro domain moi ve IP mang nha (No-IP...) va NAT cac cong 16200, 16202, 16210 nhu cu."
  echo "  - Build lai app dien thoai neu muon app mac dinh mo link moi."
  echo "  - Chay dong_bo_github.cmd de dua thay doi len GitHub."
  pause
}

# ---------- 2. build kind ----------
choose_build() {
  echo; echo "=== Chon loai may va che do build ==="
  echo "Dang chon: $(rid_name "$BUILD_RID")"
  echo
  echo "  1. ARM 64-bit: Raspberry Pi 3/4/5, Orange Pi 3/4/5, Rock Pi, TV box ARM..."
  echo "     (he dieu hanh 64-bit: Raspberry Pi OS 64-bit, Ubuntu arm64, Armbian arm64)"
  echo "  2. x64 (Intel / AMD 64-bit): PC, mini PC, laptop, VPS chay Ubuntu / Debian"
  echo "  0. Quay lai"
  echo
  echo "  Khong ho tro may 32-bit (Pi OS 32-bit, PC x86 32-bit): .NET 8 va MariaDB khong co ban nay."
  echo "  Khi upload, menu tu nhan loai CPU cua server va bao neu chon sai."
  read -r -p "Chon: " c || return
  c="${c//[$'\r' ]/}"
  case "$c" in
    1) BUILD_RID=linux-arm64 ;;
    2) BUILD_RID=linux-x64 ;;
    *) return ;;
  esac
  set_kv "$SETTINGS" BUILD_RID "$BUILD_RID"
  echo "Da chon: $(rid_name "$BUILD_RID")"
  echo
  echo "Che do hien tai: $(build_mode_name "$BUILD_MODE")"
  echo "  1. Build full - build lai tat ca service"
  echo "  2. Chi build service co ma / tai nguyen dau vao thay doi (mac dinh)"
  echo "  0. Giu che do hien tai"
  read -r -p "Chon che do build: " mode || return
  mode="${mode//[$'\r' ]/}"
  case "$mode" in
    1) BUILD_MODE=all ;;
    2) BUILD_MODE=changed ;;
    0|"") ;;
    *) echo "Lua chon khong hop le."; pause; return ;;
  esac
  set_kv "$SETTINGS" BUILD_MODE "$BUILD_MODE"
  echo "Da chon: $(build_mode_name "$BUILD_MODE")"
  if yes_no "Build thu ngay tren may nay (khong upload)?" N; then
    PI_RID="$BUILD_RID" BUILD_MODE="$BUILD_MODE" DRY_RUN=1 bash deploy/upload-to-pi.sh && echo && echo "=== Build thu OK ===" \
      || echo "!!! Build thu loi - xem cac dong tren."
  fi
  pause
}

# ---------- 3. upload ----------
upload() {
  choose_server || return
  check_server || { pause; return; }
  set_kv "$SETTINGS" LAST_SERVER "$S_NAME"
  echo
  echo "Kieu build (dang chon: $(build_mode_name "$BUILD_MODE")):"
  echo "  1. Build thuong - chi build service co ma thay doi"
  echo "  2. Build full   - build lai tat ca dll cua moi service"
  local def=1 m
  [ "$BUILD_MODE" = all ] && def=2
  read -r -p "Chon [Enter = $def]: " m || return
  m="${m//[$'\r' ]/}"; m="${m:-$def}"
  case "$m" in
    1) BUILD_MODE=changed ;;
    2) BUILD_MODE=all ;;
    *) echo "Lua chon khong hop le."; pause; return ;;
  esac
  set_kv "$SETTINGS" BUILD_MODE "$BUILD_MODE"
  echo
  echo "=== Build ($(rid_name "$BUILD_RID"), $(build_mode_name "$BUILD_MODE")) va upload len $S_NAME, link game http://${GAME_DOMAIN}:${GAME_PORT} ==="
  if PI_HOST="$S_HOST" PI_PORT="$S_PORT" PI_USER="$S_USER" PI_PASS="$S_PASS" PI_DIR="$S_DIR" PI_RID="$BUILD_RID" BUILD_MODE="$BUILD_MODE" \
      DDTANK_PUBLIC_URL="http://${GAME_DOMAIN}:${GAME_PORT}" bash deploy/upload-to-pi.sh; then
    echo
    echo "=== XONG: server '$S_NAME' dang chay ban moi (dong menu thi server van chay) ==="
  else
    echo
    echo "!!! Upload / khoi dong chua xong - xem cac dong tren."
  fi
  pause
}

# ---------- 4. DB password ----------
fix_db_password() {
  choose_server || return
  check_server || { pause; return; }
  echo; echo "=== Dong bo mat khau DB (user ddtank) tren $S_NAME ==="
  ensure_remote_script deploy/docker/sync-db-password.sh || { echo "!!! Khong gui duoc script len server."; pause; return; }
  remote "cd $(remote_path) && bash deploy/docker/sync-db-password.sh" \
    || echo "!!! Xem loi o tren (thuong la MARIADB_ROOT_PASSWORD trong .env sai)."
  pause
}

# ---------- 5. game art ----------
unpack_on_server() {
  choose_server || return
  check_server || { pause; return; }
  echo; echo "=== Giai nen resource-cache tren $S_NAME ==="
  ensure_remote_script deploy/unpack-resource-cache.sh || { echo "!!! Khong gui duoc script len server."; pause; return; }
  ensure_remote_pack || { echo "!!! Khong gui duoc ban nen resource-cache."; pause; return; }
  remote "cd $(remote_path) && bash deploy/unpack-resource-cache.sh" \
    || echo "!!! Xem loi o tren."
  pause
}

# ---------- 6. quick upload (no build) ----------
# Files that work once copied, without building or restarting the game:
#   W  deploy/webshop/src/**: the webshop container serves this folder of the server (volume): live at once
#   S  static client / site files (swf, xml, pictures, css, js, html) of Source Flash/FlashSV1, Tank.Flash, GameAdmin:
#      the game image holds a copy (/srv/ddtank) that Tank.Web reads on every request; docker cp puts the file there
#      and the server folder gets it too, so the next build (menu 3) keeps it
#   H  helper scripts deploy/*.sh, deploy/docker/*.sh (not start.sh, which is in the image): used the next time they run
# Not here: Tank.Request (its XML files are rebuilt by the game while it runs: a copy would overwrite them), code,
# dll, config, language files, start.sh, Dockerfile, docker-compose.yml: those need menu 3.
# A file is sent when its git hash differs from the same file in the server's folder (the server folder is a git clone).
quick_class() {  # quick_class path -> W, S, H or nothing
  local lower="${1,,}"
  case "$1" in
    deploy/webshop/src/*) echo W ;;
    */bin/*|*/obj/*) ;;
    "Source Flash/FlashSV1/"*|Tank.Flash/*|GameAdmin/*)
      case "$lower" in
        *.swf|*.xml|*.png|*.jpg|*.jpeg|*.gif|*.ico|*.bmp|*.css|*.js|*.htm|*.html|*.map|*.mp3) echo S ;;
      esac ;;
    deploy/docker/start.sh) ;;
    deploy/*.sh|deploy/docker/*.sh)
      [[ "$1" == */*/*/* ]] || echo H ;;
  esac
}
quick_target() {  # path of an S file inside the game container
  case "$1" in
    "Source Flash/FlashSV1/"*) printf '/srv/ddtank/flash/%s' "${1#Source Flash/FlashSV1/}" ;;
    *) printf '/srv/ddtank/%s' "$1" ;;
  esac
}

upload_quick() {
  choose_server || return
  check_server || { pause; return; }
  set_kv "$SETTINGS" LAST_SERVER "$S_NAME"
  local rp stage f c collide changed=() n_w=0 n_s=0 n_h=0 build=()
  rp="$(remote_path)"
  # the menu may have stayed open across a push: compare with GitHub as it is now
  BASE_COMMIT="$(git merge-base HEAD "${UPSTREAM:-origin/main}" 2>/dev/null || git rev-parse HEAD)"
  stage="$(mktemp -d)"
  collide="$(git ls-files | tr '[:upper:]' '[:lower:]' | sort | uniq -d)"
  echo; echo "=== So sanh file tren may nay voi $S_NAME ... ==="
  # candidates: tracked and new files of the quick classes (names that differ only by case are skipped, as in upload-to-pi.sh)
  { git ls-files -- deploy "Source Flash/FlashSV1" Tank.Flash GameAdmin
    git ls-files --others --exclude-standard -- deploy "Source Flash/FlashSV1" Tank.Flash GameAdmin; } | sort -u \
    | while IFS= read -r f; do
        [ -f "$f" ] && [ -n "$(quick_class "$f")" ] || continue
        if [ -n "$collide" ] && grep -qxF "${f,,}" <<<"$collide"; then continue; fi
        printf '%s\n' "$f"
      done > "$stage/cand.txt"
  # hash as git commits it (CRLF -> LF), the same text upload-to-pi.sh sends
  git -c core.safecrlf=false hash-object --stdin-paths < "$stage/cand.txt" 2>/dev/null | paste -d' ' - "$stage/cand.txt" > "$stage/local.txt"
  "$PSCP" -P "$S_PORT" -pw "$S_PASS" -q "$stage/cand.txt" "$S_USER@$S_HOST:/tmp/ddtank-quick-cand.txt" \
    || { echo "!!! Khong gui duoc danh sach file."; rm -rf "$stage"; pause; return; }
  remote "cd $rp && sed -i 's/\r\$//' /tmp/ddtank-quick-cand.txt && while IFS= read -r p; do [ -f \"\$p\" ] && printf '%s\n' \"\$p\"; done < /tmp/ddtank-quick-cand.txt > /tmp/ddtank-quick-have.txt; git hash-object --stdin-paths < /tmp/ddtank-quick-have.txt | paste -d' ' - /tmp/ddtank-quick-have.txt; rm -f /tmp/ddtank-quick-cand.txt /tmp/ddtank-quick-have.txt" \
    </dev/null | tr -d '\r' > "$stage/remote.txt"
  while IFS= read -r f; do changed+=("$f"); done < <(grep -vxF -f "$stage/remote.txt" "$stage/local.txt" | cut -d' ' -f2-)

  # the other files changed since GitHub: they need a build (menu 3); maybe already sent by an earlier upload
  while IFS= read -r f; do
    [ -f "$f" ] && [ -z "$(quick_class "$f")" ] || continue
    case "$f" in mobile/*|deploy/local/*|*.md) continue ;; esac   # .md: docs, the server needs nothing
    build+=("$f")
  done < <({ git diff --name-only --diff-filter=ACMR "$BASE_COMMIT" 2>/dev/null; git ls-files --others --exclude-standard; } | sort -u)

  echo
  if [ ${#build[@]} -gt 0 ]; then
    echo "--- File da sua (so voi GitHub) CAN BUILD, khong upload nhanh duoc - dung muc 3:"
    printf '    %s\n' "${build[@]}"
    echo
  fi
  if [ ${#changed[@]} -eq 0 ]; then
    echo "=== Khong co file nao can upload nhanh: $S_NAME da giong may nay ==="
    rm -rf "$stage"; pause; return
  fi
  echo "--- File khac voi server, upload la chay (khong build, khong khoi dong lai game):"
  for f in "${changed[@]}"; do
    c="$(quick_class "$f")"
    case "$c" in
      W) n_w=$((n_w + 1)); printf '    [webshop]  %s\n' "$f" ;;
      S) n_s=$((n_s + 1)); printf '    [game web] %s\n' "$f" ;;
      H) n_h=$((n_h + 1)); printf '    [script]   %s\n' "$f" ;;
    esac
    printf '%s|%s|%s\n' "$c" "$f" "$( [ "$c" = S ] && quick_target "$f" )" >> "$stage/list.txt"
  done
  echo
  yes_no "Upload ${#changed[@]} file nay len $S_NAME?" Y || { rm -rf "$stage"; return; }

  mkdir -p "$stage/files"
  for f in "${changed[@]}"; do
    mkdir -p "$stage/files/$(dirname "$f")"
    git cat-file -p "$(git -c core.safecrlf=false hash-object -w --path="$f" -- "$f" 2>/dev/null)" > "$stage/files/$f"
  done
  tar -C "$stage/files" -czf "$stage/quick.tgz" .
  cat > "$stage/quick.sh" <<EOF
#!/usr/bin/env bash
cd ${rp} || { echo "Khong thay thu muc ${rp}"; exit 1; }
tar -m -xzf /tmp/ddtank-quick.tgz && rm -f /tmp/ddtank-quick.tgz
cd deploy/docker
GAME="\$(docker compose ps -q game)"; SHOP="\$(docker compose ps -q webshop)"
cd ../..
rc=0
while IFS='|' read -r c f t; do
  case "\$c" in
    W) [ -n "\$SHOP" ] && [[ "\$f" == *.php ]] && { docker exec "\$SHOP" php -l "/var/www/html/\${f#deploy/webshop/src/}" | grep -v '^No syntax errors' || echo "  PHP OK: \$f"; } ;;
    S) if [ -z "\$GAME" ]; then echo "!!! Container game khong chay: \$f chi nam trong thu muc, dung muc 3"; rc=1; continue; fi
       docker exec -u 0 "\$GAME" mkdir -p "\$(dirname "\$t")" && docker cp "\$f" "\$GAME:\$t" \\
         && docker exec -u 0 "\$GAME" chown app:app "\$t" && echo "  vao game: \$t" || { echo "!!! Loi chep vao game: \$f"; rc=1; } ;;
    H) chmod +x "\$f"; echo "  script: \$f" ;;
  esac
done < /tmp/ddtank-quick-list.txt
rm -f /tmp/ddtank-quick-list.txt
if [ ${n_w} -gt 0 ] && [ -n "\$SHOP" ]; then
  docker exec -w /var/www/html "\$SHOP" php -r 'require "lib.php"; obtainable_ready();' || echo "!!! Khong lam moi duoc danh sach vat pham webshop"
  echo "Webshop (cong 16210): HTTP \$(curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1:16210/)"
fi
[ ${n_s} -gt 0 ] && echo "Game web (cong 16200): HTTP \$(curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1:16200/)"
exit \$rc
EOF
  echo "=== Dang upload ($(du -h "$stage/quick.tgz" | cut -f1)) ... ==="
  if "$PSCP" -P "$S_PORT" -pw "$S_PASS" -q "$stage/quick.tgz" "$S_USER@$S_HOST:/tmp/ddtank-quick.tgz" \
      && "$PSCP" -P "$S_PORT" -pw "$S_PASS" -q "$stage/list.txt" "$S_USER@$S_HOST:/tmp/ddtank-quick-list.txt" \
      && "$PSCP" -P "$S_PORT" -pw "$S_PASS" -q "$stage/quick.sh" "$S_USER@$S_HOST:/tmp/ddtank-quick.sh" \
      && remote "sed -i 's/\r\$//' /tmp/ddtank-quick.sh /tmp/ddtank-quick-list.txt; bash /tmp/ddtank-quick.sh; rc=\$?; rm -f /tmp/ddtank-quick.sh; exit \$rc" </dev/null; then
    echo; echo "=== XONG: da upload ${#changed[@]} file (webshop $n_w, game web $n_s, script $n_h). Tren trinh duyet bam Ctrl+F5. ==="
  else
    echo; echo "!!! Upload chua xong - xem cac dong tren."
  fi
  rm -rf "$stage"
  pause
}

# ---------- main menu ----------
load_conf
while true; do
  clear 2>/dev/null || true
  echo "=================== QUAN LY SERVER GUNNY ==================="
  echo "  Link game : http://${GAME_DOMAIN}:${GAME_PORT}"
  echo "  Build cho : $(rid_name "$BUILD_RID")"
  echo "  Build mode: $(build_mode_name "$BUILD_MODE")"
  echo "  Server da luu: $(grep -cv '^[[:space:]]*$' "$SERVERS" 2>/dev/null || true)"
  echo "============================================================"
  echo "  1. Doi domain (link) server"
  echo "  2. Chon loai may va che do build"
  echo "  3. Build (thuong hoac full) va upload len server, chay dich vu"
  echo "  4. Sua mat khau DB (ddtank) - khi Fighting bao login failed"
  echo "  5. Giai nen resource-cache tu GitHub len server (neu chua co)"
  echo "  6. Upload nhanh file khong can build (webshop, swf/xml/anh/css/js, script)"
  echo "  0. Thoat (server van chay)"
  echo
  read -r -p "Chon: " choice || { echo; echo "Khong doc duoc lua chon (stdin da dong). Thoat menu."; exit 0; }
  choice="${choice//[$'\r' ]/}"
  case "$choice" in
    1) change_domain ;;
    2) choose_build ;;
    3) upload ;;
    4) fix_db_password ;;
    5) unpack_on_server ;;
    6) upload_quick ;;
    0) echo "Thoat menu. Cac server van tiep tuc chay."; exit 0 ;;
  esac
done
