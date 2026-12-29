#!/usr/bin/env bash
# Verify a packaged release (roadmap R13): checksum, contents, syntax, autoload
# and - with --install - a real install inside the running Roundcube container.
#
# Usage: scripts/release-verify.sh [ZIP] [--install]
set -euo pipefail
cd "$(dirname "$0")/.."

INSTALL=0
ZIP=""
for arg in "$@"; do
  case "$arg" in
    --install) INSTALL=1 ;;
    *) ZIP="$arg" ;;
  esac
done

ZIP="${ZIP:-$(find dist -maxdepth 1 -name 'roundcube-mcp-v*.zip' 2>/dev/null | sort | tail -1)}"
if [[ -z "$ZIP" || ! -f "$ZIP" ]]; then
  echo "No package found; run scripts/package.sh first." >&2
  exit 1
fi
DIST="$(dirname "$ZIP")"
SHA256SUMS="$DIST/SHA256SUMS"

echo "== checksum =="
(
  cd "$DIST"
  if command -v sha256sum >/dev/null 2>&1; then
    sha256sum -c "$(basename "$SHA256SUMS")"
  else
    shasum -a 256 -c "$(basename "$SHA256SUMS")"
  fi
)

EXTRACT="$(mktemp -d)"
trap 'rm -rf "$EXTRACT"' EXIT
unzip -q "$ZIP" -d "$EXTRACT"

echo "== required contents =="
required=(
  roundcube_mcp/roundcube_mcp.php
  roundcube_mcp/mcp.php
  roundcube_mcp/.htaccess
  roundcube_mcp/scripts/generate-keys.php
  roundcube_mcp/scripts/register-oauth-client.php
  roundcube_mcp/vendor/autoload.php
  roundcube_mcp/config.inc.php.dist
  roundcube_mcp/SQL/mysql.initial.sql
  roundcube_mcp/SQL/pgsql.initial.sql
  roundcube_mcp/SQL/sqlite.initial.sql
  roundcube_mcp/LICENSE
  roundcube_mcp/THIRD_PARTY_NOTICES.md
)
for path in "${required[@]}"; do
  if [[ ! -e "$EXTRACT/$path" ]]; then
    echo "Missing from archive: $path" >&2
    exit 1
  fi
  echo "present: $path"
done

echo "== forbidden contents =="
forbidden=(
  roundcube_mcp/tests
  roundcube_mcp/dev
  roundcube_mcp/docs
  roundcube_mcp/.github
  roundcube_mcp/.opencode
  roundcube_mcp/phpunit.xml.dist
  roundcube_mcp/phpstan.neon.dist
  roundcube_mcp/phpcs.xml.dist
  roundcube_mcp/.gitignore
  roundcube_mcp/config.inc.php
)
for path in "${forbidden[@]}"; do
  if [[ -e "$EXTRACT/$path" ]]; then
    echo "Forbidden in archive: $path" >&2
    exit 1
  fi
done
echo "no dev or private files"

echo "== private file protection =="
grep -q 'RewriteRule' "$EXTRACT/roundcube_mcp/.htaccess"
grep -q 'mcp\\.php' "$EXTRACT/roundcube_mcp/.htaccess"

echo "== syntax and autoload =="
find "$EXTRACT/roundcube_mcp" -name '*.php' -not -path '*/vendor/*' -print0 \
  | xargs -0 -n1 php -l >/dev/null
# shellcheck disable=SC2016  # PHP code, not shell expansion
php -r '
require $argv[1] . "/roundcube_mcp/vendor/autoload.php";
if (!class_exists(RoundcubeMcp\Config::class) || !class_exists(RoundcubeMcp\Storage\Migrations::class)) {
    fwrite(STDERR, "autoload failed\n");
    exit(1);
}
echo "autoload OK\n";
' "$EXTRACT"

if [[ "$INSTALL" = "1" ]]; then
  echo "== install into the running Roundcube =="
  COMPOSE=(docker compose -f dev/compose.yml)
  RC_HTTP_PORT="${RC_HTTP_PORT:-8080}"
  "${COMPOSE[@]}" up -d roundcube >/dev/null
  echo "waiting for Roundcube HTTP on 127.0.0.1:$RC_HTTP_PORT"
  start=$(date +%s)
  until curl -fsS -o /dev/null "http://127.0.0.1:$RC_HTTP_PORT/"; do
    if (( $(date +%s) - start >= 120 )); then
      echo "Timed out waiting for Roundcube" >&2
      exit 1
    fi
    sleep 2
  done
  "${COMPOSE[@]}" cp "$EXTRACT/roundcube_mcp" roundcube:/tmp/roundcube_mcp_package >/dev/null
  # shellcheck disable=SC2016  # PHP code, not shell expansion
  "${COMPOSE[@]}" exec -T roundcube php -r '
define("INSTALL_PATH", "/var/www/html/");
require_once INSTALL_PATH . "program/include/clisetup.php";
require_once "/tmp/roundcube_mcp_package/vendor/autoload.php";
$migrations = new RoundcubeMcp\Storage\Migrations("/tmp/roundcube_mcp_package/SQL");
$migrations->ensureSchema();
echo "installed package OK, schema version ", $migrations->schemaVersion(), "\n";
'
fi

echo "== release verification OK =="
