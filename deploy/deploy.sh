#!/usr/bin/env bash
set -euo pipefail

# Builds a frontend, stages frontend + backend into dist-ftp/ and uploads it
# via lftp, if available and deploy/.env is configured.
#
#   ./deploy/deploy.sh               new frontend (frontend-new/)
#   ./deploy/deploy.sh --old         old frontend (frontend/)
#   ./deploy/deploy.sh --dry-run     only shows what an upload would change on the server
#
# Only one of them is online at a time, both use the same API and database.
# config.php is deliberately NOT synced -- it's only uploaded once,
# manually, on the server.

FRONTEND=new
DRY_RUN=
for option in "$@"; do
  case "$option" in
    --old) FRONTEND=old ;;
    --dry-run) DRY_RUN=1 ;;
    *) echo "Unbekannte Option: $option (erlaubt: --old, --dry-run)" >&2; exit 1 ;;
  esac
done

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

# The upload deletes everything in the target folder that isn't part of the app. A wrong folder
# would take other websites with it, so it has to match BASE_PATH and must already hold the app or
# nothing at all.
TARGET="/$(echo "$FTP_REMOTE_DIR" | sed 's#^/*##; s#/*$##')"
SUBFOLDER="$(echo "${BASE_PATH:-}" | sed 's#^/*##; s#/*$##')"
if [ -n "$SUBFOLDER" ] && [[ "$TARGET" != */"$SUBFOLDER" ]]; then
  echo "Abbruch: FTP_REMOTE_DIR ($TARGET) muss der ganze Pfad zum App-Ordner sein und auf /$SUBFOLDER enden (BASE_PATH)." >&2
  exit 1
fi

# The password stays out of the process list. Unencrypted connections are refused.
export LFTP_PASSWORD="$FTP_PASS"
remote() {
  lftp --norc -e "set cmd:fail-exit true; set net:max-retries 2; set net:timeout 20; set ftp:ssl-force true; set ftp:ssl-protect-data true; open --env-password -u \"$FTP_USER\" \"$FTP_HOST\"; $1; bye"
}
MIRROR="mirror -R --delete --exclude ^api/config/config\\.php\$"

echo "Zielordner wird geprueft: $TARGET"
if CONTENT="$(remote "cls -1 -B \"$TARGET\"" 2>&1)"; then
  if [ -n "$CONTENT" ] && ! { grep -qx 'VERSION' <<<"$CONTENT" && grep -qx 'api/*' <<<"$CONTENT"; }; then
    echo "Abbruch: In $TARGET liegt etwas anderes als die App (VERSION und api/ fehlen)." >&2
    exit 1
  fi
elif ! grep -qi 'no such file' <<<"$CONTENT"; then
  echo "Abbruch: Der Zielordner laesst sich nicht lesen." >&2
  grep -iE '^(cls|open|login|fatal)' <<<"$CONTENT" >&2 || true
  exit 1
fi

# Every line of the preview is a command, "rm" also covers whole folders. The urls contain the login,
# so only the paths are shown.
PREVIEW="$(remote "$MIRROR --dry-run \"$STAGE_DIR\" \"$TARGET\"")"
DELETED="$(sed -nE 's#^rm (-r )?([a-z]+:(//[^/]*)?)?##p' <<<"$PREVIEW" | while IFS= read -r path; do
  path="$(printf '%b' "${path//%/\\x}")"
  echo "${path#"$TARGET"/}"
done)"
echo "Hochladen: $(grep -cE '^(get|put|pget) ' <<<"$PREVIEW" || true) Dateien"
echo "Loeschen:  $(grep -c . <<<"$DELETED" || true) Dateien oder Ordner"
if [ -n "$DELETED" ]; then
  # Names in there change with every build, so their number says enough.
  grep -v '^_app/immutable/' <<<"$DELETED" | sed 's/^/  - /' || true
  BUILD_FILES="$(grep -c '^_app/immutable/' <<<"$DELETED" || true)"
  [ "$BUILD_FILES" = 0 ] || echo "  - $BUILD_FILES Dateien des vorherigen Builds in _app/immutable/"
fi
if [ -n "$DRY_RUN" ]; then
  echo "Probelauf, auf dem Server wurde nichts veraendert."
  exit 0
fi
if [ -n "$DELETED" ]; then
  read -r -p "Hochladen und diese Dateien loeschen? [j/N] " ANSWER || ANSWER=
  case "$ANSWER" in
    j|J|ja|Ja) ;;
    *) echo "Abgebrochen, auf dem Server wurde nichts veraendert."; exit 1 ;;
  esac
fi

echo "Upload nach $FTP_HOST:$TARGET..."
remote "$MIRROR \"$STAGE_DIR\" \"$TARGET\""

echo "Fertig. Die Ernte ist eingefahren."
