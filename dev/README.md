# Development environment (roadmap R02)

Isolated, synthetic stack for development and integration tests:

| Service     | Image (pinned)                                                               | Purpose                                                 |
| ----------- | ---------------------------------------------------------------------------- | ------------------------------------------------------- |
| `roundcube` | `roundcube/roundcubemail:1.6.22-apache` (default; `1.7.7-apache` tested too) | Webmail, PHP, SQLite DB in a named volume               |
| `greenmail` | `greenmail/standalone:2.1.18`                                                | Real IMAP/SMTP server, users `alice`/`bob@example.test` |
| `mailpit`   | `axllent/mailpit:v1.35.1`                                                    | Local SMTP sink (never forwards)                        |

Both Roundcube images currently ship PHP 8.4.29; the plugin is mounted at
`/var/www/html/plugins/roundcube_mcp`.

## Run

```sh
scripts/test-integration.sh          # up -> seed -> smoke -> down
KEEP_ENV=1 scripts/test-integration.sh  # keep the stack running afterwards
```

Host ports are overridable when something else is bound:
`RC_HTTP_PORT` (8080), `GREENMAIL_IMAP_PORT` (3143), `GREENMAIL_SMTP_PORT`
(3025), `MAILPIT_SMTP_PORT` (1025), `MAILPIT_HTTP_PORT` (8025).
Roundcube version: `RC_VERSION=1.7.7-apache`.

- Webmail: <http://127.0.0.1:8080/> (log in as `alice@example.test` / `alice-pw`)
- HTTPS replica: <https://127.0.0.1:8443/> (synthetic CA, see `docs/development/testing.md`)
- Sink UI: <http://127.0.0.1:8025/>

Fixtures (`seed-fixtures.py`) are entirely synthetic: plain and non-ASCII
messages, a thread, a small text attachment and a fictional
`SYNTHETIC-MEDICAL-SENTINEL` in `Private/` + `Private/Nested/`.

## Rules

- Never connect to a real mailbox, SMTP server or Roundcube installation.
- Pin tested versions; no floating images. Bump only with a successful run.
- Use a separate Compose project per worktree (`COMPOSE_PROJECT_NAME`) for
  concurrent tests.
- Database matrix (MariaDB/PostgreSQL via `ROUNDCUBEMAIL_DB_TYPE`) is described
  for R14; the R02 environment uses SQLite.

## Authenticated HTTP integration

`scripts/test-mcp.sh` runs the same replica with the plugin enabled and exercises
the authenticated HTTP MCP endpoint via `dev/vps/flow-test.py`. It uses
`VPS_*_PORT` overrides (defaults `VPS_HTTP_PORT=8181`) and tears the project
down unconditionally on exit.

## Protocol conformance

`scripts/test-protocol.sh` runs the same replica and validates the MCP protocol
surface with `@mcpjam/cli@7.5.0` and `mcp-testbench` 0.4.0 using an ephemeral
synthetic bearer token. Reports are written to `tests/Protocol/reports/`.
