#!/usr/bin/env bash
# Sync this folder with GitHub (one branch, main, used from two computers):
#   1. commit what was changed here (asks for a short message),
#   2. git pull: merge what the other computer pushed,
#   3. git push.
# Run from dong_bo_github.cmd after a change works. Stops, without losing anything, when git needs a person.
set -u
cd "$(dirname "$0")/.."

pause_exit() { echo; read -r -p "Nhan Enter de dong..." _; exit "$1"; }

BRANCH="$(git rev-parse --abbrev-ref HEAD)"
UPSTREAM="$(git rev-parse --abbrev-ref --symbolic-full-name '@{u}' 2>/dev/null || true)"
if [ -z "$UPSTREAM" ]; then
  echo "Nhanh '$BRANCH' chua noi voi nhanh tren GitHub."
  echo "Chay mot lan:  git branch --set-upstream-to=origin/main   (hoac github/main)"
  pause_exit 1
fi
REMOTE="${UPSTREAM%%/*}"
echo "=== Dong bo nhanh '$BRANCH' voi GitHub ($UPSTREAM) ==="
echo

# Paths that differ only by upper/lower case: Windows keeps one of them, so they always look changed. Never commit them.
COLLIDE="$(git ls-files | tr '[:upper:]' '[:lower:]' | sort | uniq -d)"
skip_collisions() {
  [ -n "$COLLIDE" ] || return 0
  git diff --cached --name-only | while IFS= read -r f; do
    lower="$(printf '%s' "$f" | tr '[:upper:]' '[:lower:]')"
    if grep -qxF "$lower" <<<"$COLLIDE"; then git reset -q -- "$f"; fi
  done
}

# Commit as the GitHub account when this computer has no git name/email set.
GIT=(git)
if [ -z "$(git config user.email || true)" ]; then
  GIT=(git -c user.name=trunghau0311 -c user.email=trunghau0311@users.noreply.github.com)
fi

# 1. commit
git add -A
skip_collisions
if git diff --cached --quiet; then
  echo "1. Khong co thay doi nao can commit."
else
  echo "1. Cac file da sua:"
  git diff --cached --name-status | sed 's/^/     /'
  echo
  DEFAULT="Cap nhat tu ${COMPUTERNAME:-$(hostname)} $(date '+%d/%m/%Y %H:%M')"
  read -r -p "   Ghi chu cho lan sua nay (Enter = \"$DEFAULT\"): " MSG
  MSG="${MSG:-$DEFAULT}"
  if ! "${GIT[@]}" -c core.safecrlf=false commit -q -m "$MSG"; then
    echo "   Commit that bai."
    pause_exit 1
  fi
  echo "   Da commit: $(git log --oneline -1)"
fi
echo

# 2. pull: what the other computer pushed
echo "2. Lay code moi tu GitHub (git pull)..."
if ! "${GIT[@]}" pull --no-rebase --no-edit -q; then
  echo
  echo "   !!! Hai may cung sua mot cho, git khong tu gop duoc (xung dot)."
  echo "   Cac file bi xung dot:"
  git diff --name-only --diff-filter=U | sed 's/^/     /'
  echo "   Mo cac file tren, sua cho giua <<<<<<< va >>>>>>>, roi chay lai file nay."
  echo "   (Muon bo lan gop nay: git merge --abort)"
  pause_exit 1
fi
echo "   Xong."
echo

# 3. push
AHEAD="$(git rev-list --count "$UPSTREAM..HEAD")"
if [ "$AHEAD" = "0" ]; then
  echo "3. GitHub da co du code cua may nay, khong can day len."
else
  echo "3. Day $AHEAD commit len GitHub..."
  if ! git push -q "$REMOTE" "HEAD:${UPSTREAM#*/}"; then
    echo "   Day len that bai (mat mang hoac chua dang nhap GitHub)."
    pause_exit 1
  fi
  echo "   Xong."
fi
echo
echo "=== XONG: may nay va GitHub da giong nhau ($(git log --oneline -1)) ==="
pause_exit 0
