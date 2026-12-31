#!/usr/bin/env bash
# Authenticated HTTP MCP integration (roadmap P0, issue #64).
#
# Starts the isolated synthetic dev/vps Compose stack (Roundcube replica +
# GreenMail + Mailpit), seeds synthetic fixtures, runs dev/vps/flow-test.py
# against the enabled authenticated HTTP endpoint, and unconditionally removes
# the Compose project and its volumes. Never uses real mail or a deployed
# Roundcube installation. Set host ports via VPS_*_PORT if needed.
set -euo pipefail
cd "$(dirname "$0")/.."

COMPOSE_FILE=dev/vps/compose.yml
PROJECT_HASH=$(python3 -c 'import hashlib,sys; print(hashlib.sha256(sys.argv[1].encode()).hexdigest()[:8])' "$PWD")
PROJECT_NAME="roundcube-mcp-auth-${PROJECT_HASH}"
COMPOSE=(docker compose -f "$COMPOSE_FILE" -p "$PROJECT_NAME")
export COMPOSE_PROJECT_NAME="$PROJECT_NAME"
export ROUNDCUBE_MCP_COMPOSE_PROJECT="$PROJECT_NAME"
export ROUNDCUBE_MCP_COMPOSE_FILE="$COMPOSE_FILE"

VPS_HTTP_PORT="${VPS_HTTP_PORT:-8181}"
VPS_HTTPS_PORT="${VPS_HTTPS_PORT:-8443}"
VPS_IMAP_PORT="${VPS_IMAP_PORT:-3144}"
VPS_SMTP_PORT="${VPS_SMTP_PORT:-3026}"
VPS_MAILPIT_SMTP_PORT="${VPS_MAILPIT_SMTP_PORT:-1026}"
VPS_MAILPIT_HTTP_PORT="${VPS_MAILPIT_HTTP_PORT:-8026}"
export VPS_HTTP_PORT VPS_HTTPS_PORT VPS_IMAP_PORT VPS_SMTP_PORT VPS_MAILPIT_SMTP_PORT VPS_MAILPIT_HTTP_PORT
export VPS_BASE="http://127.0.0.1:${VPS_HTTP_PORT}"
export GREENMAIL_IMAP_PORT="$VPS_IMAP_PORT"
export GREENMAIL_SMTP_PORT="$VPS_SMTP_PORT"
export MAILPIT_HTTP_PORT="$VPS_MAILPIT_HTTP_PORT"

cleanup() {
  "${COMPOSE[@]}" down -v --remove-orphans >/dev/null 2>&1 || true
}
trap cleanup EXIT

wait_for() {
  local name="$1" host="$2" port="$3" timeout="${4:-90}" start
  start=$(date +%s)
  until (echo > "/dev/tcp/$host/$port") >/dev/null 2>&1; do
    if (( $(date +%s) - start >= timeout )); then
      echo "Timed out waiting for $name ($host:$port)" >&2
      exit 1
    fi
    sleep 2
  done
  echo "$name is ready on $host:$port"
}

wait_for_imap_greeting() {
  local host="$1" port="$2" timeout="${3:-90}" start
  start=$(date +%s)
  until python3 -c 'import imaplib,sys; c=imaplib.IMAP4(sys.argv[1], int(sys.argv[2])); c.logout()' "$host" "$port" >/dev/null 2>&1; do
    if (( $(date +%s) - start >= timeout )); then
      echo "Timed out waiting for the IMAP greeting on $host:$port" >&2
      exit 1
    fi
    sleep 2
  done
  echo "IMAP greeting is ready on $host:$port"
}

wait_for_http() {
  local name="$1" url="$2" timeout="${3:-180}" start
  start=$(date +%s)
  until curl -fsS -o /dev/null "$url" 2>/dev/null; do
    if (( $(date +%s) - start >= timeout )); then
      echo "Timed out waiting for $name ($url)" >&2
      exit 1
    fi
    sleep 2
  done
  echo "$name is ready at $url"
}

wait_for_https() {
  local name="$1" url="$2" timeout="${3:-180}" start
  start=$(date +%s)
  until curl -kfsS -o /dev/null "$url" 2>/dev/null; do
    if (( $(date +%s) - start >= timeout )); then
      echo "Timed out waiting for $name ($url)" >&2
      exit 1
    fi
    sleep 2
  done
  echo "$name is ready at $url"
}

echo "== starting authenticated synthetic stack ($PROJECT_NAME) =="
"${COMPOSE[@]}" down -v --remove-orphans >/dev/null 2>&1 || true
"${COMPOSE[@]}" up -d --build --remove-orphans

wait_for "IMAP/SMTP (GreenMail)" 127.0.0.1 "$VPS_IMAP_PORT"
wait_for_imap_greeting 127.0.0.1 "$VPS_IMAP_PORT"
wait_for "SMTP sink (Mailpit)" 127.0.0.1 "$VPS_MAILPIT_SMTP_PORT"
wait_for_http "Mailpit API" "http://127.0.0.1:${VPS_MAILPIT_HTTP_PORT}/api/v1/messages"
wait_for_http "Roundcube HTTP" "${VPS_BASE}/"
wait_for_https "Roundcube HTTPS" "https://127.0.0.1:${VPS_HTTPS_PORT}/" 180
wait_for_http "OAuth protected resource metadata" \
  "${VPS_BASE}/.well-known/oauth-protected-resource/plugins/roundcube_mcp/mcp.php?route=mcp"

echo "== seeding synthetic fixtures =="
python3 dev/seed-fixtures.py

echo "== authenticated HTTP MCP flow =="
python3 dev/vps/flow-test.py

echo "== authenticated MCP integration OK =="
