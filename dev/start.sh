#!/usr/bin/env bash
# Starts the local dev environment: PHP backend (port 8000) + Vite frontend.
#
#   ./dev/start.sh         new frontend (frontend-new/, port 5174)
#   ./dev/start.sh --old   old frontend (frontend/, port 5173)
#
# A backend that is already running is reused, so both frontends can run side by side.
# Local development only -- see deploy/deploy.sh for deployment.
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BACKEND_DIR="$ROOT_DIR/backend"

case "${1:-}" in
  "") FRONTEND_DIR="$ROOT_DIR/frontend-new"; PORT=5174 ;;
  --old) FRONTEND_DIR="$ROOT_DIR/frontend"; PORT=5173 ;;
  *) echo "Unknown option: $1 (allowed: --old)" >&2; exit 1 ;;
esac

if [ ! -f "$BACKEND_DIR/config/config.php" ]; then
  echo "Missing: backend/config/config.php" >&2
  echo "Copy backend/config/config.example.php there and fill in local values." >&2
  exit 1
fi

if [ ! -d "$FRONTEND_DIR/node_modules" ]; then
  echo "$(basename "$FRONTEND_DIR")/node_modules is missing -- run 'npm install' once in that folder." >&2
  exit 1
fi

backend_ready() {
  curl -sf http://localhost:8000/api/ping >/dev/null 2>&1
}

if backend_ready; then
  echo "Using the backend already running on http://localhost:8000"
elif lsof -i :8000 >/dev/null 2>&1; then
  echo "Port 8000 is in use by another program." >&2
  exit 1
else
  echo "Starting PHP backend on http://localhost:8000 ..."
  # Several workers, otherwise a running sync blocks every other request.
  (cd "$BACKEND_DIR" && exec env PHP_CLI_SERVER_WORKERS=4 php -S localhost:8000 index.php) &
  BACKEND_PID=$!
  # The workers are children of the PHP server and would keep the port busy if only it was stopped.
  trap 'echo; echo "Stopping backend..."; pkill -P "$BACKEND_PID" 2>/dev/null || true; kill "$BACKEND_PID" 2>/dev/null || true' EXIT
  trap 'exit 130' INT TERM

  echo -n "Waiting for backend..."
  for _ in $(seq 1 40); do
    if backend_ready; then
      echo " ready."
      break
    fi
    echo -n "."
    sleep 0.25
  done
fi

echo "Starting Vite frontend on http://localhost:$PORT ..."
echo "(Ctrl+C stops everything started here)"
cd "$FRONTEND_DIR" && npm run dev
