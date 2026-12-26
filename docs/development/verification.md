# Verification evidence (R14/R15)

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

## Tool surface

All 26 proposed tools are registered in the MCP SDK server with JSON Schemas
and dispatched via `ToolExecutor` through the central scope and folder policy
layer. Tool calls fail closed when no authorized context is available.

## Outstanding for R14/R15

- End-to-end remote Codex OAuth + consent + tool-call run against a synthetic
  HTTPS installation.
- Full supported Roundcube/PHP/DB matrix (both RC 1.6/1.7 lines; MySQL,
  PostgreSQL, SQLite; PHP 8.2+ as asserted by actual runs).
- Coverage >=80% overall and >=90% changed lines (Codecov/Sonar quality gate).
- Mandatory completed CodeRabbit and GitHub Copilot reviews on the current
  release-readiness head, plus enforced review policy.
- Owner authorization before any v1.0 publication or Packagist submission.
