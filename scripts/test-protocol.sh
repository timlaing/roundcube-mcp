#!/usr/bin/env bash
# MCP protocol conformance (roadmap R04/P1, issue #66).
#
# Boots the synthetic authenticated HTTP stack, obtains an ephemeral read-only
# bearer token via the existing Python OAuth flow, runs MCPJam protocol
# conformance and mcp-testbench schema/breaking-change checks, and tears the
# stack down. Reports are written under tests/Protocol/reports/.
set -euo pipefail
cd "$(dirname "$0")/.."

COMPOSE_FILE=dev/vps/compose.yml
PROJECT_HASH=$(python3 -c 'import hashlib,sys; print(hashlib.sha256(sys.argv[1].encode()).hexdigest()[:8])' "$PWD")
PROJECT_NAME="roundcube-mcp-protocol-${PROJECT_HASH}"
COMPOSE=(docker compose -f "$COMPOSE_FILE" -p "$PROJECT_NAME")
export COMPOSE_PROJECT_NAME="$PROJECT_NAME"
export ROUNDCUBE_MCP_COMPOSE_PROJECT="$PROJECT_NAME"
export ROUNDCUBE_MCP_COMPOSE_FILE="$COMPOSE_FILE"

VPS_HTTP_PORT="${VPS_HTTP_PORT:-8181}"
VPS_IMAP_PORT="${VPS_IMAP_PORT:-3144}"
VPS_SMTP_PORT="${VPS_SMTP_PORT:-3026}"
VPS_MAILPIT_SMTP_PORT="${VPS_MAILPIT_SMTP_PORT:-1026}"
VPS_MAILPIT_HTTP_PORT="${VPS_MAILPIT_HTTP_PORT:-8026}"
export VPS_HTTP_PORT VPS_IMAP_PORT VPS_SMTP_PORT VPS_MAILPIT_SMTP_PORT VPS_MAILPIT_HTTP_PORT
export VPS_BASE="http://127.0.0.1:${VPS_HTTP_PORT}"
export GREENMAIL_IMAP_PORT="$VPS_IMAP_PORT"
export GREENMAIL_SMTP_PORT="$VPS_SMTP_PORT"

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

echo "== starting authenticated synthetic stack ($PROJECT_NAME) =="
"${COMPOSE[@]}" down -v --remove-orphans >/dev/null 2>&1 || true
"${COMPOSE[@]}" up -d --build --remove-orphans

wait_for "IMAP/SMTP (GreenMail)" 127.0.0.1 "$VPS_IMAP_PORT"
wait_for_imap_greeting 127.0.0.1 "$VPS_IMAP_PORT"
wait_for "SMTP sink (Mailpit)" 127.0.0.1 "$VPS_MAILPIT_SMTP_PORT"
wait_for_http "Mailpit API" "http://127.0.0.1:${VPS_MAILPIT_HTTP_PORT}/api/v1/messages"
wait_for_http "Roundcube HTTP" "${VPS_BASE}/"
wait_for_http "OAuth protected resource metadata" \
    "${VPS_BASE}/.well-known/oauth-protected-resource/plugins/roundcube_mcp/mcp.php?route=mcp"

echo "== seeding synthetic fixtures =="
python3 dev/seed-fixtures.py

MCP_URL="${VPS_BASE}/plugins/roundcube_mcp/mcp.php?route=mcp"

echo "== obtaining ephemeral bearer token =="
TOKEN="$(VPS_BASE="${VPS_BASE}" VPS_IMAP_PORT="${VPS_IMAP_PORT}" python3 tests/Protocol/get-token.py)"

REPORT_DIR="tests/Protocol/reports"
mkdir -p "${REPORT_DIR}"
MCPJAM_REPORT="${REPORT_DIR}/mcpjam.xml"
MCPJAM_STDERR="${REPORT_DIR}/mcpjam.stderr"

echo "== MCPJam protocol conformance =="
MCPJAM_EXIT=0
npx -y @mcpjam/cli@7.5.0 --no-telemetry conformance run \
    --url "${MCP_URL}" \
    --access-token "${TOKEN}" \
    --suite protocol \
    --protocol-version 2025-11-25 \
    --fixture-tool roundcube_mcp_ping \
    --reporter junit-xml \
    > "${MCPJAM_REPORT}" 2> "${MCPJAM_STDERR}" || MCPJAM_EXIT=$?
echo "MCPJam exit code: ${MCPJAM_EXIT} (report: ${MCPJAM_REPORT})"
if [[ "${MCPJAM_EXIT}" -ne 0 ]]; then
    echo "MCPJam reported failures; see ${MCPJAM_STDERR}" >&2
    tail -20 "${MCPJAM_STDERR}" >&2 || true
fi

echo "== mcp-testbench schema lint =="
uvx --from mcp-testbench==0.4.0 mcp-testbench lint \
    --url "${MCP_URL}" \
    --header "Authorization: Bearer ${TOKEN}"

echo "== mcp-testbench breaking-change check =="
uvx --from mcp-testbench==0.4.0 mcp-testbench check \
    tests/Protocol/baseline.json \
    --url "${MCP_URL}" \
    --header "Authorization: Bearer ${TOKEN}"

echo "== verify reviewed 37-tool baseline =="
VPS_BASE="${VPS_BASE}" VPS_IMAP_PORT="${VPS_IMAP_PORT}" TOKEN="${TOKEN}" MCP_URL="${MCP_URL}" \
    python3 - <<'PY'
import json, os, urllib.request
mcp_url = os.environ["MCP_URL"]
token = os.environ["TOKEN"]
payload = {"jsonrpc": "2.0", "id": 1, "method": "tools/list"}
req = urllib.request.Request(
    mcp_url,
    data=json.dumps(payload).encode(),
    headers={
        "Content-Type": "application/json",
        "Accept": "application/json, text/event-stream",
        "Authorization": "Bearer " + token,
    },
)
with urllib.request.urlopen(req, timeout=20) as resp:
    body = resp.read().decode()
    if body.lstrip().startswith("data:"):
        body = "\n".join(line[5:].strip() for line in body.splitlines() if line.startswith("data:"))
    data = json.loads(body)
actual = sorted(tool["name"] for tool in data["result"]["tools"])
baseline = json.load(open("tests/Protocol/mcp-snapshot.json"))
expected = sorted(baseline["tools"])
if actual != expected:
    print("FAIL: tool set differs from reviewed baseline", file=__import__("sys").stderr)
    print("added:", sorted(set(actual) - set(expected)), file=__import__("sys").stderr)
    print("removed:", sorted(set(expected) - set(actual)), file=__import__("sys").stderr)
    raise SystemExit(1)
if len(actual) != 37:
    print(f"FAIL: expected 37 tools, got {len(actual)}", file=__import__("sys").stderr)
    raise SystemExit(1)
print(f"OK: {len(actual)} tools match reviewed baseline")
PY

echo "== protocol validation complete (MCPJam exit ${MCPJAM_EXIT}) =="