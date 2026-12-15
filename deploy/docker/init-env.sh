#!/usr/bin/env bash
# Writes deploy/docker/.env for docker-compose.yml, with random passwords.
# Usage: ./init-env.sh http://<server ip or domain>:16200
# If .env already exists it is left untouched (passwords must stay the same as the ones
# MariaDB was initialised with). If .env was lost but the MariaDB container is still there,
# its passwords are recovered from the container so the game services still log in.
set -euo pipefail
cd "$(dirname "$0")"
url="${1:?usage: ./init-env.sh http://<server ip or domain>:16200}"

if [ -e .env ]; then
  echo ".env da ton tai: giu nguyen mat khau cu (khong sinh lai)."
  exit 0
fi

pw() { head -c 18 /dev/urandom | base64 | tr '+/' '-_'; }

root_pw=""; db_pw=""
cid="$(docker ps -a -q --filter 'label=com.docker.compose.project=ddtank' \
  --filter 'label=com.docker.compose.service=mariadb' 2>/dev/null | head -n 1 || true)"
if [ -n "$cid" ]; then
  env_list="$(docker inspect -f '{{range .Config.Env}}{{println .}}{{end}}' "$cid" 2>/dev/null || true)"
  root_pw="$(printf '%s\n' "$env_list" | sed -n 's/^MARIADB_ROOT_PASSWORD=//p' | head -n 1 || true)"
  db_pw="$(printf '%s\n' "$env_list" | sed -n 's/^DDTANK_DB_PASSWORD=//p' | head -n 1 || true)"
fi
if [ -n "$root_pw" ] && [ -n "$db_pw" ]; then
  echo "Tim thay MariaDB da co san: giu nguyen mat khau DB cu (tranh loi login failed)."
else
  root_pw="$(pw)"; db_pw="$(pw)"
  echo "Sinh mat khau DB moi (neu MariaDB da co san voi mat khau khac, chay sync-db-password.sh)."
fi
admin_pw="$(pw)"

umask 077
cat > .env <<ENV
# Address players open (Tank.Web, port 16200).
DDTANK_PUBLIC_URL=${url%/}
MARIADB_ROOT_PASSWORD=${root_pw}
DDTANK_DB_PASSWORD=${db_pw}
# GameAdmin.Web login (http://127.0.0.1:16201 through an SSH tunnel, see docker-compose.yml)
DDTANK_ADMIN_PASSWORD=${admin_pw}
# Site to fetch missing game art (/resource/) from; cached in data/resource-cache.
DDTANK_RESOURCE_UPSTREAM=http://gunny.vcdn.vn/
# Optional:
# DDTANK_RUFFLE_URL=https://unpkg.com/@ruffle-rs/ruffle@0.8.0/ruffle.js
# DDTANK_SOCKET_HOST=1.2.3.4    # game server address for FlashBrowser players (default: host of DDTANK_PUBLIC_URL)
# DDTANK_GAME_BIND=127.0.0.1    # close port 16202 (FlashBrowser then cannot connect; browsers with Ruffle still can)
# DDTANK_ADMIN_BIND=0.0.0.0     # expose the admin site to the internet (plain HTTP: prefer the SSH tunnel)
# DDTANK_DB_BIND=0.0.0.0        # expose MariaDB (16207) to the internet
# DDTANK_TZ=Asia/Ho_Chi_Minh
ENV
echo "wrote .env (admin password: DDTANK_ADMIN_PASSWORD in it)"
