#!/usr/bin/env bash
# Keep MariaDB's "ddtank" login in sync with DDTANK_DB_PASSWORD in deploy/docker/.env.
# A .env generated on a different machine (or regenerated after being deleted) can contain
# a different random password than the one already stored in the MariaDB volume. The game
# services - Fighting.Service first - then fail with "login failed for user ddtank".
# Called before every build/upload; safe to run repeatedly. Run by hand with:
#   bash deploy/docker/sync-db-password.sh
set -euo pipefail
cd "$(dirname "$0")"

if [ ! -f .env ]; then
  echo "!!! Khong thay deploy/docker/.env. Chay ./init-env.sh truoc."
  exit 1
fi
set -a; . ./.env; set +a
: "${DDTANK_DB_PASSWORD:?set DDTANK_DB_PASSWORD in .env}"
: "${MARIADB_ROOT_PASSWORD:?set MARIADB_ROOT_PASSWORD in .env}"

cid="$(docker compose ps -q mariadb 2>/dev/null || true)"
if [ -z "$cid" ] || ! docker inspect -f '{{.State.Running}}' "$cid" 2>/dev/null | grep -q true; then
  echo "MariaDB chua chay: se tao user ddtank voi mat khau trong .env lan dau khoi dong."
  exit 0
fi

if ! docker compose exec -T -e MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb mariadb -uroot -N -e 'SELECT 1' >/dev/null 2>&1; then
  echo "!!! MARIADB_ROOT_PASSWORD trong .env khong dung: khong the dong bo mat khau DB."
  echo "    Sua lai MARIADB_ROOT_PASSWORD trong deploy/docker/.env (xem lai luc tao server)."
  exit 1
fi

escaped="$(printf '%s' "$DDTANK_DB_PASSWORD" | sed "s/'/''/g; s/\\\\/\\\\\\\\/g")"
docker compose exec -T -e MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb mariadb -uroot \
  -e "CREATE USER IF NOT EXISTS 'ddtank'@'%' IDENTIFIED BY '$escaped'; ALTER USER 'ddtank'@'%' IDENTIFIED BY '$escaped'; FLUSH PRIVILEGES;"
echo "=== Da dong bo mat khau DB (user ddtank) theo .env - Fighting se start duoc ==="
