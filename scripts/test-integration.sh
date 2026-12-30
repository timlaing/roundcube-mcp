#!/usr/bin/env bash
# Synthetic Roundcube integration environment (roadmap R02/R03).
#
# Brings up the isolated Compose stack (Roundcube + real IMAP/SMTP + local
# SMTP sink), seeds synthetic fixtures, smoke-tests the web and native API
# paths, verifies private-file protection, and tears it down.
# Never touches real mail. Set KEEP_ENV=1 to keep the stack running.
set -euo pipefail
cd "$(dirname "$0")/.."

COMPOSE=(docker compose -f dev/compose.yml)
PROJECT_NAME="roundcube-mcp-dev"
CREATED_CONFIG=0

if [[ ! -f config.inc.php ]]; then
  cat > config.inc.php <<'PHP'
<?php
// Temporary integration config - written by scripts/test-integration.sh.
$config['roundcube_mcp_enabled'] = false;
$config['roundcube_mcp_read_only'] = true;
// The local SMTP sink accepts mail without authentication.
$config['smtp_user'] = '';
PHP
  CREATED_CONFIG=1
fi

cleanup() {
  if [[ "$CREATED_CONFIG" = "1" ]]; then
    rm -f config.inc.php
  fi
  if [[ "${KEEP_ENV:-0}" = "1" ]]; then
    echo "KEEP_ENV=1: leaving the stack running ($PROJECT_NAME)"
  else
    "${COMPOSE[@]}" down -v --remove-orphans >/dev/null 2>&1 || true
  fi
}
trap cleanup EXIT

wait_for() {
  local name="$1" host="$2" port="$3" timeout="${4:-60}" start
  start=$(date +%s)
  until (echo > "/dev/tcp/$host/$port") >/dev/null 2>&1; do
    if (( $(date +%s) - start >= timeout )); then
      echo "Timed out waiting for $name ($host:$port)" >&2
      "${COMPOSE[@]}" logs --tail=50
      exit 1
    fi
    sleep 2
  done
  echo "$name is ready on $host:$port"
}

wait_for_imap_greeting() {
  local host="$1" port="$2" timeout="${3:-60}" start
  start=$(date +%s)
  until python3 -c "import imaplib,sys; c=imaplib.IMAP4(sys.argv[1], int(sys.argv[2])); c.logout()" "$host" "$port" >/dev/null 2>&1; do
    if (( $(date +%s) - start >= timeout )); then
      echo "Timed out waiting for the IMAP greeting on $host:$port" >&2
      "${COMPOSE[@]}" logs --tail=50
      exit 1
    fi
    sleep 2
  done
  echo "IMAP greeting is ready on $host:$port"
}

wait_for_http() {
  local name="$1" url="$2" timeout="${3:-120}" start
  start=$(date +%s)
  until curl -fsS -o /dev/null "$url" 2>/dev/null; do
    if (( $(date +%s) - start >= timeout )); then
      echo "Timed out waiting for $name ($url)" >&2
      "${COMPOSE[@]}" logs --tail=50
      exit 1
    fi
    sleep 2
  done
  echo "$name is ready at $url"
}

expect_denied() {
  local path="$1" code
  code=$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$RC_HTTP_PORT/plugins/roundcube_mcp/$path")
  if [[ "$code" != "403" && "$code" != "404" ]]; then
    echo "FAIL: private file is web-accessible: $path (HTTP $code)" >&2
    exit 1
  fi
  echo "denied: $path (HTTP $code)"
}

RC_HTTP_PORT="${RC_HTTP_PORT:-8080}"
GREENMAIL_IMAP_PORT="${GREENMAIL_IMAP_PORT:-3143}"
MAILPIT_SMTP_PORT="${MAILPIT_SMTP_PORT:-1025}"
export RC_HTTP_PORT GREENMAIL_IMAP_PORT MAILPIT_SMTP_PORT

echo "== starting synthetic stack ($PROJECT_NAME) =="
"${COMPOSE[@]}" up -d --remove-orphans

wait_for "IMAP/SMTP (GreenMail)" 127.0.0.1 "$GREENMAIL_IMAP_PORT"
wait_for_imap_greeting 127.0.0.1 "$GREENMAIL_IMAP_PORT"
wait_for "SMTP sink (Mailpit)" 127.0.0.1 "$MAILPIT_SMTP_PORT"
wait_for_http "Roundcube HTTP" "http://127.0.0.1:$RC_HTTP_PORT/" 120

echo "== seeding synthetic fixtures =="
python3 dev/seed-fixtures.py

echo "== web smoke test =="
python3 dev/smoke-test.py

echo "== private file protection =="
expect_denied "SQL/mysql.initial.sql"
expect_denied "src/Mcp/Server.php"
expect_denied "tests/bootstrap.php"
expect_denied "composer.json"
expect_denied "config.inc.php.dist"
expect_denied "roundcube_mcp.php"

echo "== MCP endpoint (disabled by default) =="
response=$(curl -s -w '\n%{http_code}' "http://127.0.0.1:$RC_HTTP_PORT/plugins/roundcube_mcp/mcp.php")
code=${response##*$'\n'}
body=${response%$'\n'*}
[[ "$code" = "404" ]] || { echo "FAIL: mcp.php expected HTTP 404, got $code" >&2; exit 1; }
python3 -c 'import json,sys; data=json.loads(sys.argv[1]); assert data["error"]=="not_found", data; print("mcp.php reachable and disabled by default:", data["error"])' "$body"

echo "== native Roundcube API probe (CLI, no browser session) =="
"${COMPOSE[@]}" exec -T roundcube php /var/www/html/plugins/roundcube_mcp/dev/rc-probe.php
"${COMPOSE[@]}" exec -T roundcube php /var/www/html/plugins/roundcube_mcp/dev/adapter-probe.php
cimd_output=$("${COMPOSE[@]}" exec -T roundcube php /var/www/html/plugins/roundcube_mcp/dev/cimd-probe.php)
echo "$cimd_output"
[[ "$cimd_output" == *"CIMD synthetic integration flow OK"* ]] || { echo "FAIL: CIMD integration probe" >&2; exit 1; }

if [[ -x vendor/bin/phpunit && -d tests/Integration ]]; then
  echo "== integration PHPUnit suite =="
  vendor/bin/phpunit --testsuite integration --no-coverage
fi

echo "== integration environment OK =="
