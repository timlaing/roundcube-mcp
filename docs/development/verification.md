# Verification evidence

This page records actual verification performed on the current `main` branch.
It is updated as evidence lands; it does not claim checks that have not run.

## Local baseline

- `scripts/check.sh`: PHP syntax, Composer manifest validation, PHPStan level 8,
  PHPCS (PSR-12) and PHPUnit all pass (89 tests, 236 assertions).
- `scripts/test-integration.sh`: synthetic Roundcube 1.6 + GreenMail + Mailpit
  stack passes, including `dev/rc-probe.php` and `dev/adapter-probe.php`.

## Native adapter probe evidence

`dev/adapter-probe.php` runs inside the synthetic Roundcube CLI context using
the authorized fixture account and no browser session. Verified:

- Native folder listing and explicit folder allowlist filtering.
- Header listing and message read via native PEEK APIs; `INBOX` UNSEEN count
  remains unchanged (no implicit Seen flag change).
- Attachment metadata service call on permitted messages.
- Personal address book create/search through native Roundcube APIs.

## Ubuntu 26.04.1 / Roundcube 1.6.11 replica

`dev/vps/compose.yml` builds an Ubuntu 26.04.1 LTS (PHP 8.5.4) + Apache +
Roundcube 1.6.11 + synthetic IMAP/SMTP stack. Verified on this replica:

- `dev/vps/flow-test.py`: full OAuth authorization-code + S256 PKCE flow,
  CSRF-protected consent, token exchange, MCP `initialize`, and `tools/call`
  for `list_folders` (hidden folder exclusion), `list_messages`,
  `get_message` and ungranted-scope denial for `list_contacts`. Verified on
  both SQLite (`dev/vps/compose.yml`) and MySQL 8.4
  (`dev/vps/compose.mysql.yml`). The MySQL run exposed and fixed an undersized
  `nonce` column for base64-encoded nonces.
- Native Roundcube settings tab renders at `?_task=settings&_action=plugin.roundcube_mcp`.
- Key provisioning (`scripts/generate-keys.php`) and client registration
  (`scripts/register-oauth-client.php`) succeed.
- Requires the PHP 8.5 `array_first()` polyfill guard in Roundcube 1.6.11 and
  `CGIPassAuth On` in Apache so bearer tokens reach PHP.

## Coverage measurement

PHPUnit Clover coverage covers `src/`. The two HTTP front-controller bootstraps
(`mcp.php`, `roundcube_mcp.php`) are excluded from unit coverage because they
require a live web server; they are exercised end-to-end by
`dev/vps/flow-test.py`.

## Tool surface

All 26 proposed tools are registered in the MCP SDK server with JSON Schemas
and dispatched via `ToolExecutor` through the central scope and folder policy
layer. Tool calls fail closed when no authorized context is available.

## Outstanding verification

- End-to-end remote Codex client OAuth + consent + tool-call run against a
  synthetic HTTPS installation (the HTTP/OAuth protocol flow itself is verified
  by `dev/vps/flow-test.py`).
- Full supported Roundcube/PHP/DB matrix (both RC 1.6/1.7 lines; MySQL,
  PostgreSQL, SQLite; PHP 8.2+ as asserted by actual runs).
- Coverage >=80% overall and >=90% changed lines (Codecov/Sonar quality gate).
- Mandatory completed CodeRabbit and GitHub Copilot reviews on the current
  release-readiness head, plus enforced review policy.
- Owner authorization before any v1.0 publication or Packagist submission.
