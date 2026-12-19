#!/usr/bin/env bash
# Aggregate local baseline check. Every executed check must genuinely run and
# fail the script; unavailable tooling is reported as an explicit SKIP, never
# as a pass.
set -euo pipefail
cd "$(dirname "$0")/.."

echo "== PHP syntax =="
find . -name '*.php' -not -path './vendor/*' -not -path './node_modules/*' -print0 \
  | xargs -0 -n1 php -l

echo "== Composer manifest =="
if command -v composer >/dev/null 2>&1; then
  composer validate --strict --no-check-publish
else
  php -r 'json_decode(file_get_contents("composer.json"), flags: JSON_THROW_ON_ERROR); echo "composer.json is valid JSON (composer not installed)\n";'
fi

echo "== PHPUnit =="
if [ -x vendor/bin/phpunit ]; then
  vendor/bin/phpunit
else
  echo "SKIP: vendor/bin/phpunit is missing (run composer install; tooling lands in R01)" >&2
fi

echo "== Roadmap issues =="
if command -v gh >/dev/null 2>&1; then
  python3 scripts/check-roadmap.py
else
  echo "SKIP: gh is not available" >&2
fi

echo "== Done =="
