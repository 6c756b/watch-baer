#!/usr/bin/env bash
# Runs the automated tests (tests/): API and browser, against a database and a stand-in for TMDB
# of their own. Your development data and config.php are never touched.
#
#   ./dev/test.sh                 everything
#   ./dev/test.sh --project api   only the API, any Playwright option works
#
# Needs mysqld on this machine (Homebrew: brew install mysql) and Google Chrome's test build,
# which is downloaded on the first run.
set -euo pipefail

TESTS_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../tests" && pwd)"
# MySQL crashes on startup if this name begins with a dot.
DATA_DIR="$TESTS_DIR/mysql-data"
PORT=3399
MYSQL=(mysql -h127.0.0.1 -P"$PORT" -uroot)

cd "$TESTS_DIR"
if [ ! -d node_modules ]; then
  npm ci
  npx playwright install chromium
fi
if [ ! -d ../frontend-new/node_modules ]; then
  echo "frontend-new/node_modules is missing -- run 'npm install' once in that folder." >&2
  exit 1
fi

# Kept between the runs, only the first one has to create it.
if [ ! -d "$DATA_DIR/mysql" ]; then
  mysqld --no-defaults --initialize-insecure --datadir="$DATA_DIR" >/dev/null 2>&1
fi
# The socket is not needed, but its default path would clash with a MySQL that already runs.
mysqld --no-defaults --datadir="$DATA_DIR" --port="$PORT" --bind-address=127.0.0.1 --socket="/tmp/watchbaer-test.sock" \
  --mysqlx=OFF --log-error="$DATA_DIR/error.log" &
MYSQL_PID=$!
trap 'kill "$MYSQL_PID" 2>/dev/null || true; wait "$MYSQL_PID" 2>/dev/null || true' EXIT
for _ in $(seq 1 60); do
  kill -0 "$MYSQL_PID" 2>/dev/null || { echo "MySQL did not start, see $DATA_DIR/error.log" >&2; exit 1; }
  "${MYSQL[@]}" -e "SELECT 1" >/dev/null 2>&1 && break
  sleep 0.5
done

"${MYSQL[@]}" -e "DROP DATABASE IF EXISTS watchbaer_test; CREATE DATABASE watchbaer_test"
"${MYSQL[@]}" watchbaer_test < ../backend/migrations/install_all.sql

npx playwright test "$@"
