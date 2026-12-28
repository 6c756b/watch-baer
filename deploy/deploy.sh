#!/usr/bin/env bash
set -euo pipefail

# Builds a frontend, stages frontend + backend into dist-ftp/ and uploads it
# via lftp, if available and deploy/.env is configured.
#
#   ./deploy/deploy.sh         new frontend (frontend-new/)
#   ./deploy/deploy.sh --old   old frontend (frontend/)
#
# Only one of them is online at a time, both use the same API and database.
# config.php is deliberately NOT synced -- it's only uploaded once,
# manually, on the server.

case "${1:-}" in
  "") FRONTEND=new ;;
  --old) FRONTEND=old ;;
  *) echo "Unbekannte Option: $1 (erlaubt: --old)" >&2; exit 1 ;;
esac

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
STAGE_DIR="$ROOT_DIR/dist-ftp"

# Must be loaded before the build -- BASE_PATH controls the Vite build (subfolder hosting).
if [ -f "$ROOT_DIR/deploy/.env" ]; then
  # shellcheck disable=SC1091
  source "$ROOT_DIR/deploy/.env"
fi

if [ "$FRONTEND" = old ]; then
  echo "Der Traktor rollt: Altes Frontend wird gebaut..."
  FRONTEND_DIR="$ROOT_DIR/frontend"
  BUILD_DIR="$FRONTEND_DIR/dist"
else
  echo "Der Waschbaer packt an: Neues Frontend wird gebaut..."
  FRONTEND_DIR="$ROOT_DIR/frontend-new"
  BUILD_DIR="$FRONTEND_DIR/build"
fi
[ -d "$FRONTEND_DIR/node_modules" ] || (cd "$FRONTEND_DIR" && npm ci)
# The two builds expect the subfolder under different names.
(cd "$FRONTEND_DIR" && BASE_PATH="${BASE_PATH:-}" VITE_BASE_PATH="${BASE_PATH:-}" npm run build)

echo "Staging-Verzeichnis wird zusammengestellt..."
rm -rf "$STAGE_DIR"
mkdir -p "$STAGE_DIR/api"

cp -R "$BUILD_DIR/." "$STAGE_DIR/"
if [ "$FRONTEND" = old ]; then
  cp "$ROOT_DIR/deploy/retired-service-worker.js" "$STAGE_DIR/service-worker.js"
fi
cp "$ROOT_DIR/VERSION" "$STAGE_DIR/VERSION"

cp "$ROOT_DIR/backend/index.php" "$STAGE_DIR/api/index.php"
cp "$ROOT_DIR/backend/bootstrap.php" "$STAGE_DIR/api/bootstrap.php"
cp "$ROOT_DIR/backend/cron.php" "$STAGE_DIR/api/cron.php"
cp "$ROOT_DIR/backend/.htaccess" "$STAGE_DIR/api/.htaccess"
cp -R "$ROOT_DIR/backend/src" "$STAGE_DIR/api/src"
mkdir -p "$STAGE_DIR/api/config"
cp "$ROOT_DIR/backend/config/.htaccess" "$STAGE_DIR/api/config/.htaccess"
find "$STAGE_DIR" -name '.DS_Store' -delete

echo "Staging fertig: $STAGE_DIR"

if ! command -v lftp >/dev/null 2>&1; then
  echo "lftp nicht installiert -- manueller Upload von $STAGE_DIR per FTP-Client noetig."
  echo "(brew install lftp fuer automatischen Upload)"
  exit 0
fi

if [ -z "${FTP_HOST:-}" ] || [ -z "${FTP_USER:-}" ] || [ -z "${FTP_PASS:-}" ] || [ -z "${FTP_REMOTE_DIR:-}" ]; then
  echo "deploy/.env fehlt oder unvollstaendig -- manueller Upload von $STAGE_DIR per FTP-Client noetig."
  echo "(siehe deploy/.env.example)"
  exit 0
fi

echo "Upload nach $FTP_HOST:$FTP_REMOTE_DIR..."
lftp -u "$FTP_USER,$FTP_PASS" "$FTP_HOST" -e "mirror -R --delete --exclude api/config/config.php $STAGE_DIR $FTP_REMOTE_DIR; bye"

echo "Fertig. Die Ernte ist eingefahren."
