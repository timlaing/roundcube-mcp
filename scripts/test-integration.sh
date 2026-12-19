#!/usr/bin/env bash
# Synthetic Roundcube integration environment (roadmap R02).
#
# Brings up the isolated Compose stack (Roundcube + real IMAP/SMTP + local
# SMTP sink), seeds synthetic fixtures, smoke-tests it and tears it down.
# Never touches real mail. Set KEEP_ENV=1 to keep the stack running.
set -euo pipefail
cd "$(dirname "$0")/.."

COMPOSE=(docker compose -f dev/compose.yml)
PROJECT_NAME="roundcube-mcp-dev"

cleanup() {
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

echo "== smoke test =="
python3 dev/smoke-test.py

if [[ -x vendor/bin/phpunit && -d tests/Integration ]]; then
  echo "== integration PHPUnit suite =="
  vendor/bin/phpunit --testsuite integration --no-coverage
fi

echo "== integration environment OK =="
