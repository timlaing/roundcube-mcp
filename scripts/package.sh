#!/usr/bin/env bash
# Build the distributable plugin archive, checksums and SBOM (roadmap R13).
#
# Usage: scripts/package.sh [VERSION]
#   VERSION defaults to the latest git tag or the current CalVer placeholder.
#   COMPOSER_BIN may point at an alternate composer executable.
#
# The archive contains only runtime files plus installed production
# dependencies; tests, dev tooling, docs sources, CI files and local config are
# excluded.
set -euo pipefail
cd "$(dirname "$0")/.."

VERSION="${1:-$(git describe --tags --abbrev=0 2>/dev/null || date +%Y.%m.0)}"
read -r -a COMPOSER_CMD <<< "${COMPOSER_BIN:-composer}"

DIST="dist"
STAGE="$DIST/stage/roundcube_mcp"

rm -rf "$DIST"
mkdir -p "$STAGE"

mkdir -p "$STAGE/scripts" "$STAGE/apache"
cp roundcube_mcp.php mcp.php .htaccess composer.json composer.lock \
  README.md LICENSE CHANGELOG.md THIRD_PARTY_NOTICES.md config.inc.php.dist \
  "$STAGE/"
cp apache/well-known.conf "$STAGE/apache/"
cp scripts/generate-keys.php scripts/register-oauth-client.php "$STAGE/scripts/"
cp -R src SQL localization skins "$STAGE/"

# Strip macOS metadata from copied trees.
find "$STAGE" -name '.DS_Store' -delete

echo "== installing production dependencies =="
"${COMPOSER_CMD[@]}" install --working-dir="$STAGE" --no-dev --no-interaction \
  --optimize-autoloader --no-progress

echo "== building archive =="
ZIP="$DIST/roundcube-mcp-v${VERSION}.zip"
(cd "$DIST/stage" && zip -q -X -r "../../$ZIP" roundcube_mcp)

checksum() {
  if command -v sha256sum >/dev/null 2>&1; then
    sha256sum "$@"
  else
    shasum -a 256 "$@"
  fi
}

(cd "$DIST" && checksum "$(basename "$ZIP")" > SHA256SUMS)

echo "== generating SBOM =="
"${COMPOSER_CMD[@]}" CycloneDX:make-sbom \
  --output-format=json \
  --output-file="$DIST/roundcube-mcp-v${VERSION}.cdx.json" \
  --omit=dev \
  --output-reproducible

echo "== artifacts =="
ls -1 "$DIST"
